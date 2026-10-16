<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menghapus kolom lintas_hari dari tabel shift karena tidak lagi dipakai.
return new class extends Migration
{
    // Menghapus kolom lintas_hari dari tabel shift ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel shift dengan menghapus kolom.
        Schema::table('shift', function (Blueprint $table) {
            // Menghapus kolom lintas_hari.
            $table->dropColumn('lintas_hari');
        });
    }

    // Mengembalikan kolom lintas_hari pada tabel shift ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel shift dengan menambahkan kembali kolom.
        Schema::table('shift', function (Blueprint $table) {
            // Menambahkan kembali kolom lintas_hari dengan nilai bawaan false, setelah kolom toleransi.
            $table->boolean('lintas_hari')->default(false)->after('toleransi');
        });
    }
};