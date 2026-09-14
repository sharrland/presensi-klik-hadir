<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * File bukti disimpan di disk dengan nama unik (mis. hash acak dari
 * Laravel), jadi nama file/foto ASLI yang dilampirkan karyawan hilang
 * begitu saja jika tidak disimpan terpisah. Kolom ini menyimpan nama file
 * asli tersebut supaya admin (penerima lampiran) melihat nama file/foto
 * yang persis sama seperti yang dilampirkan karyawan, bukan nama hash-nya.
 * Nullable + fallback ke basename(bukti) untuk baris lama yang sudah ada
 * sebelum kolom ini ditambahkan (lihat izin-detail.blade.php).
 *
 * File output ini adalah pindahan dari repo: taruh di
 * database/migrations/ pada folder proyek Anda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            $table->string('bukti_nama_asli')->nullable()->after('bukti');
        });
    }

    public function down(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            $table->dropColumn('bukti_nama_asli');
        });
    }
};