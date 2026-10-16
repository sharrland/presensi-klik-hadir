<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk menambahkan jenis pengajuan Lembur beserta kolom shift acuan dan jam lembur pada tabel izin.
return new class extends Migration
{
    // Menambahkan jenis Lembur dan kolom pendukung lembur pada tabel izin ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperluas daftar nilai ENUM jenis pengajuan dengan jenis Lembur.
        DB::statement("ALTER TABLE izin MODIFY jenis ENUM('Izin', 'Sakit', 'Cuti', 'Lembur') NOT NULL");

        // Memperbarui struktur tabel izin dengan kolom tambahan.
        Schema::table('izin', function (Blueprint $table) {
            // Menghubungkan pengajuan lembur dengan shift acuan; nilai kosong untuk Izin, Sakit, dan Cuti, serta menjadi kosong apabila shift dihapus.
            $table->foreignId('id_shift')->nullable()->after('id_karyawan')
                ->constrained('shift', 'id_shift')->nullOnDelete()
                ->comment('Shift acuan untuk pengajuan Lembur; NULL untuk Izin/Sakit/Cuti');
            // Menyimpan jam mulai lembur khusus pengajuan ini; nilai kosong berarti memakai aturan rentang lembur shift.
            $table->time('jam_mulai_lembur')->nullable()->after('tanggal_selesai')
                ->comment('Override jam mulai lembur untuk pengajuan ini; NULL berarti pakai aturan rentang lembur shift');
            // Menyimpan jam selesai lembur khusus pengajuan ini; nilai kosong berarti memakai aturan rentang lembur shift, dan boleh melewati tengah malam.
            $table->time('jam_selesai_lembur')->nullable()->after('jam_mulai_lembur')
                ->comment('Override jam selesai lembur untuk pengajuan ini; NULL berarti pakai aturan rentang lembur shift. Boleh melewati tengah malam.');
        });
    }

    // Mengembalikan struktur tabel izin ke kondisi sebelumnya ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel izin dengan menghapus kolom tambahan.
        Schema::table('izin', function (Blueprint $table) {
            // Menghapus relasi dan kolom id_shift beserta kolom jam mulai dan jam selesai lembur.
            $table->dropConstrainedForeignId('id_shift');
            $table->dropColumn(['jam_mulai_lembur', 'jam_selesai_lembur']);
        });

        // Mengembalikan daftar jenis pengajuan ke nilai tanpa Lembur.
        DB::statement("ALTER TABLE izin MODIFY jenis ENUM('Izin', 'Sakit', 'Cuti') NOT NULL");
    }
};