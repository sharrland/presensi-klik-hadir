<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel hari_libur untuk menyimpan hari libur perusahaan maupun cuti per karyawan.
     */
    public function up(): void
    {
        Schema::create('hari_libur', function (Blueprint $table) {
            $table->id('id_libur');
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->enum('jenis_libur', ['Libur Nasional', 'Cuti Bersama', 'Libur Mingguan', 'Lainnya'])->default('Lainnya');
            // Menentukan cakupan hari libur: NULL pada id_karyawan berarti berlaku untuk semua karyawan.
            $table->foreignId('id_karyawan')->nullable()->constrained('karyawan', 'id_karyawan')->cascadeOnDelete()->cascadeOnUpdate();
            $table->text('keterangan')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    /**
     * Menghapus tabel hari_libur ketika migration dibatalkan (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('hari_libur');
    }
};