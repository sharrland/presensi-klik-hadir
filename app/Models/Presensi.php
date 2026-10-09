<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Presensi extends Model
{
    protected $table = 'presensi';
    protected $primaryKey = 'id_presensi';
    public $timestamps = true;

    // Menentukan kolom yang boleh diisi secara massal untuk data Presensi, termasuk jam masuk/pulang, status, foto, dan koordinat lokasi.
    protected $fillable = [
        'id_karyawan', 'id_shift', 'tanggal', 'jam_masuk', 'jam_pulang',
        'menit_terlambat', 'status', 'keterangan',
        'foto_masuk', 'sumber_foto_masuk', 'phash_foto_masuk', 'foto_masuk_mirip_sebelumnya', 'latitude_masuk', 'longitude_masuk',
        'foto_pulang', 'sumber_foto_pulang', 'phash_foto_pulang', 'foto_pulang_mirip_sebelumnya', 'latitude_pulang', 'longitude_pulang',
        'jadwal_masuk', 'jadwal_pulang',
        'status_wajah_masuk', 'jarak_wajah_masuk', 'status_wajah_pulang', 'jarak_wajah_pulang',
    ];

    // Menentukan tipe data hasil casting untuk kolom tanggal, kolom waktu presensi, dan flag foto mirip.
    protected $casts = [
        'tanggal' => 'date',
        'jam_masuk' => 'datetime',
        'jam_pulang' => 'datetime',
        'jadwal_masuk' => 'datetime',
        'jadwal_pulang' => 'datetime',
        'foto_masuk_mirip_sebelumnya' => 'boolean',
        'foto_pulang_mirip_sebelumnya' => 'boolean',
    ];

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