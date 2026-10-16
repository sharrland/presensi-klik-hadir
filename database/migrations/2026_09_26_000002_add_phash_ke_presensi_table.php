<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom hash visual (pHash) foto dan penanda kemiripan foto pada tabel presensi sebagai bahan deteksi pemakaian foto yang sama.
return new class extends Migration
{
    // Menambahkan kolom pHash dan penanda kemiripan foto pada tabel presensi ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel presensi dengan kolom tambahan.
        Schema::table('presensi', function (Blueprint $table) {
            // Menyimpan hash visual foto presensi masuk dan pulang sebagai dasar pembandingan kemiripan foto.
            $table->string('phash_foto_masuk', 64)->nullable()->after('sumber_foto_masuk');
            $table->string('phash_foto_pulang', 64)->nullable()->after('sumber_foto_pulang');

            // Menandai apakah foto presensi masuk dan pulang mirip dengan foto presensi sebelumnya, dengan nilai bawaan tidak mirip.
            $table->boolean('foto_masuk_mirip_sebelumnya')->default(false)->after('phash_foto_masuk');
            $table->boolean('foto_pulang_mirip_sebelumnya')->default(false)->after('phash_foto_pulang');
        });
    }

    // Menghapus kolom pHash dan penanda kemiripan foto dari tabel presensi ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel presensi dengan menghapus kolom tambahan.
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn([
                'phash_foto_masuk',
                'foto_masuk_mirip_sebelumnya',
                'phash_foto_pulang',
                'foto_pulang_mirip_sebelumnya',
            ]);
        });
    }
};