<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menghapus kolom jumlah_riwayat_presensi dari tabel pengaturan karena tidak lagi dipakai.
return new class extends Migration
{
    // Menghapus kolom jumlah_riwayat_presensi dari tabel pengaturan ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel pengaturan dengan menghapus kolom.
        Schema::table('pengaturan', function (Blueprint $table) {
            // Menghapus kolom jumlah_riwayat_presensi.
            $table->dropColumn('jumlah_riwayat_presensi');
        });
    }

    // Mengembalikan kolom jumlah_riwayat_presensi pada tabel pengaturan ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel pengaturan dengan menambahkan kembali kolom.
        Schema::table('pengaturan', function (Blueprint $table) {
            // Menambahkan kembali kolom jumlah_riwayat_presensi dengan nilai bawaan 4, setelah kolom id.
            $table->unsignedTinyInteger('jumlah_riwayat_presensi')->default(4)->after('id');
        });
    }
};