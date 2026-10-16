<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk memperbaiki indeks database (izin, hari_libur, dan karyawan) serta memperbarui keterangan kolom buffer dan toleransi pada tabel shift.
return new class extends Migration
{
    // Memeriksa apakah indeks dengan nama tertentu sudah ada pada tabel.
    private function punyaIndeks(string $tabel, string $nama): bool
    {
        return count(DB::select("SHOW INDEX FROM `{$tabel}` WHERE Key_name = ?", [$nama])) > 0;
    }

    // Menambahkan indeks dan memperbarui keterangan kolom skema ketika migrasi dijalankan.
    public function up(): void
    {
        // Menambahkan indeks gabungan karyawan, status, dan tanggal mulai pada tabel izin untuk mempercepat pencarian pengajuan, apabila belum ada.
        if (! $this->punyaIndeks('izin', 'idx_izin_karyawan_status_tanggal')) {
            Schema::table('izin', fn ($t) => $t->index(['id_karyawan', 'status', 'tanggal_mulai'], 'idx_izin_karyawan_status_tanggal'));
        }

        // Menambahkan indeks rentang tanggal pada tabel hari_libur untuk mempercepat pencarian hari libur, apabila belum ada.
        if (! $this->punyaIndeks('hari_libur', 'idx_hari_libur_tanggal')) {
            Schema::table('hari_libur', fn ($t) => $t->index(['tanggal_mulai', 'tanggal_selesai'], 'idx_hari_libur_tanggal'));
        }

        // Menambahkan batasan unik id_user pada tabel karyawan agar satu akun hanya terhubung ke satu karyawan, apabila belum ada.
        if (! $this->punyaIndeks('karyawan', 'uq_karyawan_id_user')) {
            // Menghitung akun yang terhubung ke lebih dari satu karyawan sebelum batasan unik ditambahkan.
            $duplikat = DB::table('karyawan')->select('id_user')->groupBy('id_user')->havingRaw('COUNT(*) > 1')->count();
            // Menambahkan batasan unik apabila tidak ditemukan data duplikat.
            if ($duplikat === 0) {
                Schema::table('karyawan', fn ($t) => $t->unique('id_user', 'uq_karyawan_id_user'));
            } else {
                // Menangani kondisi ketika terdapat data duplikat dengan melewati batasan unik dan mencatat peringatan pada log agar data dibereskan terlebih dahulu.
                Log::warning("Migrasi: UNIQUE karyawan.id_user dilewati karena ada {$duplikat} akun yang terhubung ke lebih dari satu karyawan. Bereskan data duplikat lalu jalankan ulang migrasi ini.");
            }
        }

        // Memperbarui keterangan kolom buffer_awal, buffer_akhir, dan toleransi pada tabel shift apabila ketiga kolom tersedia.
        if (Schema::hasColumns('shift', ['buffer_awal', 'buffer_akhir', 'toleransi'])) {
            DB::statement("ALTER TABLE shift
                MODIFY buffer_awal INT UNSIGNED NULL DEFAULT 120 COMMENT 'Menit sebelum jam_masuk, tombol presensi masuk mulai muncul',
                MODIFY buffer_akhir INT UNSIGNED NULL DEFAULT 60 COMMENT 'Menit sebelum jam_pulang, tombol presensi pulang mulai muncul',
                MODIFY toleransi INT UNSIGNED NULL DEFAULT 15 COMMENT 'Menit setelah jam_masuk, batas status masih Hadir (0/kosong = keterlambatan tidak dicek)'");
        }
    }

    // Menghapus indeks yang ditambahkan ketika migrasi dibatalkan.
    public function down(): void
    {
        // Menghapus indeks izin setelah memastikan indeks untuk relasi id_karyawan tetap tersedia.
        if ($this->punyaIndeks('izin', 'idx_izin_karyawan_status_tanggal')) {
            if (! $this->punyaIndeks('izin', 'izin_id_karyawan_foreign')) {
                Schema::table('izin', fn ($t) => $t->index('id_karyawan', 'izin_id_karyawan_foreign'));
            }
            Schema::table('izin', fn ($t) => $t->dropIndex('idx_izin_karyawan_status_tanggal'));
        }
        // Menghapus indeks rentang tanggal pada tabel hari_libur apabila tersedia.
        if ($this->punyaIndeks('hari_libur', 'idx_hari_libur_tanggal')) {
            Schema::table('hari_libur', fn ($t) => $t->dropIndex('idx_hari_libur_tanggal'));
        }
        // Menghapus batasan unik id_user pada tabel karyawan setelah memastikan indeks untuk relasi id_user tetap tersedia.
        if ($this->punyaIndeks('karyawan', 'uq_karyawan_id_user')) {
            if (! $this->punyaIndeks('karyawan', 'karyawan_id_user_foreign')) {
                Schema::table('karyawan', fn ($t) => $t->index('id_user', 'karyawan_id_user_foreign'));
            }
            Schema::table('karyawan', fn ($t) => $t->dropUnique('uq_karyawan_id_user'));
        }
    }
};