<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

// Digunakan untuk mengatur konfigurasi rute aplikasi, meliputi pembatasan laju permintaan (rate limiter) serta pemuatan berkas rute api dan web.
class RouteServiceProvider extends ServiceProvider
{
    // Menentukan halaman tujuan bawaan setelah pengguna berhasil melakukan autentikasi.
    public const HOME = '/home';

    // Digunakan untuk mendefinisikan pembatasan laju permintaan (rate limiter) serta memuat berkas rute api dan web.
    public function boot(): void
    {
        // Menentukan pembatasan rute API sebanyak 60 permintaan per menit untuk setiap pengguna, atau per IP apabila belum login.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Menentukan pembatasan percobaan LOGIN yang dihitung per kombinasi username dan IP, agar percobaan satu karyawan tidak ikut memblokir karyawan lain yang memakai jaringan (IP) yang sama.
        // Batas per IP dibuat longgar (hanya untuk menahan serangan massal), sedangkan batas ketat tetap berlaku per akun yang diserang.
        RateLimiter::for('login', function (Request $request) {
            $username = $request->input('username');
            $username = is_string($username) ? mb_strtolower(trim($username)) : '';

            return [
                Limit::perMinute(10)->by('login-akun:' . $username . '|' . $request->ip()),
                Limit::perMinute(120)->by('login-ip:' . $request->ip()),
            ];
        });

        // Menentukan pembatasan presensi masuk dan pulang yang dihitung per akun yang sedang login (id_user dari sesi), bukan per IP.
        RateLimiter::for('presensi', fn (Request $request) => Limit::perMinute(10)->by(self::kunciAkun($request, 'presensi')));

        // Menentukan pembatasan pengajuan Izin/Sakit/Cuti per akun.
        RateLimiter::for('pengajuan', fn (Request $request) => Limit::perMinute(10)->by(self::kunciAkun($request, 'pengajuan')));

        // Menentukan pembatasan keputusan Setujui/Tolak per akun.
        RateLimiter::for('keputusan', fn (Request $request) => Limit::perMinute(20)->by(self::kunciAkun($request, 'keputusan')));

        // Memuat berkas rute, yaitu routes/api.php dengan middleware api dan prefix api, serta routes/web.php dengan middleware web.
        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    // Menyusun kunci pembatasan berdasarkan id_user pada sesi (bila ada) sehingga setiap akun memiliki jatah sendiri; menggunakan IP hanya apabila sesi tidak berisi akun (misalnya request tanpa login yang tetap ditolak oleh middleware autentikasi).
    private static function kunciAkun(Request $request, string $nama): string
    {
        $idUser = $request->hasSession() ? $request->session()->get('auth_user.id_user') : null;

        return $nama . ':' . ($idUser ? 'u' . $idUser : 'ip' . $request->ip());
    }
}