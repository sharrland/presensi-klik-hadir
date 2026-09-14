<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menambahkan status 'Cuti' pada kolom status tabel presensi. Sebelumnya
 * pengajuan Cuti yang disetujui ditulis dengan status 'Izin' karena enum
 * status belum mengenal 'Cuti', migration ini memisahkan status tersebut
 * agar rekap presensi bisa membedakan Izin / Sakit / Cuti masing-masing
 * dengan kode & warna sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `presensi` MODIFY `status` ENUM('Hadir','Terlambat','Izin','Sakit','Alpha','Cuti') NOT NULL");
    }

    public function down(): void
    {
        // Mengembalikan baris berstatus Cuti menjadi Izin sebelum enum status dipersempit kembali.
        DB::statement("UPDATE `presensi` SET `status` = 'Izin' WHERE `status` = 'Cuti'");
        DB::statement("ALTER TABLE `presensi` MODIFY `status` ENUM('Hadir','Terlambat','Izin','Sakit','Alpha') NOT NULL");
    }
};