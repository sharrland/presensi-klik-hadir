<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel jabatan untuk menyimpan daftar posisi/jabatan karyawan.
     */
    public function up(): void
    {
        Schema::create('jabatan', function (Blueprint $table) {
            $table->id('id_jabatan');
            $table->string('nama_jabatan', 100);
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    /**
     * Menghapus tabel jabatan ketika migration dibatalkan (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('jabatan');
    }
};