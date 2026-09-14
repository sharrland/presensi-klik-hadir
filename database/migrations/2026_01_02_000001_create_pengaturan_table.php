<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel pengaturan sebagai tabel konfigurasi tunggal (single-row):
     * baris dengan id 1 selalu dianggap sebagai konfigurasi aktif, aturan ini
     * ditegakkan pada model Pengaturan, bukan pada skema tabel.
     */
    public function up(): void
    {
        Schema::create('pengaturan', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('jumlah_riwayat_presensi')->default(4);
            $table->json('hari_kerja')->nullable();
            $table->boolean('gunakan_foto_selfie')->default(true);
            $table->boolean('gunakan_radius_lokasi')->default(true);
            $table->decimal('latitude', 10, 6)->nullable();
            $table->decimal('longitude', 10, 6)->nullable();
            $table->decimal('radius_nilai', 8, 2)->default(1);
            $table->enum('radius_satuan', ['Meter', 'Kilometer'])->default('Kilometer');
            $table->timestamps();
        });
    }

    /**
     * Menghapus tabel pengaturan ketika migration dibatalkan (rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('pengaturan');
    }
};