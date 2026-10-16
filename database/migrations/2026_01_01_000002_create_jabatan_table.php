<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel jabatan yang menyimpan data master jabatan karyawan.
return new class extends Migration
{
    // Membuat tabel jabatan ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel master jabatan ke dalam database.
        Schema::create('jabatan', function (Blueprint $table) {
            // Menentukan id_jabatan sebagai kunci utama tabel.
            $table->id('id_jabatan');
            // Menyimpan nama jabatan.
            $table->string('nama_jabatan', 100);
            // Menentukan status jabatan (aktif atau nonaktif) dengan nilai bawaan aktif.
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            // Menyimpan waktu pembuatan data jabatan dengan nilai bawaan waktu saat ini.
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    // Menghapus tabel jabatan ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel jabatan apabila tabel tersebut tersedia.
        Schema::dropIfExists('jabatan');
    }
};