<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $table = 'shift';
    protected $primaryKey = 'id_shift';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan kolom yang boleh diisi secara massal untuk data Shift, termasuk aturan jam kerja, buffer, dan toleransi keterlambatan.
    // Shift tidak lagi memiliki toggle "Batas Waktu Presensi" (buffer_awal, buffer_akhir, dan
    // toleransi kini SELALU berlaku untuk semua shift) maupun aturan rentang jam Lembur sendiri
    // (setiap pengajuan Lembur wajib mengisi jam mulai/selesai lembur secara manual).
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