<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

// Digunakan untuk mengatur jadwal perintah terjadwal (scheduler) dan pemuatan perintah Artisan pada aplikasi presensi.
class Kernel extends ConsoleKernel
{
    // Menentukan jadwal perintah yang dijalankan secara otomatis oleh scheduler Laravel.
    protected function schedule(Schedule $schedule): void
    {
        // Menjalankan perintah presensi:tandai-alpha setiap jam untuk menandai karyawan yang tidak melakukan presensi sebagai Alpha.
        $schedule->command('presensi:tandai-alpha')->hourly();

        // Menjalankan perintah presensi:bersihkan-foto setiap hari Minggu pukul 02.00 untuk mengarsipkan foto presensi dan bukti izin yang melewati masa simpan; perintah hanya menghapus bila FOTO_ARSIP_AKTIF=true dan tidak berjalan ganda bila proses sebelumnya belum selesai.
        $schedule->command('presensi:bersihkan-foto')->weeklyOn(0, '02:00')->withoutOverlapping();
    }

    // Memuat seluruh perintah Artisan yang tersedia pada aplikasi.
    protected function commands(): void
    {
        // Mengambil perintah Artisan kustom dari folder Commands.
        $this->load(__DIR__.'/Commands');

        // Memuat perintah berbasis closure dari file rute console.
        require base_path('routes/console.php');
    }
}