<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom Liveness Detection pada tabel presensi, yaitu status dan jenis tantangan liveness untuk presensi masuk dan pulang.
return new class extends Migration
{
    // Menambahkan kolom Liveness Detection pada tabel presensi ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel presensi dengan kolom liveness, hanya apabila kolom belum tersedia.
        Schema::table('presensi', function (Blueprint $table) {
            // Memastikan kolom status_liveness_masuk belum ada, lalu menyimpan status liveness presensi masuk (lolos, tidak_lolos, atau tidak_dapat_diverifikasi).
            if (! Schema::hasColumn('presensi', 'status_liveness_masuk')) {
                $table->string('status_liveness_masuk', 30)->nullable();
            }
            // Memastikan kolom tantangan_liveness_masuk belum ada, lalu menyimpan jenis tantangan yang diberikan pada presensi masuk.
            if (! Schema::hasColumn('presensi', 'tantangan_liveness_masuk')) {
                $table->string('tantangan_liveness_masuk', 20)->nullable();
            }
            // Memastikan kolom status_liveness_pulang belum ada, lalu menyimpan status liveness presensi pulang.
            if (! Schema::hasColumn('presensi', 'status_liveness_pulang')) {
                $table->string('status_liveness_pulang', 30)->nullable();
            }
            // Memastikan kolom tantangan_liveness_pulang belum ada, lalu menyimpan jenis tantangan yang diberikan pada presensi pulang.
            if (! Schema::hasColumn('presensi', 'tantangan_liveness_pulang')) {
                $table->string('tantangan_liveness_pulang', 20)->nullable();
            }
        });
    }

    // Menghapus kolom Liveness Detection ketika migrasi dibatalkan, hanya untuk kolom yang tersedia.
    public function down(): void
    {
        // Mengambil daftar kolom liveness pada tabel presensi yang benar-benar tersedia.
        $kolom = array_filter(
            ['status_liveness_masuk', 'tantangan_liveness_masuk', 'status_liveness_pulang', 'tantangan_liveness_pulang'],
            fn (string $nama) => Schema::hasColumn('presensi', $nama)
        );
        // Menghapus kolom liveness dari tabel presensi apabila terdapat kolom yang tersedia.
        if ($kolom) {
            Schema::table('presensi', fn (Blueprint $table) => $table->dropColumn(array_values($kolom)));
        }
    }
};
