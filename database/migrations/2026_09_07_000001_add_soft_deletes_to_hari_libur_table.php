<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan soft delete (kolom deleted_at) pada tabel hari_libur.
 *
 * Dua alasan fitur ini dibutuhkan:
 * 1. Supaya saat admin menambahkan hari libur baru pada tanggal yang pernah
 *    dipakai lalu dihapus, sistem masih bisa mendeteksi riwayat tsb dan
 *    menampilkan informasinya.
 * 2. Supaya Rekap Presensi bulan yang sudah berlalu tetap menampilkan tanggal
 *    tsb sebagai "Libur" walau data Hari Libur yang menandainya kemudian
 *    terhapus (disengaja maupun tidak sengaja), karena rekap akan tetap
 *    menyertakan data yang sudah di-soft-delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hari_libur', function (Blueprint $table) {
            $table->softDeletes()->after('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('hari_libur', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};