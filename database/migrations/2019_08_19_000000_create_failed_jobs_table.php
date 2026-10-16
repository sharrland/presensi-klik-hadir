<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel failed_jobs yang mencatat antrean (queue job) yang gagal diproses.
return new class extends Migration
{
    // Membuat tabel failed_jobs ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel pencatatan job yang gagal ke dalam database.
        Schema::create('failed_jobs', function (Blueprint $table) {
            // Menentukan ID otomatis sebagai kunci utama tabel.
            $table->id();
            // Menyimpan UUID unik setiap job yang gagal agar dapat dikenali tanpa duplikasi.
            $table->string('uuid')->unique();
            // Menyimpan nama koneksi dan antrean tempat job dijalankan.
            $table->text('connection');
            $table->text('queue');
            // Menyimpan isi data (payload) job beserta pesan pengecualian (exception) penyebab kegagalan.
            $table->longText('payload');
            $table->longText('exception');
            // Menyimpan waktu kegagalan job dengan nilai bawaan waktu saat ini.
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    // Menghapus tabel failed_jobs ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel failed_jobs apabila tabel tersebut tersedia.
        Schema::dropIfExists('failed_jobs');
    }
};