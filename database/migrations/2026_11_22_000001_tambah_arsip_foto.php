<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom pengarsipan foto: tanggal arsip foto presensi dan bukti izin (pembeda antara "sudah diarsipkan" dan "memang tanpa foto") serta hash SHA-256 berkas foto presensi sebagai jejak keaslian setelah berkas diarsipkan.
return new class extends Migration
{
    // Menambahkan kolom arsip dan hash pada tabel presensi dan izin ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel presensi dengan kolom tanggal arsip dan hash foto, hanya apabila kolom belum tersedia.
        Schema::table('presensi', function (Blueprint $table) {
            // Memastikan kolom foto_masuk_diarsipkan_pada belum ada, lalu menyimpan waktu berkas foto presensi masuk diarsipkan (null bila belum diarsipkan).
            if (! Schema::hasColumn('presensi', 'foto_masuk_diarsipkan_pada')) {
                $table->timestamp('foto_masuk_diarsipkan_pada')->nullable();
            }
            // Memastikan kolom foto_pulang_diarsipkan_pada belum ada, lalu menyimpan waktu berkas foto presensi pulang diarsipkan.
            if (! Schema::hasColumn('presensi', 'foto_pulang_diarsipkan_pada')) {
                $table->timestamp('foto_pulang_diarsipkan_pada')->nullable();
            }
            // Memastikan kolom sha256_foto_masuk belum ada, lalu menyimpan hash SHA-256 berkas foto presensi masuk saat disimpan.
            if (! Schema::hasColumn('presensi', 'sha256_foto_masuk')) {
                $table->string('sha256_foto_masuk', 64)->nullable();
            }
            // Memastikan kolom sha256_foto_pulang belum ada, lalu menyimpan hash SHA-256 berkas foto presensi pulang saat disimpan.
            if (! Schema::hasColumn('presensi', 'sha256_foto_pulang')) {
                $table->string('sha256_foto_pulang', 64)->nullable();
            }
        });

        // Memperbarui struktur tabel izin dengan kolom tanggal arsip bukti, hanya apabila kolom belum tersedia.
        Schema::table('izin', function (Blueprint $table) {
            // Memastikan kolom bukti_diarsipkan_pada belum ada, lalu menyimpan waktu berkas bukti pengajuan diarsipkan (nama file asli tetap tersimpan).
            if (! Schema::hasColumn('izin', 'bukti_diarsipkan_pada')) {
                $table->timestamp('bukti_diarsipkan_pada')->nullable();
            }
        });
    }

    // Menghapus kolom arsip dan hash ketika migrasi dibatalkan, hanya untuk kolom yang tersedia.
    public function down(): void
    {
        // Mengambil daftar kolom pada tabel presensi yang benar-benar tersedia lalu menghapusnya.
        $kolomPresensi = array_filter(
            ['foto_masuk_diarsipkan_pada', 'foto_pulang_diarsipkan_pada', 'sha256_foto_masuk', 'sha256_foto_pulang'],
            fn (string $nama) => Schema::hasColumn('presensi', $nama)
        );
        if ($kolomPresensi) {
            Schema::table('presensi', fn (Blueprint $table) => $table->dropColumn(array_values($kolomPresensi)));
        }

        // Menghapus kolom tanggal arsip bukti dari tabel izin apabila tersedia.
        if (Schema::hasColumn('izin', 'bukti_diarsipkan_pada')) {
            Schema::table('izin', fn (Blueprint $table) => $table->dropColumn('bukti_diarsipkan_pada'));
        }
    }
};
