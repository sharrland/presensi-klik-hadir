<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Izin extends Model
{
    protected $table = 'izin';
    protected $primaryKey = 'id_izin';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan kolom yang boleh diisi secara massal untuk data pengajuan Izin/Sakit/Cuti/Lembur.
    protected $fillable = [
        'id_karyawan', 'jenis', 'durasi', 'tanggal_mulai', 'tanggal_selesai', 'jam_mulai', 'jam_selesai',
        'alasan', 'bukti', 'bukti_nama_file', 'status',
        'id_shift',
        // Jejak audit keputusan: siapa (id_user admin/karyawan) yang menyetujui/menolak dan kapan.
        'diputuskan_oleh', 'diputuskan_pada',
    ];

    // Menentukan tipe data hasil casting untuk kolom tanggal mulai dan tanggal selesai.
    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'diputuskan_pada' => 'datetime',
    ];

    // Mengambil data karyawan pengaju izin ini.
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'id_karyawan', 'id_karyawan');
    }

    // Mengambil akun user yang memutuskan (menyetujui/menolak) pengajuan ini; null bila belum diputuskan atau kolom audit belum ada.
    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh', 'id_user');
    }

    // Mengambil data shift yang terkait dengan pengajuan izin ini, terutama dipakai untuk pengajuan Lembur.
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'id_shift', 'id_shift');
    }

    // Jumlah maksimal gambar bukti yang boleh dilampirkan pada satu pengajuan.
    public const MAKS_BUKTI = 3;

    // Mengubah nilai ukuran php.ini (mis. "2M", "8M", "128K", "1G") menjadi jumlah byte; nilai kosong/-1 dianggap tanpa batas (0).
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

    // Menghitung batas unggah bukti yang BENAR-BENAR berlaku di server ini: ukuran per gambar (paling kecil antara aturan
    // aplikasi 5MB dan upload_max_filesize PHP) serta total ukuran seluruh unggahan (80% post_max_size PHP). Dipakai form
    // agar gambar dikecilkan/ditolak di browser sebelum dikirim, bukan gagal di server dengan pesan yang membingungkan.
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

    // Mengubah isi kolom bukti/bukti_nama_file menjadi array. Format baru berupa JSON array; data lama berupa satu
    // string polos (path/nama satu file) tetap dibaca sebagai array berisi satu elemen.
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

    // Mengubah array path/nama file menjadi nilai kolom: null bila kosong (agar pengecekan "ada bukti" tetap akurat), selain itu JSON array.
    public static function susunDaftar(array $daftar): ?string
    {
        $daftar = array_values($daftar);

        return $daftar === [] ? null : json_encode($daftar, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // Mengambil seluruh bukti pengajuan sebagai daftar berurutan, masing-masing berisi path penyimpanan, nama asli
    // file, dan penanda apakah berupa gambar. Bukti lama berformat PDF (dari sebelum fitur ini) tetap terbaca.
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
            ];
        }, $path, array_keys($path));
    }

    // Menentukan apakah pengajuan Lembur ini sudah melewati 24 jam sejak tanggal kejadiannya (tanggal
    // lembur), dihitung mulai tengah malam awal tanggal tsb hingga tengah malam awal hari berikutnya.
    // Pengajuan yang sudah kedaluwarsa tidak boleh lagi DISETUJUI oleh karyawan tujuan pengajuan
    // (lihat IzinController::setujui()), meskipun tetap boleh DITOLAK kapan saja.
    public function lemburKedaluwarsaUntukDisetujui(): bool
    {
        if ($this->jenis !== 'Lembur') {
            return false;
        }

        $batasWaktu = $this->tanggal_mulai->copy()->startOfDay()->addHours(24);

        return Carbon::now()->greaterThan($batasWaktu);
    }

    // Menghitung rentang jam lembur yang berlaku untuk pengajuan ini. Shift tidak lagi memiliki
    // aturan rentang jam lembur sendiri, sehingga satu-satunya sumber rentang jam lembur adalah
    // input manual admin (jam_mulai/jam_selesai) yang memang selalu wajib diisi saat pengajuan
    // dibuat/diubah (lihat IzinController::storeLembur()/updateLembur()). Nilai null hanya mungkin
    // terjadi untuk data lama peninggalan sebelum kewajiban input manual ini berlaku.
    public function rentangLembur(): ?array
    {
        // Memastikan pengajuan ini berjenis Lembur sebelum menghitung rentang jamnya.
        if ($this->jenis !== 'Lembur') {
            return null;
        }

        // Menentukan rentang lembur dari input manual admin apabila jam_mulai dan jam_selesai keduanya terisi.
        if ($this->jam_mulai && $this->jam_selesai) {
            return [
                'mulai' => Carbon::parse($this->jam_mulai)->format('H:i'),
                'selesai' => Carbon::parse($this->jam_selesai)->format('H:i'),
                'sumber' => 'manual',
            ];
        }

        return null;
    }

    // Menghitung rentang jam untuk pengajuan Izin/Sakit berdurasi "Jam" (bukan sehari penuh); null untuk durasi "Hari" atau jika jam belum diisi lengkap.
    public function rentangJam(): ?array
    {
        // Memastikan durasi pengajuan bertipe "Jam" dan jam_mulai/jam_selesai sudah terisi lengkap.
        if ($this->durasi !== 'Jam' || ! $this->jam_mulai || ! $this->jam_selesai) {
            return null;
        }

        return [
            'mulai' => Carbon::parse($this->jam_mulai)->format('H:i'),
            'selesai' => Carbon::parse($this->jam_selesai)->format('H:i'),
        ];
    }
}