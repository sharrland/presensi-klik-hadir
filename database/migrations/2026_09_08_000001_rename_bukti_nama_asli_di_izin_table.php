<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mengganti nama kolom bukti_nama_asli menjadi bukti_nama_file agar lebih
 * jelas bedanya dengan kolom bukti: 'bukti' menyimpan path/nama file unik
 * di storage (dipakai sistem untuk membuka filenya), sedangkan kolom ini
 * menyimpan nama file ASLI saat diunggah karyawan (dipakai untuk
 * ditampilkan ke user). Nama lama ("nama asli") sering tertukar dengan
 * kolom 'bukti' itu sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `izin` CHANGE `bukti_nama_asli` `bukti_nama_file` VARCHAR(255) NULL DEFAULT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE `izin` CHANGE `bukti_nama_file` `bukti_nama_asli` VARCHAR(255) NULL DEFAULT NULL");
    }
};