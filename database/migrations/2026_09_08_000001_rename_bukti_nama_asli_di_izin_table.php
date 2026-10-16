<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Digunakan untuk mengubah nama kolom bukti_nama_asli menjadi bukti_nama_file pada tabel izin.
return new class extends Migration
{
    // Mengubah nama kolom bukti pada tabel izin ketika migrasi dijalankan.
    public function up(): void
    {
        // Mengubah nama kolom bukti_nama_asli menjadi bukti_nama_file tanpa mengubah tipe datanya.
        DB::statement("ALTER TABLE `izin` CHANGE `bukti_nama_asli` `bukti_nama_file` VARCHAR(255) NULL DEFAULT NULL");
    }

    // Mengembalikan nama kolom bukti ketika migrasi dibatalkan.
    public function down(): void
    {
        // Mengubah nama kolom bukti_nama_file kembali menjadi bukti_nama_asli.
        DB::statement("ALTER TABLE `izin` CHANGE `bukti_nama_file` `bukti_nama_asli` VARCHAR(255) NULL DEFAULT NULL");
    }
};