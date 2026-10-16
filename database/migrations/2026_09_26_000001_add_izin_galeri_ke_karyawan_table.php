<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom izin akses galeri pada tabel karyawan agar admin dapat mengizinkan karyawan memakai foto dari galeri saat presensi.
return new class extends Migration
{
    // Menambahkan kolom izin galeri pada tabel karyawan ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel karyawan dengan kolom tambahan.
        Schema::table('karyawan', function (Blueprint $table) {
            // Menentukan apakah izin galeri sedang aktif, dengan nilai bawaan nonaktif.
            $table->boolean('izin_galeri_aktif')->default(false)->after('tanggal_masuk');

            // Menyimpan tanggal batas berlaku izin galeri yang bersifat opsional.
            $table->date('izin_galeri_berlaku_sampai')->nullable()->after('izin_galeri_aktif');

            // Menyimpan alasan pemberian izin galeri yang bersifat opsional.
            $table->string('izin_galeri_alasan', 255)->nullable()->after('izin_galeri_berlaku_sampai');

            // Menyimpan ID admin yang memberikan izin galeri.
            $table->unsignedBigInteger('izin_galeri_diberikan_oleh')->nullable()->after('izin_galeri_alasan');
            // Menyimpan waktu izin galeri diberikan.
            $table->timestamp('izin_galeri_diberikan_pada')->nullable()->after('izin_galeri_diberikan_oleh');
        });
    }

    // Menghapus kolom izin galeri dari tabel karyawan ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel karyawan dengan menghapus kolom tambahan.
        Schema::table('karyawan', function (Blueprint $table) {
            $table->dropColumn([
                'izin_galeri_aktif',
                'izin_galeri_berlaku_sampai',
                'izin_galeri_alasan',
                'izin_galeri_diberikan_oleh',
                'izin_galeri_diberikan_pada',
            ]);
        });
    }
};