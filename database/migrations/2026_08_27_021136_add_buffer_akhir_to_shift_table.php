<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom buffer akhir pada tabel shift sebagai batas waktu tombol presensi pulang mulai tersedia.
return new class extends Migration
{
    // Menambahkan kolom buffer_akhir pada tabel shift ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel shift dengan kolom tambahan.
        Schema::table('shift', function (Blueprint $table) {
            // Menyimpan buffer akhir, yaitu menit sebelum jam pulang ketika tombol presensi pulang mulai tersedia (hanya jika batas waktu presensi aktif), dengan nilai bawaan 60 setelah kolom buffer_awal.
            $table->unsignedInteger('buffer_akhir')->nullable()->default(60)->after('buffer_awal')
                ->comment('Menit sebelum jam_pulang, tombol presensi pulang mulai muncul (hanya jika batas_waktu_presensi aktif)');
        });
    }

    // Menghapus kolom buffer_akhir dari tabel shift ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel shift dengan menghapus kolom tambahan.
        Schema::table('shift', function (Blueprint $table) {
            $table->dropColumn('buffer_akhir');
        });
    }
};