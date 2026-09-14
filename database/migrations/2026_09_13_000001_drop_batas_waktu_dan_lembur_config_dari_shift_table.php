<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus fitur toggle "Batas Waktu Presensi" dan konfigurasi rentang jam Lembur pada shift.
 *
 * Sejak revisi ini:
 * - buffer_awal, buffer_akhir, dan toleransi keterlambatan SELALU berlaku untuk semua shift
 *   (tidak lagi bergantung pada kolom gunakan_batas_waktu_presensi yang dihapus di sini).
 * - Shift tidak lagi memiliki aturan rentang jam lembur sendiri (gunakan_lembur, mulai_lembur,
 *   selesai_lembur dihapus); setiap pengajuan Lembur WAJIB mengisi jam mulai & selesai lembur
 *   secara manual (lihat IzinController::storeLembur()/updateLembur(), yang sejak sebelum revisi
 *   ini pun sudah selalu mewajibkan input manual tsb).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift', function (Blueprint $table) {
            $table->dropColumn([
                'gunakan_batas_waktu_presensi',
                'gunakan_lembur',
                'mulai_lembur',
                'selesai_lembur',
            ]);
        });

        // Catatan: buffer_awal, buffer_akhir, dan toleransi TIDAK diubah di sini - kolomnya tetap
        // nullable seperti sebelumnya (lihat migration add_lembur_config_to_shift_table dan
        // add_buffer_akhir_to_shift_table). Nilai NULL/0 tetap berarti "aturan tsb tidak berlaku"
        // untuk shift itu (lihat PresensiService::presensiMasuk()), bukan berarti wajib diisi -
        // sekarang berlaku demikian untuk SEMUA shift karena toggle gunakan_batas_waktu_presensi
        // sudah dihapus (dulu berperilaku begini hanya jika togglenya aktif).
    }

    public function down(): void
    {
        Schema::table('shift', function (Blueprint $table) {
            $table->boolean('gunakan_batas_waktu_presensi')->default(true)->after('jam_pulang')
                ->comment('TRUE jika shift ini memakai buffer awal, toleransi keterlambatan untuk validasi jam presensi');
            $table->boolean('gunakan_lembur')->default(false)->after('toleransi')
                ->comment('TRUE jika shift ini punya rentang jam lembur yang diperbolehkan');
            $table->time('mulai_lembur')->nullable()->after('gunakan_lembur')
                ->comment('Jam mulai rentang lembur yang diperbolehkan, hanya dipakai jika gunakan_lembur TRUE');
            $table->time('selesai_lembur')->nullable()->after('mulai_lembur')
                ->comment('Jam selesai rentang lembur yang diperbolehkan, hanya dipakai jika gunakan_lembur TRUE. Boleh melewati tengah malam.');
        });
    }
};