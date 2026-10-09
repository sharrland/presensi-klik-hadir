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
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('karyawan', function (Blueprint $table) {
            $table->string('foto_wajah')->nullable()->after('alamat');
            $table->text('face_descriptor')->nullable()->after('foto_wajah');
        });

        Schema::table('presensi', function (Blueprint $table) {
            $table->string('status_wajah_masuk', 30)->nullable();
            $table->decimal('jarak_wajah_masuk', 6, 4)->nullable();
            $table->string('status_wajah_pulang', 30)->nullable();
            $table->decimal('jarak_wajah_pulang', 6, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn(['status_wajah_masuk', 'jarak_wajah_masuk', 'status_wajah_pulang', 'jarak_wajah_pulang']);
        });

        Schema::table('karyawan', function (Blueprint $table) {
            $table->dropColumn(['foto_wajah', 'face_descriptor']);
        });
    }
};