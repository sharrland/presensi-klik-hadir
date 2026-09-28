<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Menambahkan kolom penanda sumber foto presensi (kamera langsung vs dipilih dari galeri), agar admin
// dapat menyaring/mencurigai baris yang bukan hasil kamera live saat meninjau Riwayat Presensi - tidak
// mencegah penyalahgunaan secara teknis (karyawan tetap bisa memilih dari galeri bila memang perlu,
// mis. kamera HP rusak), tapi memberi visibilitas dan jejak audit ke admin.
// Lihat Temuan #8 (form-presensi.blade.php: tombol "Pilih dari Galeri" setara dengan "Buka Kamera")
// pada laporan audit keamanan Klik Hadir.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->enum('sumber_foto_masuk', ['kamera', 'galeri'])->nullable()->after('foto_masuk');
            $table->enum('sumber_foto_pulang', ['kamera', 'galeri'])->nullable()->after('foto_pulang');
        });
    }

    public function down(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn(['sumber_foto_masuk', 'sumber_foto_pulang']);
        });
    }
};