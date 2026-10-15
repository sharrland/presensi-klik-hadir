<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Digunakan untuk mengelola data master Shift kerja beserta aturan jam kerja yang dipakai dalam perhitungan presensi.
class Shift extends Model
{
    protected $table = 'shift';
    protected $primaryKey = 'id_shift';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan kolom yang boleh diisi secara massal untuk data Shift, meliputi nama shift, jam masuk dan pulang, buffer awal dan akhir, toleransi keterlambatan, serta status.
    // Buffer dan toleransi selalu berlaku untuk semua shift (tidak ada toggle batas waktu presensi), dan rentang jam lembur tidak disimpan pada shift karena setiap pengajuan Lembur mengisi jam mulai dan selesai secara manual.
    protected $fillable = [
        'nama_shift', 'jam_masuk', 'jam_pulang',
        'buffer_awal', 'buffer_akhir', 'toleransi',
        'status',
    ];

    // Mengambil data karyawan yang ditempatkan pada shift ini.
    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'id_shift', 'id_shift');
    }

    // Mengambil data presensi yang tercatat menggunakan shift ini.
    public function presensi(): HasMany
    {
        return $this->hasMany(Presensi::class, 'id_shift', 'id_shift');
    }
}