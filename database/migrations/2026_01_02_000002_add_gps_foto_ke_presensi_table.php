<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom foto dan koordinat GPS presensi masuk dan pulang pada tabel presensi.
return new class extends Migration
{
    // Menambahkan kolom foto dan koordinat pada tabel presensi ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel presensi dengan kolom tambahan.
        Schema::table('presensi', function (Blueprint $table) {
            // Menyimpan path foto presensi masuk, ditempatkan setelah kolom jam_masuk.
            $table->string('foto_masuk')->nullable()->after('jam_masuk');
            // Menyimpan koordinat lintang dan bujur lokasi presensi masuk.
            $table->decimal('latitude_masuk', 10, 6)->nullable()->after('foto_masuk');
            $table->decimal('longitude_masuk', 10, 6)->nullable()->after('latitude_masuk');
            // Menyimpan path foto presensi pulang beserta koordinat lintang dan bujur lokasi presensi pulang, ditempatkan setelah kolom jam_pulang.
            $table->string('foto_pulang')->nullable()->after('jam_pulang');
            $table->decimal('latitude_pulang', 10, 6)->nullable()->after('foto_pulang');
            $table->decimal('longitude_pulang', 10, 6)->nullable()->after('latitude_pulang');
        });
    }

    // Menghapus kolom foto dan koordinat dari tabel presensi ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel presensi dengan menghapus kolom tambahan.
        Schema::table('presensi', function (Blueprint $table) {
            // Menghapus kolom foto dan koordinat presensi masuk dan pulang.
            $table->dropColumn([
                'foto_masuk', 'latitude_masuk', 'longitude_masuk',
                'foto_pulang', 'latitude_pulang', 'longitude_pulang',
            ]);
        });
    }
};