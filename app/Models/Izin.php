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
    ];

    // Menentukan tipe data hasil casting untuk kolom tanggal mulai dan tanggal selesai.
    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
    ];

    // Mengambil data karyawan pengaju izin ini.
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'id_karyawan', 'id_karyawan');
    }

    // Mengambil data shift yang terkait dengan pengajuan izin ini, terutama dipakai untuk pengajuan Lembur.
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'id_shift', 'id_shift');
    }

    // Menampilkan nama asli file bukti berdasarkan kolom bukti_nama_file, dengan fallback ke nama file penyimpanan untuk data lama yang belum memiliki kolom tsb.
    public function namaBuktiFile(): ?string
    {
        // Memastikan file bukti tersedia sebelum menentukan nama tampilannya.
        if (! $this->bukti) {
            return null;
        }

        return $this->bukti_nama_file ?: basename($this->bukti);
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