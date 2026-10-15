<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Digunakan untuk mengelola data master Jabatan yang dimiliki karyawan.
class Jabatan extends Model
{
    protected $table = 'jabatan';
    protected $primaryKey = 'id_jabatan';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan kolom yang boleh diisi secara massal untuk data Jabatan, yaitu nama jabatan dan status.
    protected $fillable = ['nama_jabatan', 'status'];

    // Mengambil seluruh data karyawan yang memiliki jabatan ini.
    public function karyawan(): HasMany
    {
        return $this->hasMany(Karyawan::class, 'id_jabatan', 'id_jabatan');
    }
}