<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel pengaturan yang menyimpan konfigurasi presensi, seperti foto selfie dan radius lokasi.
return new class extends Migration
{
    // Membuat tabel pengaturan ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel pengaturan presensi ke dalam database.
        Schema::create('pengaturan', function (Blueprint $table) {
            // Menentukan ID otomatis sebagai kunci utama tabel.
            $table->id();
            // Menyimpan jumlah riwayat presensi yang ditampilkan dengan nilai bawaan 4.
            $table->unsignedTinyInteger('jumlah_riwayat_presensi')->default(4);
            // Menyimpan daftar hari kerja dalam format JSON yang bersifat opsional.
            $table->json('hari_kerja')->nullable();
            // Menentukan apakah presensi wajib menggunakan foto selfie, dengan nilai bawaan aktif.
            $table->boolean('gunakan_foto_selfie')->default(true);
            // Menentukan apakah presensi dibatasi oleh radius lokasi, dengan nilai bawaan aktif.
            $table->boolean('gunakan_radius_lokasi')->default(true);
            // Menyimpan titik koordinat (lintang dan bujur) lokasi acuan presensi yang bersifat opsional.
            $table->decimal('latitude', 10, 6)->nullable();
            $table->decimal('longitude', 10, 6)->nullable();
            // Menyimpan nilai radius presensi dengan nilai bawaan 1.
            $table->decimal('radius_nilai', 8, 2)->default(1);
            // Menentukan satuan radius (Meter atau Kilometer) dengan nilai bawaan Kilometer.
            $table->enum('radius_satuan', ['Meter', 'Kilometer'])->default('Kilometer');
            // Menyimpan waktu pembuatan dan pembaruan pengaturan.
            $table->timestamps();
        });
    }

    // Menghapus tabel pengaturan ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel pengaturan apabila tabel tersebut tersedia.
        Schema::dropIfExists('pengaturan');
    }
};