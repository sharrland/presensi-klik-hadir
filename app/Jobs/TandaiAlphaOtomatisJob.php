<?php

namespace App\Jobs;

use App\Services\PresensiService;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;

// Digunakan untuk menjalankan PresensiService::tandaiAlphaOtomatis() sebagai job terpisah, yang dipicu melalui dispatch(...)->afterResponse() dari App\Http\Middleware\TandaiAlphaOtomatis.
// afterResponse() menunda eksekusi hingga response HTTP selesai dikirim ke browser, sehingga pengguna yang memicu jendela throttle baru tidak merasakan tambahan waktu tunggu dari proses ini.
// Job ini sengaja tidak mengimplementasikan ShouldQueue karena afterResponse() sudah memastikan proses tidak menahan response, termasuk saat QUEUE_CONNECTION memakai driver 'sync'.
// Apabila proses ingin dijalankan oleh worker queue terpisah, tambahkan implements ShouldQueue, arahkan QUEUE_CONNECTION ke driver queue sungguhan (database atau redis), lalu jalankan `php artisan queue:work`.
class TandaiAlphaOtomatisJob
{
    // Menyediakan kemampuan dispatch() agar job dapat dipicu dari middleware.
    use Dispatchable;
    // Menyediakan pengaturan antrian (queue) bawaan Laravel untuk job ini.
    use Queueable;

    // Menjalankan proses penandaan Alpha otomatis untuk karyawan aktif yang belum presensi masuk melalui PresensiService.
    public function handle(PresensiService $presensiService): void
    {
        $presensiService->tandaiAlphaOtomatis();
    }
}