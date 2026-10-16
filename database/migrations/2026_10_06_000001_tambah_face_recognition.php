<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom Face Recognition: foto dan descriptor wajah pada tabel karyawan serta status dan jarak verifikasi wajah pada tabel presensi.
return new class extends Migration
{
    // Menambahkan kolom Face Recognition pada tabel karyawan dan presensi ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel karyawan dengan kolom wajah, hanya apabila kolom belum tersedia.
        Schema::table('karyawan', function (Blueprint $table) {
            // Memastikan kolom foto_wajah belum ada sebelum menambahkannya agar migrasi dapat dijalankan ulang dengan aman.
            if (! Schema::hasColumn('karyawan', 'foto_wajah')) {
                // Menyimpan path foto wajah referensi karyawan, setelah kolom alamat.
                $table->string('foto_wajah')->nullable()->after('alamat');
            }
            // Memastikan kolom face_descriptor belum ada sebelum menambahkannya.
            if (! Schema::hasColumn('karyawan', 'face_descriptor')) {
                // Menyimpan descriptor wajah karyawan sebagai teks, setelah kolom foto_wajah.
                $table->text('face_descriptor')->nullable()->after('foto_wajah');
            }
        });

        // Memperbarui struktur tabel presensi dengan kolom verifikasi wajah, hanya apabila kolom belum tersedia.
        Schema::table('presensi', function (Blueprint $table) {
            // Memastikan kolom status_wajah_masuk belum ada, lalu menyimpan status verifikasi wajah presensi masuk.
            if (! Schema::hasColumn('presensi', 'status_wajah_masuk')) {
                $table->string('status_wajah_masuk', 30)->nullable();
            }
            // Memastikan kolom jarak_wajah_masuk belum ada, lalu menyimpan jarak kemiripan wajah presensi masuk.
            if (! Schema::hasColumn('presensi', 'jarak_wajah_masuk')) {
                $table->decimal('jarak_wajah_masuk', 6, 4)->nullable();
            }
            // Memastikan kolom status_wajah_pulang belum ada, lalu menyimpan status verifikasi wajah presensi pulang.
            if (! Schema::hasColumn('presensi', 'status_wajah_pulang')) {
                $table->string('status_wajah_pulang', 30)->nullable();
            }
            // Memastikan kolom jarak_wajah_pulang belum ada, lalu menyimpan jarak kemiripan wajah presensi pulang.
            if (! Schema::hasColumn('presensi', 'jarak_wajah_pulang')) {
                $table->decimal('jarak_wajah_pulang', 6, 4)->nullable();
            }
        });
    }

    // Menghapus kolom Face Recognition ketika migrasi dibatalkan, hanya untuk kolom yang tersedia.
    public function down(): void
    {
        // Mengambil daftar kolom verifikasi wajah pada tabel presensi yang benar-benar tersedia.
        $presensi = array_filter(
            ['status_wajah_masuk', 'jarak_wajah_masuk', 'status_wajah_pulang', 'jarak_wajah_pulang'],
            fn (string $kolom) => Schema::hasColumn('presensi', $kolom)
        );
        // Menghapus kolom verifikasi wajah dari tabel presensi apabila terdapat kolom yang tersedia.
        if ($presensi) {
            Schema::table('presensi', fn (Blueprint $table) => $table->dropColumn(array_values($presensi)));
        }

        // Mengambil daftar kolom wajah pada tabel karyawan yang benar-benar tersedia.
        $karyawan = array_filter(
            ['foto_wajah', 'face_descriptor'],
            fn (string $kolom) => Schema::hasColumn('karyawan', $kolom)
        );
        // Menghapus kolom wajah dari tabel karyawan apabila terdapat kolom yang tersedia.
        if ($karyawan) {
            Schema::table('karyawan', fn (Blueprint $table) => $table->dropColumn(array_values($karyawan)));
        }
    }
};