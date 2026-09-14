<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan Izin/Sakit sekarang bisa berupa "Jam" (beberapa jam pada
 * tanggal_mulai saja) selain "Hari" (sehari penuh, perilaku lama/default).
 * Cuti dan Lembur selalu "Hari" - divalidasi di IzinController, bukan di
 * level database, supaya pesan errornya bisa dalam Bahasa Indonesia yang
 * jelas.
 *
 * jam_mulai/jam_selesai di sini SENGAJA dibuat terpisah dari
 * jam_mulai_lembur/jam_selesai_lembur (lihat migration
 * 2026_08_16_000002) - kolom itu khusus untuk jenis Lembur, kolom ini
 * khusus untuk durasi "Jam" pada jenis Izin/Sakit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            $table->enum('durasi', ['Hari', 'Jam'])->default('Hari')->after('jenis')
                ->comment('Hari = sehari penuh (default, berlaku juga untuk Cuti/Lembur). Jam = beberapa jam pada tanggal_mulai, hanya untuk Izin/Sakit.');
            $table->time('jam_mulai')->nullable()->after('tanggal_selesai')
                ->comment('Jam mulai izin ketika durasi = Jam; NULL untuk durasi Hari.');
            $table->time('jam_selesai')->nullable()->after('jam_mulai')
                ->comment('Jam selesai izin ketika durasi = Jam; NULL untuk durasi Hari.');
        });
    }

    public function down(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            $table->dropColumn(['durasi', 'jam_mulai', 'jam_selesai']);
        });
    }
};