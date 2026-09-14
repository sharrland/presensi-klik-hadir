<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class User extends Model
{
    protected $table = 'user';
    protected $primaryKey = 'id_user';
    public $timestamps = true;

    // Menentukan kolom yang boleh diisi secara massal untuk data akun User.
    protected $fillable = [
        'nama', 'username', 'email', 'password', 'role', 'status',
    ];

    // Menyembunyikan kolom password agar tidak ikut ditampilkan atau ter-serialize ke output.
    protected $hidden = ['password'];

    // Menentukan daftar role yang diizinkan digunakan dalam sistem, yaitu admin dan karyawan.
    public const ROLES = ['admin', 'karyawan'];

    // Mengambil data karyawan yang terhubung dengan akun user ini.
    public function karyawan(): HasOne
    {
        return $this->hasOne(Karyawan::class, 'id_user', 'id_user');
    }

    // Menentukan apakah akun user ini memiliki hak akses sebagai admin.
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // Menentukan apakah akun user ini memiliki hak akses sebagai karyawan.
    public function isKaryawan(): bool
    {
        return $this->role === 'karyawan';
    }
}