<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

// Digunakan untuk mengelola data pengajuan Izin, Sakit, Cuti, dan Lembur karyawan, termasuk bukti, jejak keputusan, serta perhitungan rentang jamnya.
class Izin extends Model
{
    protected $table = 'izin';
    protected $primaryKey = 'id_izin';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan kolom yang boleh diisi secara massal untuk data pengajuan Izin/Sakit/Cuti/Lembur, meliputi jenis, durasi, periode tanggal dan jam, alasan, bukti, status, shift, serta jejak keputusan.
    protected $fillable = [
        'id_karyawan', 'jenis', 'durasi', 'tanggal_mulai', 'tanggal_selesai', 'jam_mulai', 'jam_selesai',
        'alasan', 'bukti', 'bukti_nama_file', 'bukti_diarsipkan_pada', 'status',
        'id_shift',
        // Menyimpan jejak audit keputusan, yaitu pengguna (id_user) yang menyetujui atau menolak pengajuan beserta waktunya.
        'diputuskan_oleh', 'diputuskan_pada',
    ];

    // Menentukan tipe data hasil casting untuk kolom tanggal mulai, tanggal selesai, dan waktu keputusan.
    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'diputuskan_pada' => 'datetime',
        'bukti_diarsipkan_pada' => 'datetime',
    ];

    // Mengambil data karyawan yang mengajukan izin ini.
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'id_karyawan', 'id_karyawan');
    }

    // Mengambil akun user yang memutuskan (menyetujui atau menolak) pengajuan ini; bernilai null apabila belum diputuskan atau kolom audit belum tersedia.
    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh', 'id_user');
    }

    // Mengambil data shift yang terkait dengan pengajuan ini, terutama untuk pengajuan Lembur.
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'id_shift', 'id_shift');
    }

    // Menentukan jumlah maksimal gambar bukti yang boleh dilampirkan pada satu pengajuan.
    public const MAKS_BUKTI = 3;

    // Mengubah nilai ukuran php.ini (misalnya "2M", "8M", "128K", "1G") menjadi jumlah byte; nilai kosong atau -1 dianggap tanpa batas dan menghasilkan 0.
    private static function iniKeByte(string|false $nilai): int
    {
        $nilai = trim((string) $nilai);
        if ($nilai === '' || $nilai === '-1') {
            return 0;
        }

        $angka = (int) $nilai;

        return match (strtolower(substr($nilai, -1))) {
            'g' => $angka * 1024 ** 3,
            'm' => $angka * 1024 ** 2,
            'k' => $angka * 1024,
            default => $angka,
        };
    }

    // Menghitung batas unggah bukti yang benar-benar berlaku di server, yaitu ukuran per gambar (nilai terkecil antara aturan aplikasi 5 MB dan upload_max_filesize PHP) dan total ukuran seluruh unggahan (80% dari post_max_size PHP).
    // Digunakan oleh form agar gambar dikecilkan atau ditolak di browser sebelum dikirim, sehingga tidak gagal di server dengan pesan yang membingungkan.
    public static function batasUnggahBukti(): array
    {
        $perFile = 5 * 1024 * 1024;
        $uploadMax = self::iniKeByte(ini_get('upload_max_filesize'));
        if ($uploadMax > 0) {
            $perFile = min($perFile, $uploadMax);
        }

        $postMax = self::iniKeByte(ini_get('post_max_size'));
        $total = $postMax > 0 ? (int) floor($postMax * 0.8) : $perFile * self::MAKS_BUKTI;

        return ['per_file' => $perFile, 'total' => max($total, $perFile)];
    }

    // Mengubah isi kolom bukti atau bukti_nama_file menjadi array. Format baru berupa JSON array, sedangkan data lama berupa satu string polos tetap dibaca sebagai array berisi satu elemen.
    private static function uraiDaftar(?string $nilai): array
    {
        if ($nilai === null || $nilai === '') {
            return [];
        }

        if (str_starts_with($nilai, '[')) {
            $hasil = json_decode($nilai, true);

            return is_array($hasil) ? array_values(array_filter($hasil, 'is_string')) : [];
        }

        return [$nilai];
    }

    // Mengubah array path atau nama file menjadi nilai kolom: null apabila kosong (agar pengecekan keberadaan bukti tetap akurat), selain itu berupa JSON array.
    public static function susunDaftar(array $daftar): ?string
    {
        $daftar = array_values($daftar);

        return $daftar === [] ? null : json_encode($daftar, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // Mengambil seluruh bukti pengajuan sebagai daftar berurutan yang berisi path penyimpanan, nama asli file, penanda apakah berupa gambar, dan kode versi yang berubah setiap kali file bukti diganti agar browser tidak menampilkan gambar lama dari cache.
    // Bukti lama berformat PDF (dari sebelum fitur beberapa bukti) tetap dapat dibaca.
    public function daftarBukti(): array
    {
        $path = self::uraiDaftar($this->bukti);
        $nama = self::uraiDaftar($this->bukti_nama_file);

        return array_map(function (string $p, int $i) use ($nama) {
            $namaFile = ($nama[$i] ?? '') !== '' ? $nama[$i] : basename($p);

            return [
                'path' => $p,
                'nama' => $namaFile,
                'gambar' => in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true),
                'versi' => substr(md5($p), 0, 12),
            ];
        }, $path, array_keys($path));
    }

    // Mengambil nama file asli bukti yang berkasnya sudah diarsipkan (dihapus sesuai masa simpan); daftar kosong apabila bukti belum diarsipkan atau masih memiliki berkas.
    // Nama file asli tetap tersimpan setelah diarsipkan sehingga tampilan dapat menunjukkan bukti apa yang pernah dilampirkan.
    public function buktiDiarsipkan(): array
    {
        if (! $this->bukti_diarsipkan_pada || self::uraiDaftar($this->bukti) !== []) {
            return [];
        }

        $nama = self::uraiDaftar($this->bukti_nama_file);

        return $nama === [] ? ['Bukti pengajuan'] : $nama;
    }

    // Menentukan apakah pengajuan Lembur ini sudah melewati batas 24 jam sejak tanggal lembur, dihitung dari awal tanggal tersebut hingga awal hari berikutnya.
    // Pengajuan yang sudah kedaluwarsa tidak dapat lagi disetujui oleh karyawan tujuan (lihat IzinController::setujui()), tetapi tetap dapat ditolak kapan saja.
    public function lemburKedaluwarsaUntukDisetujui(): bool
    {
        if ($this->jenis !== 'Lembur') {
            return false;
        }

        $batasWaktu = $this->tanggal_mulai->copy()->startOfDay()->addHours(24);

        return Carbon::now()->greaterThan($batasWaktu);
    }

    // Menentukan apakah pengajuan Izin/Sakit/Cuti ini sudah melewati tanggal pengajuan (tanggal selesai sebelum hari ini) dan karyawan sudah tercatat hadir (memiliki jam masuk) pada salah satu tanggal dalam rentang pengajuan.
    // Pengajuan yang demikian tidak dapat lagi disetujui (lihat IzinController::setujui()), tetapi tetap dapat ditolak.
    public function izinTerlewatiUntukDisetujui(): bool
    {
        if ($this->jenis === 'Lembur' || ! Carbon::today()->greaterThan($this->tanggal_selesai)) {
            return false;
        }

        return Presensi::where('id_karyawan', $this->id_karyawan)
            ->whereDate('tanggal', '>=', $this->tanggal_mulai->toDateString())
            ->whereDate('tanggal', '<=', $this->tanggal_selesai->toDateString())
            ->whereNotNull('jam_masuk')
            ->exists();
    }

    // Menentukan apakah pengajuan sudah melewati tanggal pengajuannya sehingga tidak dapat disetujui lagi, dengan aturan Lembur atau Izin/Sakit/Cuti sesuai jenis pengajuan.
    public function terlewatiUntukDisetujui(): bool
    {
        return $this->jenis === 'Lembur'
            ? $this->lemburKedaluwarsaUntukDisetujui()
            : $this->izinTerlewatiUntukDisetujui();
    }

    // Menghitung rentang jam lembur yang berlaku untuk pengajuan ini. Satu-satunya sumber rentang adalah input manual jam_mulai dan jam_selesai yang wajib diisi saat pengajuan dibuat atau diubah (lihat IzinController::storeLembur() dan updateLembur()).
    // Nilai null terjadi pada pengajuan bukan Lembur, atau pada data lama dari sebelum kewajiban input manual berlaku.
    public function rentangLembur(): ?array
    {
        // Memastikan pengajuan ini berjenis Lembur sebelum menghitung rentang jamnya.
        if ($this->jenis !== 'Lembur') {
            return null;
        }

        // Menentukan rentang lembur dari input manual apabila jam_mulai dan jam_selesai keduanya terisi.
        if ($this->jam_mulai && $this->jam_selesai) {
            return [
                'mulai' => Carbon::parse($this->jam_mulai)->format('H:i'),
                'selesai' => Carbon::parse($this->jam_selesai)->format('H:i'),
                'sumber' => 'manual',
            ];
        }

        return null;
    }

    // Menghitung rentang jam untuk pengajuan Izin/Sakit berdurasi "Jam"; bernilai null untuk durasi "Hari" atau apabila jam belum terisi lengkap.
    public function rentangJam(): ?array
    {
        // Memastikan durasi pengajuan bertipe "Jam" dan jam_mulai serta jam_selesai sudah terisi lengkap.
        if ($this->durasi !== 'Jam' || ! $this->jam_mulai || ! $this->jam_selesai) {
            return null;
        }

        return [
            'mulai' => Carbon::parse($this->jam_mulai)->format('H:i'),
            'selesai' => Carbon::parse($this->jam_selesai)->format('H:i'),
        ];
    }
}