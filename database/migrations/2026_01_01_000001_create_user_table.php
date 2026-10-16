<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel user yang menyimpan akun login admin dan karyawan.
return new class extends Migration
{
    // Membuat tabel user ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel akun pengguna ke dalam database.
        Schema::create('user', function (Blueprint $table) {
            // Menentukan id_user sebagai kunci utama tabel.
            $table->id('id_user');
            // Menyimpan nama lengkap pengguna.
            $table->string('nama', 100);
            // Menyimpan username untuk login yang bersifat unik.
            $table->string('username', 50)->unique();
            // Menyimpan email pengguna yang bersifat unik dan dapat dipakai untuk login.
            $table->string('email', 100)->unique();
            // Menyimpan password dalam bentuk hash, bukan teks asli.
            $table->string('password', 255)->comment('Disimpan dalam bentuk hash (bcrypt/argon2)');
            // Menentukan role pengguna (admin atau karyawan) dengan nilai bawaan karyawan.
            $table->enum('role', ['admin', 'karyawan'])->default('karyawan');
            // Menentukan status akun (aktif atau nonaktif) dengan nilai bawaan aktif.
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            // Menyimpan waktu pembuatan akun dengan nilai bawaan waktu saat ini.
            $table->timestamp('created_at')->nullable()->useCurrent();
            // Menyimpan waktu pembaruan akun yang otomatis berubah setiap data diperbarui.
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
        });
    }

    // Menghapus tabel user ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel user apabila tabel tersebut tersedia.
        Schema::dropIfExists('user');
    }
};