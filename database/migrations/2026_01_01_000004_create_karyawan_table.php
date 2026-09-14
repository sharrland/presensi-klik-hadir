<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel karyawan beserta relasi ke user, jabatan, dan shift.
     */
    public function up(): void
    {
        Schema::create('karyawan', function (Blueprint $table) {
            $table->id('id_karyawan');
            $table->foreignId('id_user')->constrained('user', 'id_user')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('id_jabatan')->constrained('jabatan', 'id_jabatan')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('id_shift')->constrained('shift', 'id_shift')->restrictOnDelete()->cascadeOnUpdate();
            $table->string('no_hp', 20)->nullable();
            $table->text('alamat')->nullable();
            $table->date('tanggal_masuk');
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    /**
     * Menghapus tabel karyawan ketika migration dibatalkan (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('karyawan');
    }
};