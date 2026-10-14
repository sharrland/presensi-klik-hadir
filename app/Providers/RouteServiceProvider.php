<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Pembatasan percobaan LOGIN: dihitung per (username + IP) agar percobaan salah satu karyawan tidak ikut memblokir
        // karyawan lain yang memakai jaringan/Wi-Fi (IP) yang sama - sebelumnya throttle:5,1 dihitung per IP saja sehingga
        // karyawan ke-6 yang login dalam semenit di restoran yang sama langsung ditolak (HTTP 429). Batas per IP dibuat longgar
        // (hanya untuk menahan serangan massal), sedangkan batas ketat tetap berlaku per akun yang diserang.
        RateLimiter::for('login', function (Request $request) {
            $username = $request->input('username');
            $username = is_string($username) ? mb_strtolower(trim($username)) : '';

            return [
                Limit::perMinute(10)->by('login-akun:' . $username . '|' . $request->ip()),
                Limit::perMinute(120)->by('login-ip:' . $request->ip()),
            ];
        });

        // Pembatasan presensi masuk/pulang: dihitung per akun yang sedang login (id_user dari sesi), bukan per IP.
        RateLimiter::for('presensi', fn (Request $request) => Limit::perMinute(10)->by(self::kunciAkun($request, 'presensi')));

        // Pembatasan pengajuan Izin/Sakit/Cuti per akun.
        RateLimiter::for('pengajuan', fn (Request $request) => Limit::perMinute(10)->by(self::kunciAkun($request, 'pengajuan')));

        // Pembatasan keputusan Setujui/Tolak per akun.
        RateLimiter::for('keputusan', fn (Request $request) => Limit::perMinute(20)->by(self::kunciAkun($request, 'keputusan')));

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    // Menyusun kunci pembatasan berdasarkan id_user sesi (bila ada) sehingga tiap akun punya jatah sendiri; jatuh ke IP hanya
    // jika sesi tidak berisi akun (mis. request tanpa login yang tetap ditolak oleh middleware autentikasi).
    private static function kunciAkun(Request $request, string $nama): string
    {
        $idUser = $request->hasSession() ? $request->session()->get('auth_user.id_user') : null;

        return $nama . ':' . ($idUser ? 'u' . $idUser : 'ip' . $request->ip());
    }
}