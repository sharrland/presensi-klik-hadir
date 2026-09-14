<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus kolom hari_kerja dari tabel pengaturan. Fitur "Hari Kerja" pada
 * Setting Presensi dihapus: karyawan dianggap kerja penuh setiap hari, dan
 * hari libur kini murni ditentukan manual lewat fitur Hari Libur (pola
 * Tanggal Tertentu / Hari Mingguan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan', function (Blueprint $table) {
            $table->dropColumn('hari_kerja');
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan', function (Blueprint $table) {
            $table->json('hari_kerja')->nullable()->after('jumlah_riwayat_presensi');
        });
    }
};