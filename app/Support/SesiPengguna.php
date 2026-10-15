<?php

namespace App\Support;

use App\Models\User;

// Digunakan untuk menyediakan "tanda" password pengguna yang disimpan di sesi.
// Apabila password diganti (oleh pengguna sendiri maupun admin), tanda berubah sehingga sesi lain milik akun yang sama otomatis tidak berlaku lagi (lihat EnsureAuthenticated).
class SesiPengguna
{
    // Menghitung tanda singkat turunan hash password (bukan password itu sendiri) untuk disimpan di sesi.
    public static function tanda(User $user): string
    {
        return substr(hash('sha256', (string) $user->password), 0, 20);
    }
}