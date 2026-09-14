<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Merapikan penamaan kolom dan menyatukan kolom jam pada tabel izin, shift, hari_libur, dan user.
     */
    public function up(): void
    {
        // Memindahkan nilai jam_mulai_lembur/jam_selesai_lembur ke jam_mulai/jam_selesai
        // untuk baris berjenis Lembur, agar kolom jam lembur bisa disatukan dengan
        // kolom jam izin biasa.
        DB::statement("
            UPDATE izin
            SET jam_mulai = jam_mulai_lembur,
                jam_selesai = jam_selesai_lembur
            WHERE jenis = 'Lembur'
        ");
        // Menghapus kolom jam_mulai_lembur/jam_selesai_lembur karena datanya sudah
        // dipindahkan ke jam_mulai/jam_selesai di atas.
        DB::statement('ALTER TABLE izin DROP COLUMN jam_mulai_lembur');
        DB::statement('ALTER TABLE izin DROP COLUMN jam_selesai_lembur');
        // Memperbarui komentar kolom jam_mulai/jam_selesai agar mencakup makna
        // gandanya: durasi Jam untuk Izin/Sakit maupun override jam lembur.
        DB::statement("
            ALTER TABLE izin
            MODIFY jam_mulai TIME NULL COMMENT 'Jam mulai untuk Izin/Sakit durasi Jam, atau override jam mulai lembur untuk Lembur; NULL untuk durasi Hari / memakai aturan rentang lembur shift',
            MODIFY jam_selesai TIME NULL COMMENT 'Jam selesai untuk Izin/Sakit durasi Jam, atau override jam selesai lembur untuk Lembur; NULL untuk durasi Hari / memakai aturan rentang lembur shift. Boleh melewati tengah malam untuk Lembur.'
        ");

        // Mengganti nama kolom status_lembur menjadi gunakan_lembur agar konsisten
        // dengan penamaan kolom boolean gunakan_* lainnya.
        DB::statement("
            ALTER TABLE shift
            CHANGE COLUMN status_lembur gunakan_lembur TINYINT(1) NOT NULL DEFAULT 0
                COMMENT 'TRUE jika shift ini punya rentang jam lembur yang diperbolehkan'
        ");
        // Mengganti nama kolom batas_waktu_presensi menjadi gunakan_batas_waktu_presensi
        // dengan alasan konsistensi penamaan yang sama.
        DB::statement("
            ALTER TABLE shift
            CHANGE COLUMN batas_waktu_presensi gunakan_batas_waktu_presensi TINYINT(1) NOT NULL DEFAULT 1
                COMMENT 'TRUE jika shift ini memakai buffer awal, toleransi keterlambatan, dan shift lintas hari untuk validasi jam presensi'
        ");
        // Mengganti nama kolom hari_mingguan menjadi daftar_hari_mingguan agar
        // lebih jelas menyatakan isinya berupa daftar (array) hari.
        DB::statement("
            ALTER TABLE hari_libur
            CHANGE COLUMN hari_mingguan daftar_hari_mingguan JSON NULL
                COMMENT 'Daftar slug hari (senin..minggu) saat pola_libur = hari_mingguan'
        ");
        // Mengganti nama kolom sampai_tipe menjadi tipe_akhir_berulang agar lebih
        // menjelaskan fungsinya sebagai penentu cara batas akhir libur berulang.
        DB::statement("
            ALTER TABLE hari_libur
            CHANGE COLUMN sampai_tipe tipe_akhir_berulang ENUM('pilih_tanggal','tidak_ditentukan') NULL
                COMMENT 'Cara batas akhir hari libur berulang ditentukan, hanya dipakai jika pola_libur = hari_mingguan'
        ");

        // Memperbaiki panjang kolom email pada tabel user agar sesuai fungsinya
        // (mengikuti panjang standar kolom email, bukan dibatasi 100 karakter).
        DB::statement("
            ALTER TABLE user
            MODIFY email VARCHAR(255) NOT NULL
        ");
    }

    public function down(): void
    {
        // Mengembalikan panjang kolom email pada tabel user seperti semula.
        DB::statement("
            ALTER TABLE user
            MODIFY email VARCHAR(100) NOT NULL
        ");

        // Mengembalikan nama kolom tipe_akhir_berulang menjadi sampai_tipe.
        DB::statement("
            ALTER TABLE hari_libur
            CHANGE COLUMN tipe_akhir_berulang sampai_tipe ENUM('pilih_tanggal','tidak_ditentukan') NULL
        ");
        // Mengembalikan nama kolom daftar_hari_mingguan menjadi hari_mingguan.
        DB::statement("
            ALTER TABLE hari_libur
            CHANGE COLUMN daftar_hari_mingguan hari_mingguan JSON NULL
        ");
        // Mengembalikan nama kolom gunakan_batas_waktu_presensi menjadi batas_waktu_presensi.
        DB::statement("
            ALTER TABLE shift
            CHANGE COLUMN gunakan_batas_waktu_presensi batas_waktu_presensi TINYINT(1) NOT NULL DEFAULT 1
        ");
        // Mengembalikan nama kolom gunakan_lembur menjadi status_lembur.
        DB::statement("
            ALTER TABLE shift
            CHANGE COLUMN gunakan_lembur status_lembur TINYINT(1) NOT NULL DEFAULT 0
        ");

        // Menambahkan kembali kolom jam_mulai_lembur/jam_selesai_lembur pada tabel izin.
        DB::statement("
            ALTER TABLE izin
            ADD COLUMN jam_mulai_lembur TIME NULL AFTER tanggal_selesai,
            ADD COLUMN jam_selesai_lembur TIME NULL AFTER jam_mulai_lembur
        ");
        // Memindahkan kembali nilai jam_mulai/jam_selesai baris Lembur ke
        // jam_mulai_lembur/jam_selesai_lembur.
        DB::statement("
            UPDATE izin
            SET jam_mulai_lembur = jam_mulai,
                jam_selesai_lembur = jam_selesai
            WHERE jenis = 'Lembur'
        ");
        // Mengosongkan kembali jam_mulai/jam_selesai untuk baris Lembur karena
        // nilainya sudah dipindahkan ke jam_mulai_lembur/jam_selesai_lembur.
        DB::statement("UPDATE izin SET jam_mulai = NULL, jam_selesai = NULL WHERE jenis = 'Lembur'");
    }
};