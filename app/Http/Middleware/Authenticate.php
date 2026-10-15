<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

// Digunakan untuk menentukan tujuan pengalihan bawaan Laravel ketika pengguna belum terautentikasi pada route yang memakai middleware auth.
class Authenticate extends Middleware
{
    // Menentukan halaman tujuan pengalihan ketika pengguna belum terautentikasi, yaitu route login untuk request biasa atau tanpa pengalihan (null) untuk request yang mengharapkan JSON.
    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('login');
    }
}