<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan konfigurasi batas waktu presensi dan rentang lembur pada tabel shift.
return new class extends Migration
{
    // Menambahkan kolom konfigurasi lembur dan batas waktu presensi pada tabel shift ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel shift dengan kolom tambahan.
        Schema::table('shift', function (Blueprint $table) {
            // Menandai apakah shift memakai buffer awal, toleransi keterlambatan, dan shift lintas hari untuk validasi jam presensi.
            $table->boolean('batas_waktu_presensi')->default(true)->after('jam_pulang')
                ->comment('TRUE jika shift ini memakai buffer awal, toleransi keterlambatan, dan shift lintas hari untuk validasi jam presensi');
            // Menandai apakah shift memiliki rentang jam lembur yang diperbolehkan.
            $table->boolean('status_lembur')->default(false)->after('lintas_hari')
                ->comment('TRUE jika shift ini punya rentang jam lembur yang diperbolehkan');
            // Menyimpan jam mulai rentang lembur yang diperbolehkan, hanya dipakai jika status lembur aktif.
            $table->time('mulai_lembur')->nullable()->after('status_lembur')
                ->comment('Jam mulai rentang lembur yang diperbolehkan, hanya dipakai jika status_lembur TRUE');
            // Menyimpan jam selesai rentang lembur yang diperbolehkan, hanya dipakai jika status lembur aktif, dan boleh melewati tengah malam.
            $table->time('selesai_lembur')->nullable()->after('mulai_lembur')
                ->comment('Jam selesai rentang lembur yang diperbolehkan, hanya dipakai jika status_lembur TRUE. Boleh melewati tengah malam.');
        });

        // Mengubah kolom buffer_awal dan toleransi menjadi boleh kosong karena hanya dipakai jika batas waktu presensi aktif.
        DB::statement("ALTER TABLE shift MODIFY buffer_awal INT UNSIGNED NULL DEFAULT 120 COMMENT 'Menit sebelum jam_masuk, tombol presensi mulai muncul (hanya jika batas_waktu_presensi aktif)'");
        DB::statement("ALTER TABLE shift MODIFY toleransi INT UNSIGNED NULL DEFAULT 15 COMMENT 'Menit setelah jam_masuk, batas status masih Hadir (hanya jika batas_waktu_presensi aktif)'");
    }

    // Mengembalikan struktur tabel shift ke kondisi sebelumnya ketika migrasi dibatalkan.
    public function down(): void
    {
        // Mengembalikan kolom buffer_awal dan toleransi menjadi wajib diisi.
        DB::statement("ALTER TABLE shift MODIFY buffer_awal INT UNSIGNED NOT NULL DEFAULT 120 COMMENT 'Menit sebelum jam_masuk, tombol presensi mulai muncul'");
        DB::statement("ALTER TABLE shift MODIFY toleransi INT UNSIGNED NOT NULL DEFAULT 15 COMMENT 'Menit setelah jam_masuk, batas status masih Hadir'");

        // Menghapus kolom konfigurasi lembur dan batas waktu presensi dari tabel shift.
        Schema::table('shift', function (Blueprint $table) {
            $table->dropColumn(['batas_waktu_presensi', 'status_lembur', 'mulai_lembur', 'selesai_lembur']);
        });
    }
};