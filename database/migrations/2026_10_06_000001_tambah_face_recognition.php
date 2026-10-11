<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur Face Recognition.
 * - karyawan.foto_wajah      : path foto referensi karyawan (disk 'presensi_private'), diunggah admin.
 * - karyawan.face_descriptor : "sidik wajah" foto referensi (JSON 128 angka) hasil ekstraksi di browser admin. Bukan foto.
 * - presensi.status_wajah_*  : hasil verifikasi wajah foto presensi masuk/pulang
 *                              (terverifikasi | tidak_terverifikasi | tidak_dapat_diverifikasi; NULL bila tidak ada foto).
 * - presensi.jarak_wajah_*   : jarak antara sidik wajah foto presensi dan foto referensi (makin kecil makin mirip).
 *
 * Migrasi ini AMAN dijalankan ulang (idempotent): setiap kolom hanya ditambahkan bila belum ada. Ini penting karena
 * database sering dibuat dari file .sql lama (tanpa kolom ini) atau .sql baru (sudah memuat kolom ini); tanpa
 * pengecekan, "php artisan migrate" bisa gagal dengan "Duplicate column name" pada salah satu kasus tersebut.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('karyawan', function (Blueprint $table) {
            if (! Schema::hasColumn('karyawan', 'foto_wajah')) {
                $table->string('foto_wajah')->nullable()->after('alamat');
            }
            if (! Schema::hasColumn('karyawan', 'face_descriptor')) {
                $table->text('face_descriptor')->nullable()->after('foto_wajah');
            }
        });

        Schema::table('presensi', function (Blueprint $table) {
            if (! Schema::hasColumn('presensi', 'status_wajah_masuk')) {
                $table->string('status_wajah_masuk', 30)->nullable();
            }
            if (! Schema::hasColumn('presensi', 'jarak_wajah_masuk')) {
                $table->decimal('jarak_wajah_masuk', 6, 4)->nullable();
            }
            if (! Schema::hasColumn('presensi', 'status_wajah_pulang')) {
                $table->string('status_wajah_pulang', 30)->nullable();
            }
            if (! Schema::hasColumn('presensi', 'jarak_wajah_pulang')) {
                $table->decimal('jarak_wajah_pulang', 6, 4)->nullable();
            }
        });
    }

    public function down(): void
    {
        $presensi = array_filter(
            ['status_wajah_masuk', 'jarak_wajah_masuk', 'status_wajah_pulang', 'jarak_wajah_pulang'],
            fn (string $kolom) => Schema::hasColumn('presensi', $kolom)
        );
        if ($presensi) {
            Schema::table('presensi', fn (Blueprint $table) => $table->dropColumn(array_values($presensi)));
        }

        $karyawan = array_filter(
            ['foto_wajah', 'face_descriptor'],
            fn (string $kolom) => Schema::hasColumn('karyawan', $kolom)
        );
        if ($karyawan) {
            Schema::table('karyawan', fn (Blueprint $table) => $table->dropColumn(array_values($karyawan)));
        }
    }
};