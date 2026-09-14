<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom konfigurasi lembur dan batas waktu presensi pada tabel shift.
     */
    public function up(): void
    {
        Schema::table('shift', function (Blueprint $table) {
            $table->boolean('batas_waktu_presensi')->default(true)->after('jam_pulang')
                ->comment('TRUE jika shift ini memakai buffer awal, toleransi keterlambatan, dan shift lintas hari untuk validasi jam presensi');
            $table->boolean('status_lembur')->default(false)->after('lintas_hari')
                ->comment('TRUE jika shift ini punya rentang jam lembur yang diperbolehkan');
            $table->time('mulai_lembur')->nullable()->after('status_lembur')
                ->comment('Jam mulai rentang lembur yang diperbolehkan, hanya dipakai jika status_lembur TRUE');
            $table->time('selesai_lembur')->nullable()->after('mulai_lembur')
                ->comment('Jam selesai rentang lembur yang diperbolehkan, hanya dipakai jika status_lembur TRUE. Boleh melewati tengah malam.');
        });

        // Menentukan buffer_awal & toleransi menjadi nullable dengan raw SQL karena
        // doctrine/dbal tidak terpasang sehingga Blueprint::change() tidak bisa dipakai.
        // Kedua kolom menjadi opsional karena kini hanya berlaku jika batas_waktu_presensi = true.
        DB::statement("ALTER TABLE shift MODIFY buffer_awal INT UNSIGNED NULL DEFAULT 120 COMMENT 'Menit sebelum jam_masuk, tombol presensi mulai muncul (hanya jika batas_waktu_presensi aktif)'");
        DB::statement("ALTER TABLE shift MODIFY toleransi INT UNSIGNED NULL DEFAULT 15 COMMENT 'Menit setelah jam_masuk, batas status masih Hadir (hanya jika batas_waktu_presensi aktif)'");
    }

    public function down(): void
    {
        // Mengembalikan buffer_awal & toleransi menjadi wajib diisi (NOT NULL) seperti semula.
        DB::statement("ALTER TABLE shift MODIFY buffer_awal INT UNSIGNED NOT NULL DEFAULT 120 COMMENT 'Menit sebelum jam_masuk, tombol presensi mulai muncul'");
        DB::statement("ALTER TABLE shift MODIFY toleransi INT UNSIGNED NOT NULL DEFAULT 15 COMMENT 'Menit setelah jam_masuk, batas status masih Hadir'");

        Schema::table('shift', function (Blueprint $table) {
            $table->dropColumn(['batas_waktu_presensi', 'status_lembur', 'mulai_lembur', 'selesai_lembur']);
        });
    }
};