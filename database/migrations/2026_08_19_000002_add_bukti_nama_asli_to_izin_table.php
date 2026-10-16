<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom nama asli file bukti pada tabel izin.
return new class extends Migration
{
    // Menambahkan kolom bukti_nama_asli pada tabel izin ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel izin dengan kolom tambahan.
        Schema::table('izin', function (Blueprint $table) {
            // Menyimpan nama asli file bukti yang dilampirkan karyawan dan bersifat opsional, setelah kolom bukti.
            $table->string('bukti_nama_asli')->nullable()->after('bukti');
        });
    }

    // Menghapus kolom bukti_nama_asli dari tabel izin ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel izin dengan menghapus kolom tambahan.
        Schema::table('izin', function (Blueprint $table) {
            // Menghapus kolom bukti_nama_asli.
            $table->dropColumn('bukti_nama_asli');
        });
    }
};