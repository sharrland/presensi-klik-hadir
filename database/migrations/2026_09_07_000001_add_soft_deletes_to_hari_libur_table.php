<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan fitur penghapusan lunak (soft delete) pada tabel hari_libur agar data yang dihapus masih tersimpan sebagai riwayat.
return new class extends Migration
{
    // Menambahkan kolom deleted_at pada tabel hari_libur ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel hari_libur dengan kolom tambahan.
        Schema::table('hari_libur', function (Blueprint $table) {
            // Menambahkan kolom deleted_at sebagai penanda data yang dihapus secara lunak, setelah kolom created_at.
            $table->softDeletes()->after('created_at');
        });
    }

    // Menghapus kolom deleted_at dari tabel hari_libur ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel hari_libur dengan menghapus kolom tambahan.
        Schema::table('hari_libur', function (Blueprint $table) {
            // Menghapus kolom penanda penghapusan lunak.
            $table->dropSoftDeletes();
        });
    }
};