<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menghapus kolom hari_kerja dari tabel pengaturan karena tidak lagi dipakai.
return new class extends Migration
{
    // Menghapus kolom hari_kerja dari tabel pengaturan ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel pengaturan dengan menghapus kolom.
        Schema::table('pengaturan', function (Blueprint $table) {
            // Menghapus kolom hari_kerja.
            $table->dropColumn('hari_kerja');
        });
    }

    // Mengembalikan kolom hari_kerja pada tabel pengaturan ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel pengaturan dengan menambahkan kembali kolom.
        Schema::table('pengaturan', function (Blueprint $table) {
            // Menambahkan kembali kolom hari_kerja dalam format JSON yang bersifat opsional, setelah kolom jumlah_riwayat_presensi.
            $table->json('hari_kerja')->nullable()->after('jumlah_riwayat_presensi');
        });
    }
};