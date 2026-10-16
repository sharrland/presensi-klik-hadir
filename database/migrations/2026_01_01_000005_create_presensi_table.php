<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membuat dan menghapus tabel presensi yang menyimpan catatan presensi harian karyawan.
return new class extends Migration
{
    // Membuat tabel presensi ketika migrasi dijalankan.
    public function up(): void
    {
        // Menyimpan struktur tabel presensi ke dalam database.
        Schema::create('presensi', function (Blueprint $table) {
            // Menentukan id_presensi sebagai kunci utama tabel.
            $table->id('id_presensi');
            // Menghubungkan presensi dengan karyawan; presensi ikut terhapus apabila data karyawan dihapus.
            $table->foreignId('id_karyawan')->constrained('karyawan', 'id_karyawan')->cascadeOnDelete()->cascadeOnUpdate();
            // Menghubungkan presensi dengan shift yang berlaku pada tanggal tersebut sebagai salinan (snapshot); shift tidak dapat dihapus selama masih dipakai presensi.
            $table->foreignId('id_shift')->constrained('shift', 'id_shift')->restrictOnDelete()->cascadeOnUpdate()
                ->comment('Shift yang berlaku pada tanggal tsb (snapshot)');
            // Menyimpan tanggal acuan mulai shift, bukan tanggal pulang.
            $table->date('tanggal')->comment('Tanggal acuan mulai shift, bukan tanggal pulang');
            // Menyimpan waktu presensi masuk dan presensi pulang yang bersifat opsional.
            $table->dateTime('jam_masuk')->nullable();
            $table->dateTime('jam_pulang')->nullable();
            // Menyimpan jumlah menit keterlambatan dengan nilai bawaan 0.
            $table->unsignedInteger('menit_terlambat')->default(0);
            // Menentukan status presensi (Hadir, Terlambat, Izin, Sakit, atau Alpha).
            $table->enum('status', ['Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpha']);
            // Menyimpan keterangan presensi yang bersifat opsional.
            $table->text('keterangan')->nullable();
            // Menyimpan waktu pembuatan data presensi dengan nilai bawaan waktu saat ini.
            $table->timestamp('created_at')->nullable()->useCurrent();
            // Menyimpan waktu pembaruan data presensi yang otomatis berubah setiap data diperbarui.
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();

            // Memastikan setiap karyawan hanya memiliki satu data presensi per tanggal.
            $table->unique(['id_karyawan', 'tanggal'], 'uq_presensi_harian');
            // Menambahkan indeks pada kolom tanggal untuk mempercepat pencarian dan pengurutan presensi berdasarkan tanggal.
            $table->index('tanggal', 'idx_presensi_tanggal');
        });
    }

    // Menghapus tabel presensi ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus tabel presensi apabila tabel tersebut tersedia.
        Schema::dropIfExists('presensi');
    }
};