<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift', function (Blueprint $table) {
            // Mirrors buffer_awal: menit sebelum jam_pulang tombol Presensi
            // Pulang mulai muncul. Nullable karena hanya dipakai jika
            // batas_waktu_presensi TRUE (sama seperti buffer_awal & toleransi) -
            // lihat ShiftController::validated().
            $table->unsignedInteger('buffer_akhir')->nullable()->default(60)->after('buffer_awal')
                ->comment('Menit sebelum jam_pulang, tombol presensi pulang mulai muncul (hanya jika batas_waktu_presensi aktif)');
        });
    }

    public function down(): void
    {
        Schema::table('shift', function (Blueprint $table) {
            $table->dropColumn('buffer_akhir');
        });
    }
};