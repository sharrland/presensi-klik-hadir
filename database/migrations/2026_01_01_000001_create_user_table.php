<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel user untuk menyimpan akun login admin dan karyawan.
     */
    public function up(): void
    {
        Schema::create('user', function (Blueprint $table) {
            $table->id('id_user');
            $table->string('nama', 100);
            $table->string('username', 50)->unique();
            $table->string('email', 100)->unique();
            $table->string('password', 255)->comment('Disimpan dalam bentuk hash (bcrypt/argon2)');
            $table->enum('role', ['admin', 'karyawan'])->default('karyawan');
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Menghapus tabel user ketika migration dibatalkan (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('user');
    }
};