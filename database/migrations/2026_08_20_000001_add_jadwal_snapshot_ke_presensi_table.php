<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom salinan (snapshot) jadwal masuk dan pulang shift pada tabel presensi.
return new class extends Migration
{
    // Menambahkan kolom jadwal_masuk dan jadwal_pulang pada tabel presensi ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel presensi dengan kolom tambahan.
        Schema::table('presensi', function (Blueprint $table) {
            // Menyimpan salinan target jam masuk shift pada saat presensi masuk terjadi, setelah kolom menit_terlambat.
            $table->dateTime('jadwal_masuk')->nullable()->after('menit_terlambat')
                ->comment('Snapshot target jam masuk shift pada saat presensi masuk terjadi');
            // Menyimpan salinan target jam pulang shift pada saat presensi masuk terjadi, setelah kolom jadwal_masuk.
            $table->dateTime('jadwal_pulang')->nullable()->after('jadwal_masuk')
                ->comment('Snapshot target jam pulang shift pada saat presensi masuk terjadi');
        });
    }

    // Menghapus kolom jadwal_masuk dan jadwal_pulang dari tabel presensi ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel presensi dengan menghapus kolom tambahan.
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn(['jadwal_masuk', 'jadwal_pulang']);
        });
    }
};