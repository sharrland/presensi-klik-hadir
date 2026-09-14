<?php

namespace App\Jobs;

use App\Services\PresensiService;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;

// Menjalankan PresensiService::tandaiAlphaOtomatis() sebagai job terpisah, DIPICU LEWAT dispatch(...)->afterResponse()
// dari App\Http\Middleware\TandaiAlphaOtomatis, bukan dijalankan langsung di tengah siklus request-response.
//
// afterResponse() menunda eksekusi job ini hingga SETELAH response HTTP selesai dikirim ke browser pengguna
// (lewat mekanisme terminating callback Laravel), sehingga pengguna yang kebetulan menjadi "pemicu" throttle
// window baru TIDAK ikut merasakan latency tambahan dari proses ini - berbeda dengan kondisi sebelumnya, di mana
// proses ini menahan response secara synchronous.
//
// Job ini SENGAJA TIDAK mengimplementasikan Illuminate\Contracts\Queue\ShouldQueue, karena afterResponse() sudah
// menjamin proses tidak menahan response terlepas dari QUEUE_CONNECTION di .env (termasuk saat memakai driver
// 'sync' bawaan). Bila di kemudian hari ingin proses ini benar-benar berjalan di worker queue terpisah (mis. agar
// tidak ikut membebani proses PHP-FPM yang sama), tinggal tambahkan implements ShouldQueue dan pastikan
// QUEUE_CONNECTION diarahkan ke driver queue sungguhan (database/redis), lalu jalankan `php artisan queue:work`.
class TandaiAlphaOtomatisJob
{
    use Dispatchable;
    use Queueable;

    // Menjalankan proses penandaan Alpha otomatis untuk karyawan aktif yang belum presensi masuk.
    public function handle(PresensiService $presensiService): void
    {
        $presensiService->tandaiAlphaOtomatis();
    }
}