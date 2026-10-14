<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak audit keputusan dan koreksi:
 * - izin.diputuskan_oleh / diputuskan_pada : id_user yang menyetujui/menolak pengajuan (Izin/Sakit/Cuti/Lembur) dan waktunya.
 * - presensi.dikoreksi_oleh / dikoreksi_pada : id_user admin yang terakhir mengoreksi baris presensi dan waktunya.
 *
 * Aman dijalankan ulang (setiap kolom hanya ditambahkan bila belum ada). Data lama dibiarkan NULL (tidak diketahui).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            if (! Schema::hasColumn('izin', 'diputuskan_oleh')) {
                $table->unsignedBigInteger('diputuskan_oleh')->nullable();
            }
            if (! Schema::hasColumn('izin', 'diputuskan_pada')) {
                $table->dateTime('diputuskan_pada')->nullable();
            }
        });

        Schema::table('presensi', function (Blueprint $table) {
            if (! Schema::hasColumn('presensi', 'dikoreksi_oleh')) {
                $table->unsignedBigInteger('dikoreksi_oleh')->nullable();
            }
            if (! Schema::hasColumn('presensi', 'dikoreksi_pada')) {
                $table->dateTime('dikoreksi_pada')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['izin' => ['diputuskan_oleh', 'diputuskan_pada'], 'presensi' => ['dikoreksi_oleh', 'dikoreksi_pada']] as $tabel => $kolom) {
            $ada = array_values(array_filter($kolom, fn (string $k) => Schema::hasColumn($tabel, $k)));
            if ($ada) {
                Schema::table($tabel, fn (Blueprint $table) => $table->dropColumn($ada));
            }
        }
    }
};