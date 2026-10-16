<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel personal_access_tokens yang menyimpan token akses pribadi (Laravel Sanctum).
return new class extends Migration
{
    // Membuat tabel personal_access_tokens ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel token akses pribadi ke dalam database.
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            // Menentukan ID otomatis sebagai kunci utama tabel.
            $table->id();
            // Menyimpan relasi polimorfik (tipe dan ID model pemilik token) beserta indeksnya.
            $table->morphs('tokenable');
            // Menyimpan nama token.
            $table->string('name');
            // Menyimpan token berupa hash 64 karakter yang bersifat unik.
            $table->string('token', 64)->unique();
            // Menyimpan daftar kemampuan (abilities) yang diizinkan untuk token.
            $table->text('abilities')->nullable();
            // Menyimpan waktu terakhir token digunakan dan waktu kedaluwarsa token.
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            // Menyimpan waktu pembuatan dan pembaruan data token.
            $table->timestamps();
        });
    }

    // Menghapus tabel personal_access_tokens ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel personal_access_tokens apabila tabel tersebut tersedia.
        Schema::dropIfExists('personal_access_tokens');
    }
};