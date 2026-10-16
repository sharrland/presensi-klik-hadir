<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel izin yang menyimpan pengajuan izin, sakit, dan cuti karyawan.
return new class extends Migration
{
    // Membuat tabel izin ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel pengajuan izin ke dalam database.
        Schema::create('izin', function (Blueprint $table) {
            // Menentukan id_izin sebagai kunci utama tabel.
            $table->id('id_izin');
            // Menghubungkan pengajuan dengan karyawan; pengajuan ikut terhapus apabila data karyawan dihapus.
            $table->foreignId('id_karyawan')->constrained('karyawan', 'id_karyawan')->cascadeOnDelete()->cascadeOnUpdate();
            // Menentukan jenis pengajuan (Izin, Sakit, atau Cuti).
            $table->enum('jenis', ['Izin', 'Sakit', 'Cuti']);
            // Menyimpan tanggal mulai dan tanggal selesai pengajuan.
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            // Menyimpan alasan pengajuan yang bersifat opsional.
            $table->text('alasan')->nullable();
            // Menentukan status pengajuan (Menunggu, Disetujui, atau Ditolak) dengan nilai bawaan Menunggu.
            $table->enum('status', ['Menunggu', 'Disetujui', 'Ditolak'])->default('Menunggu');
            // Menyimpan waktu pembuatan pengajuan dengan nilai bawaan waktu saat ini.
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    // Menghapus tabel izin ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel izin apabila tabel tersebut tersedia.
        Schema::dropIfExists('izin');
    }
};