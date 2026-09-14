<?php

namespace App\Http\Middleware;

use App\Jobs\TandaiAlphaOtomatisJob;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

// Digunakan sebagai jalur cadangan penandaan Alpha otomatis (selain command CLI TandaiAlpha),
// memicu TandaiAlphaOtomatisJob dari request web biasa, agar tetap berfungsi walau scheduler Laravel
// tidak diaktifkan sebagai cron job di server, dengan pembatasan frekuensi lewat cache agar tidak
// berjalan di setiap request.
//
// Job dipicu lewat dispatch(...)->afterResponse() (bukan dijalankan langsung/synchronous seperti sebelumnya)
// agar TIDAK menahan response ke pengguna yang kebetulan menjadi "pemicu" throttle window baru
class TandaiAlphaOtomatis
{
    // Menentukan kunci cache yang menyimpan waktu terakhir proses ini dijalankan.
    private const CACHE_KEY = 'presensi_tandai_alpha_terakhir_dijalankan';

    // Menentukan jeda waktu minimal (dalam menit) antar-eksekusi proses ini.
    private const THROTTLE_MENIT = 15;

    // Menjalankan proses penandaan Alpha otomatis sebelum request diproses,
    // dibatasi hanya sekali setiap periode throttle agar tidak membebani setiap request.
    public function handle(Request $request, Closure $next)
    {
        // Memastikan proses belum pernah dijalankan dalam periode throttle saat ini sebelum dijalankan kembali.
        if (! Cache::has(self::CACHE_KEY)) {
            // Menyimpan penanda cache terlebih dahulu sebelum memproses,
            // agar request lain yang datang bersamaan tidak ikut menjalankan proses yang sama secara paralel.
            Cache::put(self::CACHE_KEY, now(), now()->addMinutes(self::THROTTLE_MENIT));

            // Menunda eksekusi hingga SETELAH response HTTP selesai dikirim, agar tidak menahan response pengguna.
            TandaiAlphaOtomatisJob::dispatch()->afterResponse();
        }

        return $next($request);
    }
}