<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel presensi untuk mencatat kehadiran harian karyawan berdasarkan shift yang berlaku.
     */
    public function up(): void
    {
        Schema::create('presensi', function (Blueprint $table) {
            $table->id('id_presensi');
            $table->foreignId('id_karyawan')->constrained('karyawan', 'id_karyawan')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('id_shift')->constrained('shift', 'id_shift')->restrictOnDelete()->cascadeOnUpdate()
                ->comment('Shift yang berlaku pada tanggal tsb (snapshot)');
            $table->date('tanggal')->comment('Tanggal acuan mulai shift, bukan tanggal pulang');
            $table->dateTime('jam_masuk')->nullable();
            $table->dateTime('jam_pulang')->nullable();
            $table->unsignedInteger('menit_terlambat')->default(0);
            $table->enum('status', ['Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpha']);
            $table->text('keterangan')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            // Membatasi satu baris presensi per karyawan per tanggal.
            $table->unique(['id_karyawan', 'tanggal'], 'uq_presensi_harian');
            // Mempercepat pencarian/filter presensi berdasarkan tanggal.
            $table->index('tanggal', 'idx_presensi_tanggal');
        });
    }

    /**
     * Menghapus tabel presensi ketika migration dibatalkan (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('presensi');
    }
};