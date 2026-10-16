<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom jejak audit pada tabel izin (pemutus dan waktu keputusan) dan tabel presensi (pengoreksi dan waktu koreksi).
return new class extends Migration
{
    // Menambahkan kolom jejak audit pada tabel izin dan presensi ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel izin dengan kolom keputusan, hanya apabila kolom belum tersedia.
        Schema::table('izin', function (Blueprint $table) {
            // Memastikan kolom diputuskan_oleh belum ada, lalu menyimpan ID pengguna yang memutuskan pengajuan.
            if (! Schema::hasColumn('izin', 'diputuskan_oleh')) {
                $table->unsignedBigInteger('diputuskan_oleh')->nullable();
            }
            // Memastikan kolom diputuskan_pada belum ada, lalu menyimpan waktu keputusan pengajuan.
            if (! Schema::hasColumn('izin', 'diputuskan_pada')) {
                $table->dateTime('diputuskan_pada')->nullable();
            }
        });

        // Memperbarui struktur tabel presensi dengan kolom koreksi, hanya apabila kolom belum tersedia.
        Schema::table('presensi', function (Blueprint $table) {
            // Memastikan kolom dikoreksi_oleh belum ada, lalu menyimpan ID admin yang mengoreksi presensi.
            if (! Schema::hasColumn('presensi', 'dikoreksi_oleh')) {
                $table->unsignedBigInteger('dikoreksi_oleh')->nullable();
            }
            // Memastikan kolom dikoreksi_pada belum ada, lalu menyimpan waktu koreksi presensi.
            if (! Schema::hasColumn('presensi', 'dikoreksi_pada')) {
                $table->dateTime('dikoreksi_pada')->nullable();
            }
        });
    }

    // Menghapus kolom jejak audit ketika migrasi dibatalkan, hanya untuk kolom yang tersedia.
    public function down(): void
    {
        // Memeriksa setiap tabel dan menghapus kolom jejak audit yang tersedia.
        foreach (['izin' => ['diputuskan_oleh', 'diputuskan_pada'], 'presensi' => ['dikoreksi_oleh', 'dikoreksi_pada']] as $tabel => $kolom) {
            $ada = array_values(array_filter($kolom, fn (string $k) => Schema::hasColumn($tabel, $k)));
            if ($ada) {
                Schema::table($tabel, fn (Blueprint $table) => $table->dropColumn($ada));
            }
        }
    }
};