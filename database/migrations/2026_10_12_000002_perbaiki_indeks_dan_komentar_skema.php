<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan skema berdasarkan hasil analisis:
 * 1. Indeks untuk query yang sering dipakai: izin (id_karyawan, status, tanggal_mulai) dan hari_libur (tanggal_mulai, tanggal_selesai).
 * 2. UNIQUE pada karyawan.id_user agar satu akun tidak bisa terhubung ke lebih dari satu baris karyawan. Hanya ditambahkan bila
 *    data saat ini tidak memiliki duplikat (bila ada, dicatat ke log dan dilewati agar migrasi tidak gagal).
 * 3. Komentar kolom shift (buffer_awal, buffer_akhir, toleransi) yang masih menyebut toggle batas_waktu_presensi yang sudah dihapus.
 *
 * Aman dijalankan ulang. Foreign key CASCADE sengaja tidak diubah (aplikasi sudah memblokir penghapusan karyawan ber-riwayat).
 */
return new class extends Migration
{
    private function punyaIndeks(string $tabel, string $nama): bool
    {
        return count(DB::select("SHOW INDEX FROM `{$tabel}` WHERE Key_name = ?", [$nama])) > 0;
    }

    public function up(): void
    {
        if (! $this->punyaIndeks('izin', 'idx_izin_karyawan_status_tanggal')) {
            Schema::table('izin', fn ($t) => $t->index(['id_karyawan', 'status', 'tanggal_mulai'], 'idx_izin_karyawan_status_tanggal'));
        }

        if (! $this->punyaIndeks('hari_libur', 'idx_hari_libur_tanggal')) {
            Schema::table('hari_libur', fn ($t) => $t->index(['tanggal_mulai', 'tanggal_selesai'], 'idx_hari_libur_tanggal'));
        }

        if (! $this->punyaIndeks('karyawan', 'uq_karyawan_id_user')) {
            $duplikat = DB::table('karyawan')->select('id_user')->groupBy('id_user')->havingRaw('COUNT(*) > 1')->count();
            if ($duplikat === 0) {
                Schema::table('karyawan', fn ($t) => $t->unique('id_user', 'uq_karyawan_id_user'));
            } else {
                Log::warning("Migrasi: UNIQUE karyawan.id_user dilewati karena ada {$duplikat} akun yang terhubung ke lebih dari satu karyawan. Bereskan data duplikat lalu jalankan ulang migrasi ini.");
            }
        }

        if (Schema::hasColumns('shift', ['buffer_awal', 'buffer_akhir', 'toleransi'])) {
            DB::statement("ALTER TABLE shift
                MODIFY buffer_awal INT UNSIGNED NULL DEFAULT 120 COMMENT 'Menit sebelum jam_masuk, tombol presensi masuk mulai muncul',
                MODIFY buffer_akhir INT UNSIGNED NULL DEFAULT 60 COMMENT 'Menit sebelum jam_pulang, tombol presensi pulang mulai muncul',
                MODIFY toleransi INT UNSIGNED NULL DEFAULT 15 COMMENT 'Menit setelah jam_masuk, batas status masih Hadir (0/kosong = keterlambatan tidak dicek)'");
        }
    }

    public function down(): void
    {
        // Foreign key membutuhkan indeks pada kolomnya; sebelum indeks gabungan/unik dibuang, pastikan indeks biasa pengganti ada.
        if ($this->punyaIndeks('izin', 'idx_izin_karyawan_status_tanggal')) {
            if (! $this->punyaIndeks('izin', 'izin_id_karyawan_foreign')) {
                Schema::table('izin', fn ($t) => $t->index('id_karyawan', 'izin_id_karyawan_foreign'));
            }
            Schema::table('izin', fn ($t) => $t->dropIndex('idx_izin_karyawan_status_tanggal'));
        }
        if ($this->punyaIndeks('hari_libur', 'idx_hari_libur_tanggal')) {
            Schema::table('hari_libur', fn ($t) => $t->dropIndex('idx_hari_libur_tanggal'));
        }
        if ($this->punyaIndeks('karyawan', 'uq_karyawan_id_user')) {
            if (! $this->punyaIndeks('karyawan', 'karyawan_id_user_foreign')) {
                Schema::table('karyawan', fn ($t) => $t->index('id_user', 'karyawan_id_user_foreign'));
            }
            Schema::table('karyawan', fn ($t) => $t->dropUnique('uq_karyawan_id_user'));
        }
    }
};