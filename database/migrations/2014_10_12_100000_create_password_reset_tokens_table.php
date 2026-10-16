<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel password_reset_tokens yang menyimpan token pengaturan ulang password bawaan Laravel.
return new class extends Migration
{
    // Membuat tabel password_reset_tokens ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel token pengaturan ulang password ke dalam database.
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            // Menentukan email sebagai kunci utama karena setiap email hanya memiliki satu token aktif.
            $table->string('email')->primary();
            // Menyimpan token pengaturan ulang password.
            $table->string('token');
            // Menyimpan waktu pembuatan token sebagai dasar masa berlaku token.
            $table->timestamp('created_at')->nullable();
        });
    }

    // Menghapus tabel password_reset_tokens ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel password_reset_tokens apabila tabel tersebut tersedia.
        Schema::dropIfExists('password_reset_tokens');
    }
};