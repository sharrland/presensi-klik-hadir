<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Digunakan untuk menambahkan status Cuti pada kolom status tabel presensi.
return new class extends Migration
{
    // Memperluas daftar nilai ENUM status presensi dengan status Cuti ketika migrasi dijalankan.
    public function up(): void
    {
        // Mengubah kolom status pada tabel presensi agar menerima nilai Cuti.
        DB::statement("ALTER TABLE `presensi` MODIFY `status` ENUM('Hadir','Terlambat','Izin','Sakit','Alpha','Cuti') NOT NULL");
    }

    // Mengembalikan daftar status presensi ke kondisi sebelumnya ketika migrasi dibatalkan.
    public function down(): void
    {
        // Mengubah data presensi berstatus Cuti menjadi Izin agar tidak ada nilai di luar daftar status lama.
        DB::statement("UPDATE `presensi` SET `status` = 'Izin' WHERE `status` = 'Cuti'");
        // Mengembalikan kolom status pada tabel presensi ke daftar nilai tanpa Cuti.
        DB::statement("ALTER TABLE `presensi` MODIFY `status` ENUM('Hadir','Terlambat','Izin','Sakit','Alpha') NOT NULL");
    }
};