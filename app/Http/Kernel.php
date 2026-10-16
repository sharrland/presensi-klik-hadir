<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

// Digunakan untuk mengatur middleware HTTP aplikasi, meliputi middleware global, grup middleware web dan api, serta alias middleware untuk rute.
class Kernel extends HttpKernel
{
    // Menentukan middleware global yang dijalankan pada setiap permintaan ke aplikasi.
    protected $middleware = [
        // Memuat middleware proxy, CORS, mode pemeliharaan, batas ukuran POST, pembersihan input, serta middleware khusus aplikasi untuk membersihkan parameter query dan menambahkan header keamanan.
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        \App\Http\Middleware\BersihkanParameterQuery::class,
        \App\Http\Middleware\SecureHeaders::class,
    ];

    // Menentukan grup middleware yang dipakai oleh kelompok rute.
    protected $middlewareGroups = [
        // Menjalankan middleware cookie, sesi, berbagi pesan error, perlindungan CSRF, dan pengikatan model untuk rute web.
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],

        // Menjalankan pembatasan jumlah permintaan dan pengikatan model untuk rute api.
        'api' => [
            \Illuminate\Routing\Middleware\ThrottleRequests::class . ':api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],
    ];

    // Menentukan alias middleware yang dapat dipanggil dengan nama singkat pada rute.
    protected $middlewareAliases = [
        // Menyediakan alias middleware bawaan Laravel untuk autentikasi, cache, otorisasi, tamu, konfirmasi password, tanda tangan, pembatasan permintaan, dan verifikasi email.
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,

        // Menyediakan alias middleware khusus aplikasi: auth.session untuk memastikan sesi login valid dan role untuk membatasi akses berdasarkan role pengguna.
        'auth.session' => \App\Http\Middleware\EnsureAuthenticated::class,
        'role' => \App\Http\Middleware\EnsureRole::class,
    ];
}