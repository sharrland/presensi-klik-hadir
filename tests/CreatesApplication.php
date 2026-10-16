<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

// Digunakan untuk menyediakan proses pembuatan instance aplikasi Laravel yang dibutuhkan oleh seluruh kelas pengujian.
trait CreatesApplication
{
    // Membuat dan mengembalikan instance aplikasi Laravel untuk keperluan pengujian.
    public function createApplication(): Application
    {
        // Mengambil instance aplikasi dari file bootstrap aplikasi.
        $app = require __DIR__.'/../bootstrap/app.php';

        // Menjalankan proses bootstrap kernel agar konfigurasi, service provider, dan komponen aplikasi siap digunakan saat pengujian.
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}