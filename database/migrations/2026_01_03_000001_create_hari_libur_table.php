<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel hari_libur yang menyimpan data hari libur untuk seluruh karyawan atau karyawan tertentu.
return new class extends Migration
{
    // Membuat tabel hari_libur ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel hari libur ke dalam database.
        Schema::create('hari_libur', function (Blueprint $table) {
            // Menentukan id_libur sebagai kunci utama tabel.
            $table->id('id_libur');
            // Menyimpan tanggal mulai dan tanggal selesai hari libur.
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            // Menentukan jenis hari libur dengan nilai bawaan Lainnya.
            $table->enum('jenis_libur', ['Libur Nasional', 'Cuti Bersama', 'Libur Mingguan', 'Lainnya'])->default('Lainnya');
            // Menghubungkan hari libur dengan karyawan tertentu; nilai kosong berarti berlaku untuk semua karyawan, dan data ikut terhapus apabila data karyawan dihapus.
            $table->foreignId('id_karyawan')->nullable()->constrained('karyawan', 'id_karyawan')->cascadeOnDelete()->cascadeOnUpdate();
            // Menyimpan keterangan hari libur yang bersifat opsional.
            $table->text('keterangan')->nullable();
            // Menyimpan waktu pembuatan data hari libur dengan nilai bawaan waktu saat ini.
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    // Menghapus tabel hari_libur ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel hari_libur apabila tabel tersebut tersedia.
        Schema::dropIfExists('hari_libur');
    }
};