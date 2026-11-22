<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Digunakan untuk mengelola data Presensi harian karyawan, mencakup jam masuk dan pulang, status kehadiran, foto, lokasi, dan hasil verifikasi wajah.
class Presensi extends Model
{
    protected $table = 'presensi';
    protected $primaryKey = 'id_presensi';
    public $timestamps = true;

    // Menentukan kolom yang boleh diisi secara massal untuk data Presensi, meliputi jam masuk dan pulang, status, keterlambatan, foto, hasil verifikasi wajah dan liveness, koordinat lokasi, salinan jadwal shift, serta jejak koreksi admin.
    protected $fillable = [
        'id_karyawan', 'id_shift', 'tanggal', 'jam_masuk', 'jam_pulang',
        'menit_terlambat', 'status', 'keterangan',
        'foto_masuk', 'sumber_foto_masuk', 'phash_foto_masuk', 'foto_masuk_mirip_sebelumnya', 'latitude_masuk', 'longitude_masuk',
        'foto_pulang', 'sumber_foto_pulang', 'phash_foto_pulang', 'foto_pulang_mirip_sebelumnya', 'latitude_pulang', 'longitude_pulang',
        'jadwal_masuk', 'jadwal_pulang',
        'status_wajah_masuk', 'jarak_wajah_masuk', 'status_wajah_pulang', 'jarak_wajah_pulang',
        // Menyimpan hasil Liveness Detection (status dan jenis tantangan) untuk foto presensi masuk dan pulang.
        'status_liveness_masuk', 'tantangan_liveness_masuk', 'status_liveness_pulang', 'tantangan_liveness_pulang',
        // Menyimpan hash SHA-256 berkas foto dan waktu berkas foto diarsipkan (dihapus sesuai masa simpan) untuk presensi masuk dan pulang.
        'sha256_foto_masuk', 'sha256_foto_pulang', 'foto_masuk_diarsipkan_pada', 'foto_pulang_diarsipkan_pada',
        // Menyimpan jejak audit koreksi oleh admin, yaitu pengguna (id_user) yang mengoreksi beserta waktunya.
        'dikoreksi_oleh', 'dikoreksi_pada',
    ];

    // Menentukan tipe data hasil casting untuk kolom tanggal, waktu presensi dan jadwal, waktu koreksi, serta penanda foto yang mirip dengan foto sebelumnya.
    protected $casts = [
        'tanggal' => 'date',
        'jam_masuk' => 'datetime',
        'jam_pulang' => 'datetime',
        'jadwal_masuk' => 'datetime',
        'jadwal_pulang' => 'datetime',
        'dikoreksi_pada' => 'datetime',
        'foto_masuk_diarsipkan_pada' => 'datetime',
        'foto_pulang_diarsipkan_pada' => 'datetime',
        'foto_masuk_mirip_sebelumnya' => 'boolean',
        'foto_pulang_mirip_sebelumnya' => 'boolean',
    ];

    // Mengambil akun admin yang terakhir mengoreksi baris presensi ini; bernilai null apabila belum pernah dikoreksi atau kolom audit belum tersedia.
    public function pengoreksi(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikoreksi_oleh', 'id_user');
    }

    // Mengambil data karyawan pemilik baris presensi ini.
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'id_karyawan', 'id_karyawan');
    }

    // Mengambil data shift yang berlaku pada baris presensi ini.
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'id_shift', 'id_shift');
    }
}