<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel shift untuk menyimpan jadwal jam kerja beserta aturan buffer dan toleransi presensi.
     */
    public function up(): void
    {
        Schema::create('shift', function (Blueprint $table) {
            $table->id('id_shift');
            $table->string('nama_shift', 50);
            $table->time('jam_masuk');
            $table->time('jam_pulang');
            $table->unsignedInteger('buffer_awal')->default(120)
                ->comment('Menit sebelum jam_masuk, tombol presensi mulai muncul');
            $table->unsignedInteger('toleransi')->default(15)
                ->comment('Menit setelah jam_masuk, batas status masih Hadir');
            $table->boolean('lintas_hari')->default(false)
                ->comment('TRUE jika jam_pulang masuk hari berikutnya (shift malam)');
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    /**
     * Menghapus tabel shift ketika migration dibatalkan (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('shift');
    }
};