<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan Izin/Sakit/Cuti kini boleh melampirkan hingga 3 gambar bukti. Kolom `bukti` (path file di storage) dan
 * `bukti_nama_file` (nama asli file) sebelumnya VARCHAR(255) dan hanya muat satu file, sehingga diubah menjadi TEXT
 * agar dapat menyimpan daftar (array JSON) path dan nama file. Data lama (satu path polos tanpa JSON) tetap valid
 * dan dibaca oleh Izin::daftarBukti() sebagai daftar berisi satu file, jadi tidak perlu konversi data.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `izin` MODIFY `bukti` TEXT NULL DEFAULT NULL');
        DB::statement('ALTER TABLE `izin` MODIFY `bukti_nama_file` TEXT NULL DEFAULT NULL');
    }

    public function down(): void
    {
        // Mengembalikan ke VARCHAR(255) akan memotong data bila sudah ada pengajuan dengan lebih dari satu bukti.
        DB::statement('ALTER TABLE `izin` MODIFY `bukti` VARCHAR(255) NULL DEFAULT NULL');
        DB::statement('ALTER TABLE `izin` MODIFY `bukti_nama_file` VARCHAR(255) NULL DEFAULT NULL');
    }
};