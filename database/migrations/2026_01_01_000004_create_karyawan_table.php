<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel karyawan yang menyimpan data master karyawan beserta relasi ke akun, jabatan, dan shift.
return new class extends Migration
{
    // Membuat tabel karyawan ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel master karyawan ke dalam database.
        Schema::create('karyawan', function (Blueprint $table) {
            // Menentukan id_karyawan sebagai kunci utama tabel.
            $table->id('id_karyawan');
            // Menghubungkan karyawan dengan akun pada tabel user; data karyawan ikut terhapus apabila akun dihapus.
            $table->foreignId('id_user')->constrained('user', 'id_user')->cascadeOnDelete()->cascadeOnUpdate();
            // Menghubungkan karyawan dengan jabatan; jabatan tidak dapat dihapus selama masih dipakai karyawan.
            $table->foreignId('id_jabatan')->constrained('jabatan', 'id_jabatan')->restrictOnDelete()->cascadeOnUpdate();
            // Menghubungkan karyawan dengan shift; shift tidak dapat dihapus selama masih dipakai karyawan.
            $table->foreignId('id_shift')->constrained('shift', 'id_shift')->restrictOnDelete()->cascadeOnUpdate();
            // Menyimpan nomor HP karyawan yang bersifat opsional.
            $table->string('no_hp', 20)->nullable();
            // Menyimpan alamat karyawan yang bersifat opsional.
            $table->text('alamat')->nullable();
            // Menyimpan tanggal masuk karyawan.
            $table->date('tanggal_masuk');
            // Menyimpan waktu pembuatan data karyawan dengan nilai bawaan waktu saat ini.
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    // Menghapus tabel karyawan ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel karyawan apabila tabel tersebut tersedia.
        Schema::dropIfExists('karyawan');
    }
};