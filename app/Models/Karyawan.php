<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Karyawan extends Model
{
    protected $table = 'karyawan';
    protected $primaryKey = 'id_karyawan';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan kolom yang boleh diisi secara massal untuk data Karyawan.
    protected $fillable = [
        'id_user', 'id_jabatan', 'id_shift', 'no_hp', 'alamat', 'tanggal_masuk',
    ];

    // Menentukan tipe data hasil casting untuk kolom tanggal masuk kerja.
    protected $casts = [
        'tanggal_masuk' => 'date',
    ];

    // Mengambil data akun user yang terhubung dengan karyawan ini.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    // Mengambil data jabatan yang dimiliki karyawan ini.
    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'id_jabatan', 'id_jabatan');
    }

    // Mengambil data shift kerja yang ditempatkan pada karyawan ini.
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'id_shift', 'id_shift');
    }

    // Mengambil seluruh data presensi milik karyawan ini.
    public function presensi(): HasMany
    {
        return $this->hasMany(Presensi::class, 'id_karyawan', 'id_karyawan');
    }

    // Mengambil seluruh data pengajuan izin (Izin/Sakit/Cuti/Lembur) milik karyawan ini.
    public function izin(): HasMany
    {
        return $this->hasMany(Izin::class, 'id_karyawan', 'id_karyawan');
    }

    // Mengambil daftar hari libur khusus yang berlaku untuk karyawan ini.
    public function hariLibur(): HasMany
    {
        return $this->hasMany(HariLibur::class, 'id_karyawan', 'id_karyawan');
    }
}