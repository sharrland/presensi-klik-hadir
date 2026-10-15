<?php

namespace App\Http\Middleware;

use App\Jobs\TandaiAlphaOtomatisJob;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

// Digunakan sebagai jalur cadangan penandaan Alpha otomatis (selain command CLI TandaiAlpha) dengan memicu TandaiAlphaOtomatisJob dari request web biasa,
// agar tetap berfungsi walaupun scheduler Laravel tidak diaktifkan sebagai cron job di server.
// Frekuensinya dibatasi melalui cache agar tidak berjalan di setiap request, dan job dipicu dengan dispatch(...)->afterResponse() sehingga tidak menahan response pengguna yang kebetulan memicu periode throttle baru.
class TandaiAlphaOtomatis
{
    // Menentukan kunci cache yang menyimpan waktu terakhir proses ini dijalankan.
    private const CACHE_KEY = 'presensi_tandai_alpha_terakhir_dijalankan';

    // Menentukan jeda waktu minimal (dalam menit) antar-eksekusi proses ini.
    private const THROTTLE_MENIT = 15;

    // Memicu proses penandaan Alpha otomatis dari request web, dibatasi hanya sekali setiap periode throttle agar tidak membebani setiap request.
    public function handle(Request $request, Closure $next)
    {
        // Memastikan proses belum dijalankan dalam periode throttle saat ini sebelum menjalankannya kembali.
        if (! Cache::has(self::CACHE_KEY)) {
            // Menyimpan penanda cache terlebih dahulu sebelum memproses agar request lain yang datang bersamaan tidak menjalankan proses yang sama secara paralel.
            Cache::put(self::CACHE_KEY, now(), now()->addMinutes(self::THROTTLE_MENIT));

            // Menunda eksekusi job hingga setelah response HTTP selesai dikirim agar tidak menahan response pengguna.
            TandaiAlphaOtomatisJob::dispatch()->afterResponse();
        }

        return $next($request);
    }
}