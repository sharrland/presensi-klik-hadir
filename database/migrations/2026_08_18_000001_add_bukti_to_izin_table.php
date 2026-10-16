<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom bukti pendukung pada tabel izin.
return new class extends Migration
{
    // Menambahkan kolom bukti pada tabel izin ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel izin dengan kolom tambahan.
        Schema::table('izin', function (Blueprint $table) {
            // Menyimpan path file bukti pengajuan yang bersifat opsional, setelah kolom alasan.
            $table->string('bukti')->nullable()->after('alasan');
        });
    }

    // Menghapus kolom bukti dari tabel izin ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel izin dengan menghapus kolom tambahan.
        Schema::table('izin', function (Blueprint $table) {
            // Menghapus kolom bukti.
            $table->dropColumn('bukti');
        });
    }
};