<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Menambahkan kolom izin akses "Pilih dari Galeri" per-karyawan (mis. untuk karyawan yang kamera HP-nya
// sedang rusak), dengan tanggal kedaluwarsa otomatis agar izin sementara tidak diam-diam jadi permanen
// karena admin lupa mencabutnya secara manual. Lihat diskusi "penandaan sumber foto + izin galeri
// bertingkat" pada laporan audit keamanan Klik Hadir.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('karyawan', function (Blueprint $table) {
            // Menandakan apakah izin galeri sedang "dinyalakan" oleh admin - dicek BERSAMA dengan
            // izin_galeri_berlaku_sampai (lihat Karyawan::bolehGaleri()), bukan berdiri sendiri, supaya
            // izin yang sudah lewat tanggal berlakunya otomatis dianggap tidak aktif tanpa perlu ada
            // proses terjadwal (cron) yang mematikannya kembali.
            $table->boolean('izin_galeri_aktif')->default(false)->after('tanggal_masuk');

            // Tanggal terakhir izin ini masih berlaku (inklusif). NULL berarti tidak ada batas eksplisit
            // yang diset - sebaiknya form admin selalu mewajibkan tanggal ini diisi saat mengaktifkan izin
            // (lihat KaryawanController::izinGaleri()), NULL hanya sebagai jaring pengaman skema data lama.
            $table->date('izin_galeri_berlaku_sampai')->nullable()->after('izin_galeri_aktif');

            // Alasan pemberian izin (mis. "Kamera HP rusak, menunggu servis") - dicatat untuk keperluan
            // audit/jejak, ditampilkan di halaman Edit Karyawan agar admin lain juga tahu konteksnya.
            $table->string('izin_galeri_alasan', 255)->nullable()->after('izin_galeri_berlaku_sampai');

            // Mencatat id_user admin yang memberikan izin, dan kapan - TANPA foreign key constraint
            // formal ke tabel user (konsisten dengan pola id_user di tabel lain pada project ini),
            // murni untuk jejak audit "siapa yang memberi izin ini".
            $table->unsignedBigInteger('izin_galeri_diberikan_oleh')->nullable()->after('izin_galeri_alasan');
            $table->timestamp('izin_galeri_diberikan_pada')->nullable()->after('izin_galeri_diberikan_oleh');
        });
    }

    public function down(): void
    {
        Schema::table('karyawan', function (Blueprint $table) {
            $table->dropColumn([
                'izin_galeri_aktif',
                'izin_galeri_berlaku_sampai',
                'izin_galeri_alasan',
                'izin_galeri_diberikan_oleh',
                'izin_galeri_diberikan_pada',
            ]);
        });
    }
};