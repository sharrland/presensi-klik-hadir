<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Digunakan untuk mengelola data akun pengguna sistem beserta role-nya (admin atau karyawan).
class User extends Model
{
    protected $table = 'user';
    protected $primaryKey = 'id_user';
    public $timestamps = true;

    // Menentukan kolom yang boleh diisi secara massal untuk data akun User, meliputi nama, username, email, password, role, dan status.
    protected $fillable = [
        'nama', 'username', 'email', 'password', 'role', 'status',
    ];

    // Menyembunyikan kolom password agar tidak ikut ditampilkan atau ter-serialize ke output.
    protected $hidden = ['password'];

    // Menentukan daftar role yang diizinkan dalam sistem, yaitu admin dan karyawan.
    public const ROLES = ['admin', 'karyawan'];

    // Mengambil data karyawan yang terhubung dengan akun user ini.
    public function karyawan(): HasOne
    {
        return $this->hasOne(Karyawan::class, 'id_user', 'id_user');
    }
}