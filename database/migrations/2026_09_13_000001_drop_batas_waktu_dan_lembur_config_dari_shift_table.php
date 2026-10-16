<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menghapus kolom konfigurasi batas waktu presensi dan rentang lembur dari tabel shift karena tidak lagi dipakai.
return new class extends Migration
{
    // Menghapus kolom konfigurasi batas waktu presensi dan lembur dari tabel shift ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel shift dengan menghapus kolom.
        Schema::table('shift', function (Blueprint $table) {
            // Menghapus kolom gunakan_batas_waktu_presensi, gunakan_lembur, mulai_lembur, dan selesai_lembur.
            $table->dropColumn([
                'gunakan_batas_waktu_presensi',
                'gunakan_lembur',
                'mulai_lembur',
                'selesai_lembur',
            ]);
        });

    }

    // Mengembalikan kolom konfigurasi batas waktu presensi dan lembur pada tabel shift ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel shift dengan menambahkan kembali kolom.
        Schema::table('shift', function (Blueprint $table) {
            // Menambahkan kembali penanda penggunaan buffer awal dan toleransi keterlambatan untuk validasi jam presensi, dengan nilai bawaan aktif.
            $table->boolean('gunakan_batas_waktu_presensi')->default(true)->after('jam_pulang')
                ->comment('TRUE jika shift ini memakai buffer awal, toleransi keterlambatan untuk validasi jam presensi');
            // Menambahkan kembali penanda penggunaan rentang jam lembur dengan nilai bawaan nonaktif.
            $table->boolean('gunakan_lembur')->default(false)->after('toleransi')
                ->comment('TRUE jika shift ini punya rentang jam lembur yang diperbolehkan');
            // Menambahkan kembali kolom jam mulai rentang lembur yang hanya dipakai jika penggunaan lembur aktif.
            $table->time('mulai_lembur')->nullable()->after('gunakan_lembur')
                ->comment('Jam mulai rentang lembur yang diperbolehkan, hanya dipakai jika gunakan_lembur TRUE');
            // Menambahkan kembali kolom jam selesai rentang lembur yang hanya dipakai jika penggunaan lembur aktif dan boleh melewati tengah malam.
            $table->time('selesai_lembur')->nullable()->after('mulai_lembur')
                ->comment('Jam selesai rentang lembur yang diperbolehkan, hanya dipakai jika gunakan_lembur TRUE. Boleh melewati tengah malam.');
        });
    }
};