<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom sumber foto (kamera atau galeri) pada tabel presensi.
return new class extends Migration
{
    // Menambahkan kolom sumber foto presensi masuk dan pulang ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel presensi dengan kolom tambahan.
        Schema::table('presensi', function (Blueprint $table) {
            // Menyimpan sumber foto presensi masuk (kamera atau galeri), setelah kolom foto_masuk.
            $table->enum('sumber_foto_masuk', ['kamera', 'galeri'])->nullable()->after('foto_masuk');
            // Menyimpan sumber foto presensi pulang (kamera atau galeri), setelah kolom foto_pulang.
            $table->enum('sumber_foto_pulang', ['kamera', 'galeri'])->nullable()->after('foto_pulang');
        });
    }

    // Menghapus kolom sumber foto dari tabel presensi ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel presensi dengan menghapus kolom tambahan.
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn(['sumber_foto_masuk', 'sumber_foto_pulang']);
        });
    }
};