<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Menambahkan kolom "sidik jari visual" (perceptual hash) untuk foto presensi masuk/pulang, beserta
// penanda apakah foto tersebut terdeteksi mirip dengan foto sebelumnya milik karyawan yang sama - lihat
// App\Support\ImageHash dan diskusi "deteksi foto berulang lewat pHash" pada laporan audit keamanan
// Klik Hadir. Hash HANYA dihitung untuk foto yang berasal dari galeri (lihat PresensiController), karena
// foto dari kamera live tidak perlu dicek kemiripan - lihat kolom sumber_foto_masuk/pulang yang sudah
// ada dari migration sebelumnya.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            // Disimpan sebagai string biner 64 karakter ('0'/'1'), lihat ImageHash::hitung(). NULL berarti
            // belum dihitung (mis. foto dari kamera, atau file tidak bisa dibaca GD sebagai gambar).
            $table->string('phash_foto_masuk', 64)->nullable()->after('sumber_foto_masuk');
            $table->string('phash_foto_pulang', 64)->nullable()->after('sumber_foto_pulang');

            // Ditandai TRUE jika, saat foto ini diunggah, ditemukan foto SEBELUMNYA milik karyawan yang
            // sama dengan jarak Hamming <= ImageHash::AMBANG_MIRIP. Ini murni PENANDA untuk ditinjau
            // admin - TIDAK pernah dipakai untuk otomatis menolak presensi (lihat catatan potensi false
            // positive pada ImageHash dan laporan pengujian).
            $table->boolean('foto_masuk_mirip_sebelumnya')->default(false)->after('phash_foto_masuk');
            $table->boolean('foto_pulang_mirip_sebelumnya')->default(false)->after('phash_foto_pulang');
        });
    }

    public function down(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn([
                'phash_foto_masuk',
                'foto_masuk_mirip_sebelumnya',
                'phash_foto_pulang',
                'foto_pulang_mirip_sebelumnya',
            ]);
        });
    }
};