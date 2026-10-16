<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Digunakan untuk merapikan atribut database: menyatukan kolom jam lembur ke jam_mulai dan jam_selesai, mengubah nama kolom agar lebih jelas, dan memperlebar kolom email.
return new class extends Migration
{
    // Menjalankan perbaikan atribut pada tabel izin, shift, hari_libur, dan user ketika migrasi dijalankan.
    public function up(): void
    {
        // Memindahkan nilai jam lembur dari kolom khusus lembur ke kolom jam_mulai dan jam_selesai untuk pengajuan Lembur.
        DB::statement("
            UPDATE izin
            SET jam_mulai = jam_mulai_lembur,
                jam_selesai = jam_selesai_lembur
            WHERE jenis = 'Lembur'
        ");
        // Menghapus kolom jam_mulai_lembur dan jam_selesai_lembur yang sudah digantikan oleh kolom jam_mulai dan jam_selesai.
        DB::statement('ALTER TABLE izin DROP COLUMN jam_mulai_lembur');
        DB::statement('ALTER TABLE izin DROP COLUMN jam_selesai_lembur');
        // Memperbarui keterangan kolom jam_mulai dan jam_selesai agar mencakup izin per jam dan lembur.
        DB::statement("
            ALTER TABLE izin
            MODIFY jam_mulai TIME NULL COMMENT 'Jam mulai untuk Izin/Sakit durasi Jam, atau override jam mulai lembur untuk Lembur; NULL untuk durasi Hari / memakai aturan rentang lembur shift',
            MODIFY jam_selesai TIME NULL COMMENT 'Jam selesai untuk Izin/Sakit durasi Jam, atau override jam selesai lembur untuk Lembur; NULL untuk durasi Hari / memakai aturan rentang lembur shift. Boleh melewati tengah malam untuk Lembur.'
        ");

        // Mengubah nama kolom status_lembur menjadi gunakan_lembur pada tabel shift.
        DB::statement("
            ALTER TABLE shift
            CHANGE COLUMN status_lembur gunakan_lembur TINYINT(1) NOT NULL DEFAULT 0
                COMMENT 'TRUE jika shift ini punya rentang jam lembur yang diperbolehkan'
        ");
        // Mengubah nama kolom batas_waktu_presensi menjadi gunakan_batas_waktu_presensi pada tabel shift.
        DB::statement("
            ALTER TABLE shift
            CHANGE COLUMN batas_waktu_presensi gunakan_batas_waktu_presensi TINYINT(1) NOT NULL DEFAULT 1
                COMMENT 'TRUE jika shift ini memakai buffer awal, toleransi keterlambatan, dan shift lintas hari untuk validasi jam presensi'
        ");
        // Mengubah nama kolom hari_mingguan menjadi daftar_hari_mingguan pada tabel hari_libur.
        DB::statement("
            ALTER TABLE hari_libur
            CHANGE COLUMN hari_mingguan daftar_hari_mingguan JSON NULL
                COMMENT 'Daftar slug hari (senin..minggu) saat pola_libur = hari_mingguan'
        ");
        // Mengubah nama kolom sampai_tipe menjadi tipe_akhir_berulang pada tabel hari_libur.
        DB::statement("
            ALTER TABLE hari_libur
            CHANGE COLUMN sampai_tipe tipe_akhir_berulang ENUM('pilih_tanggal','tidak_ditentukan') NULL
                COMMENT 'Cara batas akhir hari libur berulang ditentukan, hanya dipakai jika pola_libur = hari_mingguan'
        ");

        // Memperlebar kolom email pada tabel user menjadi 255 karakter.
        DB::statement("
            ALTER TABLE user
            MODIFY email VARCHAR(255) NOT NULL
        ");
    }

    // Mengembalikan atribut database ke kondisi sebelumnya ketika migrasi dibatalkan.
    public function down(): void
    {
        // Mengembalikan kolom email pada tabel user menjadi 100 karakter.
        DB::statement("
            ALTER TABLE user
            MODIFY email VARCHAR(100) NOT NULL
        ");

        // Mengembalikan nama kolom tipe_akhir_berulang menjadi sampai_tipe pada tabel hari_libur.
        DB::statement("
            ALTER TABLE hari_libur
            CHANGE COLUMN tipe_akhir_berulang sampai_tipe ENUM('pilih_tanggal','tidak_ditentukan') NULL
        ");
        // Mengembalikan nama kolom daftar_hari_mingguan menjadi hari_mingguan pada tabel hari_libur.
        DB::statement("
            ALTER TABLE hari_libur
            CHANGE COLUMN daftar_hari_mingguan hari_mingguan JSON NULL
        ");
        // Mengembalikan nama kolom gunakan_batas_waktu_presensi menjadi batas_waktu_presensi pada tabel shift.
        DB::statement("
            ALTER TABLE shift
            CHANGE COLUMN gunakan_batas_waktu_presensi batas_waktu_presensi TINYINT(1) NOT NULL DEFAULT 1
        ");
        // Mengembalikan nama kolom gunakan_lembur menjadi status_lembur pada tabel shift.
        DB::statement("
            ALTER TABLE shift
            CHANGE COLUMN gunakan_lembur status_lembur TINYINT(1) NOT NULL DEFAULT 0
        ");

        // Menambahkan kembali kolom jam_mulai_lembur dan jam_selesai_lembur pada tabel izin.
        DB::statement("
            ALTER TABLE izin
            ADD COLUMN jam_mulai_lembur TIME NULL AFTER tanggal_selesai,
            ADD COLUMN jam_selesai_lembur TIME NULL AFTER jam_mulai_lembur
        ");
        // Memindahkan kembali nilai jam lembur ke kolom khusus lembur untuk pengajuan Lembur.
        DB::statement("
            UPDATE izin
            SET jam_mulai_lembur = jam_mulai,
                jam_selesai_lembur = jam_selesai
            WHERE jenis = 'Lembur'
        ");
        // Mengosongkan jam_mulai dan jam_selesai pada pengajuan Lembur karena nilainya sudah dipindahkan.
        DB::statement("UPDATE izin SET jam_mulai = NULL, jam_selesai = NULL WHERE jenis = 'Lembur'");
    }
};