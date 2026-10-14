<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        // Membuang parameter query bertipe array pada kunci yang seharusnya tunggal (mis. ?q[]=x) agar tidak menyebabkan error 500.
        \App\Http\Middleware\BersihkanParameterQuery::class,
        // Menyisipkan header keamanan dasar (nosniff, X-Frame-Options, CSP) pada SEMUA response,
        // termasuk web dan api - lihat Temuan #17 pada laporan audit keamanan Klik Hadir.
        \App\Http\Middleware\SecureHeaders::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            // TandaiAlphaOtomatis TIDAK lagi didaftarkan di sini.
            // Sebelumnya middleware ini berjalan di SEMUA request web,
            // termasuk halaman publik yang belum butuh login sama sekali
            // (mis. GET /login) - setiap pengunjung/bot yang membuka
            // halaman itu berpotensi memicu query ke seluruh karyawan aktif
            // (di-throttle 15 menit, tapi tetap beban yang tidak perlu di
            // endpoint yang seharusnya ringan). Sekarang didaftarkan hanya
            // pada grup rute yang sudah mensyaratkan sesi aktif - lihat
            // routes/web.php (Route::middleware(['auth.session', ...])).
        ],

        'api' => [
            \Illuminate\Routing\Middleware\ThrottleRequests::class . ':api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],
    ];

    /**
     * The application's middleware aliases.
     *
     * @var array<string, class-string|string>
     */
    protected $middlewareAliases = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,

        // Presensi Resto custom middleware
        'auth.session' => \App\Http\Middleware\EnsureAuthenticated::class,
        'role' => \App\Http\Middleware\EnsureRole::class,
    ];
}