<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom foto dan koordinat GPS untuk presensi masuk dan pulang.
     */
    public function up(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->string('foto_masuk')->nullable()->after('jam_masuk');
            $table->decimal('latitude_masuk', 10, 6)->nullable()->after('foto_masuk');
            $table->decimal('longitude_masuk', 10, 6)->nullable()->after('latitude_masuk');
            $table->string('foto_pulang')->nullable()->after('jam_pulang');
            $table->decimal('latitude_pulang', 10, 6)->nullable()->after('foto_pulang');
            $table->decimal('longitude_pulang', 10, 6)->nullable()->after('latitude_pulang');
        });
    }

    /**
     * Menghapus kolom foto dan koordinat GPS presensi ketika migration dibatalkan (rollback).
     */
    public function down(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn([
                'foto_masuk', 'latitude_masuk', 'longitude_masuk',
                'foto_pulang', 'latitude_pulang', 'longitude_pulang',
            ]);
        });
    }
};