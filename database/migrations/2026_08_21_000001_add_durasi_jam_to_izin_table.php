<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan kolom durasi dan jam izin pada tabel izin agar pengajuan izin atau sakit dapat dibuat untuk beberapa jam.
return new class extends Migration
{
    // Menambahkan kolom durasi, jam_mulai, dan jam_selesai pada tabel izin ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel izin dengan kolom tambahan.
        Schema::table('izin', function (Blueprint $table) {
            // Menentukan durasi pengajuan: Hari untuk sehari penuh (nilai bawaan, berlaku juga untuk Cuti dan Lembur) atau Jam untuk beberapa jam pada tanggal mulai (hanya Izin dan Sakit).
            $table->enum('durasi', ['Hari', 'Jam'])->default('Hari')->after('jenis')
                ->comment('Hari = sehari penuh (default, berlaku juga untuk Cuti/Lembur). Jam = beberapa jam pada tanggal_mulai, hanya untuk Izin/Sakit.');
            // Menyimpan jam mulai izin ketika durasi Jam; nilai kosong untuk durasi Hari.
            $table->time('jam_mulai')->nullable()->after('tanggal_selesai')
                ->comment('Jam mulai izin ketika durasi = Jam; NULL untuk durasi Hari.');
            // Menyimpan jam selesai izin ketika durasi Jam; nilai kosong untuk durasi Hari.
            $table->time('jam_selesai')->nullable()->after('jam_mulai')
                ->comment('Jam selesai izin ketika durasi = Jam; NULL untuk durasi Hari.');
        });
    }

    // Menghapus kolom durasi, jam_mulai, dan jam_selesai dari tabel izin ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel izin dengan menghapus kolom tambahan.
        Schema::table('izin', function (Blueprint $table) {
            $table->dropColumn(['durasi', 'jam_mulai', 'jam_selesai']);
        });
    }
};