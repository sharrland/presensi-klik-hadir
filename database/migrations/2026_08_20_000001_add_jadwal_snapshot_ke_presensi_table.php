<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sebelumnya "keterangan otomatis" pada Riwayat Presensi (lihat
 * PresensiController::keteranganPresensiOtomatis()) selalu dihitung ulang
 * dari jadwal SHIFT SAAT INI ($presensi->shift, relasi live) - artinya
 * kalau admin mengubah jam_masuk/jam_pulang/toleransi sebuah shift setelah
 * ada riwayat presensi lama, keterangan pada riwayat lama itu ikut berubah
 * mengikuti jadwal baru, padahal status & menit_terlambat yang tersimpan
 * masih memakai perhitungan lama - keduanya jadi bisa saling tidak sinkron.
 *
 * Kolom ini menyimpan snapshot jam_masuk_target/jam_pulang_target PADA
 * SAAT presensi masuk benar-benar terjadi (lihat
 * PresensiService::presensiMasuk()), supaya keterangan otomatis riwayat
 * lama tetap konsisten walau jadwal shift berubah di kemudian hari.
 * Nullable karena baris presensi lama (sebelum kolom ini ada) tidak punya
 * snapshot - PresensiController fallback ke jadwal() (live) untuk baris
 * semacam itu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->dateTime('jadwal_masuk')->nullable()->after('menit_terlambat')
                ->comment('Snapshot target jam masuk shift pada saat presensi masuk terjadi');
            $table->dateTime('jadwal_pulang')->nullable()->after('jadwal_masuk')
                ->comment('Snapshot target jam pulang shift pada saat presensi masuk terjadi');
        });
    }

    public function down(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn(['jadwal_masuk', 'jadwal_pulang']);
        });
    }
};