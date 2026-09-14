<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel izin untuk menyimpan pengajuan Izin/Sakit/Cuti karyawan beserta status persetujuannya.
     */
    public function up(): void
    {
        Schema::create('izin', function (Blueprint $table) {
            $table->id('id_izin');
            $table->foreignId('id_karyawan')->constrained('karyawan', 'id_karyawan')->cascadeOnDelete()->cascadeOnUpdate();
            $table->enum('jenis', ['Izin', 'Sakit', 'Cuti']);
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->text('alasan')->nullable();
            $table->enum('status', ['Menunggu', 'Disetujui', 'Ditolak'])->default('Menunggu');
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    /**
     * Menghapus tabel izin ketika migration dibatalkan (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('izin');
    }
};