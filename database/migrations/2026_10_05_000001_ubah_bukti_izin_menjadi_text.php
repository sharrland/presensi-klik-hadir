<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Digunakan untuk mengubah kolom bukti dan bukti_nama_file pada tabel izin menjadi TEXT agar dapat menyimpan beberapa bukti sekaligus.
return new class extends Migration
{
    // Mengubah tipe kolom bukti dan bukti_nama_file menjadi TEXT ketika migrasi dijalankan.
    public function up(): void
    {
        // Mengubah kolom bukti dan bukti_nama_file pada tabel izin menjadi TEXT yang boleh kosong.
        DB::statement('ALTER TABLE `izin` MODIFY `bukti` TEXT NULL DEFAULT NULL');
        DB::statement('ALTER TABLE `izin` MODIFY `bukti_nama_file` TEXT NULL DEFAULT NULL');
    }

    // Mengembalikan tipe kolom bukti dan bukti_nama_file menjadi VARCHAR ketika migrasi dibatalkan.
    public function down(): void
    {
        // Mengubah kolom bukti dan bukti_nama_file pada tabel izin kembali menjadi VARCHAR(255) yang boleh kosong.
        DB::statement('ALTER TABLE `izin` MODIFY `bukti` VARCHAR(255) NULL DEFAULT NULL');
        DB::statement('ALTER TABLE `izin` MODIFY `bukti_nama_file` VARCHAR(255) NULL DEFAULT NULL');
    }
};