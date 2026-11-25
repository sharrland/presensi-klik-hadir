<?php

// Digunakan untuk mendaftarkan rute halaman Uji Coba Presensi (sementara) yang dipakai admin mengevaluasi verifikasi wajah, liveness, lokasi, dan optimasi foto.
// Berkas ini dimuat dari routes/web.php di dalam grup auth.session dan role:admin; seluruh rute tidak menyimpan data apa pun ke database presensi.
//
// CARA MENGHAPUS SETELAH EVALUASI SELESAI (halaman ini tidak dipakai oleh bagian lain sistem):
// 1. Hapus blok "UJI COBA SEMENTARA" pada bagian akhir routes/web.php.
// 2. Hapus berkas: routes/uji-coba.php, config/ujicoba.php, app/Http/Controllers/UjiCobaController.php, resources/views/uji-coba/ (folder), public/assets/js/uji-coba.js.
// 3. Hapus baris UJI_COBA_AKTIF pada .env, lalu jalankan php artisan route:clear, config:clear, dan view:clear.

use App\Http\Controllers\UjiCobaController;
use Illuminate\Support\Facades\Route;

// Menyediakan halaman uji coba beserta endpoint pengujian (lokasi, foto kamera, foto galeri, kompresi foto) dengan pembatasan permintaan.
Route::prefix('uji-coba')->name('uji-coba.')->group(function () {
    // Menampilkan halaman uji coba presensi.
    Route::get('/', [UjiCobaController::class, 'index'])->name('index');
    // Menilai pembacaan GPS dengan aturan yang sama seperti validasi lokasi presensi.
    Route::post('/lokasi', [UjiCobaController::class, 'lokasi'])->middleware('throttle:60,1')->name('lokasi');
    // Menilai foto kamera (Face Recognition) dan hasil tantangan Liveness Detection tanpa menyimpan presensi.
    Route::post('/wajah', [UjiCobaController::class, 'wajah'])->middleware('throttle:60,1')->name('wajah');
    // Menilai foto galeri dengan Face Recognition dan dHash (deteksi foto lama) tanpa menyimpan presensi.
    Route::post('/galeri', [UjiCobaController::class, 'galeri'])->middleware('throttle:60,1')->name('galeri');
    // Menghapus dHash foto galeri uji coba yang tersimpan di sesi agar deteksi foto lama dapat dicoba dari awal.
    Route::post('/galeri/reset', [UjiCobaController::class, 'galeriReset'])->middleware('throttle:30,1')->name('galeri-reset');
    // Menilai Face Recognition pada gambar uji optimasi: wajah pada gambar asli, hasil peramban, dan hasil server dibandingkan dengan foto referensi karyawan (bila dipilih) dan antar versi.
    Route::post('/wajah-gambar', [UjiCobaController::class, 'wajahGambar'])->middleware('throttle:60,1')->name('wajah-gambar');
    // Mengompres gambar yang diunggah memakai aturan optimasi foto lalu menghapusnya kembali.
    Route::post('/kompres', [UjiCobaController::class, 'kompres'])->middleware('throttle:30,1')->name('kompres');
});