<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus kolom jumlah_riwayat_presensi dari tabel pengaturan. Kolom ini
 * sudah tidak dipakai di mana pun sejak fitur terkaitnya dihapus dari
 * halaman Setting Presensi, hanya tersisa hidden input dan aturan validasi
 * vestigial yang tidak berpengaruh ke logika apa pun. Konsisten dengan cara
 * migration 2026_08_15_000003 menghapus kolom hari_kerja yang bernasib sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan', function (Blueprint $table) {
            $table->dropColumn('jumlah_riwayat_presensi');
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan', function (Blueprint $table) {
            $table->unsignedTinyInteger('jumlah_riwayat_presensi')->default(4)->after('id');
        });
    }
};