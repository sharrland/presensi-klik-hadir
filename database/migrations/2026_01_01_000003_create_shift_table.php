<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel shift yang menyimpan data master shift kerja beserta aturan jam presensinya.
return new class extends Migration
{
    // Membuat tabel shift ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel master shift ke dalam database.
        Schema::create('shift', function (Blueprint $table) {
            // Menentukan id_shift sebagai kunci utama tabel.
            $table->id('id_shift');
            // Menyimpan nama shift.
            $table->string('nama_shift', 50);
            // Menyimpan jam masuk dan jam pulang shift.
            $table->time('jam_masuk');
            $table->time('jam_pulang');
            // Menyimpan buffer awal, yaitu menit sebelum jam masuk ketika tombol presensi mulai tersedia.
            $table->unsignedInteger('buffer_awal')->default(120)
                ->comment('Menit sebelum jam_masuk, tombol presensi mulai muncul');
            // Menyimpan toleransi keterlambatan, yaitu menit setelah jam masuk yang masih berstatus Hadir.
            $table->unsignedInteger('toleransi')->default(15)
                ->comment('Menit setelah jam_masuk, batas status masih Hadir');
            // Menandai shift yang jam pulangnya masuk ke hari berikutnya (shift malam).
            $table->boolean('lintas_hari')->default(false)
                ->comment('TRUE jika jam_pulang masuk hari berikutnya (shift malam)');
            // Menentukan status shift (aktif atau nonaktif) dengan nilai bawaan aktif.
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            // Menyimpan waktu pembuatan data shift dengan nilai bawaan waktu saat ini.
            $table->timestamp('created_at')->nullable()->useCurrent();
        });
    }

    // Menghapus tabel shift ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel shift apabila tabel tersebut tersedia.
        Schema::dropIfExists('shift');
    }
};