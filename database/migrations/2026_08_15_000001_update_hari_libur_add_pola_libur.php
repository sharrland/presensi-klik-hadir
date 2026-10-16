<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk memperbarui tabel hari_libur dengan pola libur (tanggal tertentu atau hari mingguan), memperluas jenis libur, dan memigrasikan data lama ke format baru.
return new class extends Migration
{
    // Menentukan pemetaan nomor hari ISO (1-7) ke nama hari yang digunakan untuk data libur mingguan.
    private const HARI_ISO = [
        1 => 'senin', 2 => 'selasa', 3 => 'rabu', 4 => 'kamis',
        5 => 'jumat', 6 => 'sabtu', 7 => 'minggu',
    ];

    // Menambahkan kolom pola libur, memperluas jenis libur, dan memigrasikan data hari libur lama ketika migrasi dijalankan.
    public function up(): void
    {
        // Mengambil data hari libur lama sebelum struktur tabel diubah.
        $dataLama = DB::table('hari_libur')
            ->select('id_libur', 'jenis_libur', 'tanggal_mulai', 'tanggal_selesai')
            ->get();

        // Menambahkan kolom pola_libur, hari_mingguan, dan sampai_tipe pada tabel hari_libur.
        Schema::table('hari_libur', function (Blueprint $table) {
            // Menyimpan pola libur (tanggal tertentu atau hari mingguan) dengan nilai bawaan tanggal tertentu.
            $table->enum('pola_libur', ['tanggal_tertentu', 'hari_mingguan'])
                ->default('tanggal_tertentu')
                ->after('id_karyawan');
            // Menyimpan daftar hari untuk libur mingguan dalam format JSON yang bersifat opsional.
            $table->json('hari_mingguan')->nullable()->after('tanggal_selesai');
            // Menyimpan tipe batas akhir libur mingguan (pilih tanggal atau tidak ditentukan) yang bersifat opsional.
            $table->enum('sampai_tipe', ['pilih_tanggal', 'tidak_ditentukan'])
                ->nullable()
                ->after('hari_mingguan');
        });

        // Mengubah kolom jenis_libur menjadi VARCHAR sementara agar nilai jenis baru dapat disimpan sebelum tipe ENUM disusun ulang.
        DB::statement("ALTER TABLE `hari_libur` MODIFY `jenis_libur` VARCHAR(30) NOT NULL DEFAULT 'Lainnya'");

        // Mengubah kolom tanggal_selesai menjadi boleh kosong karena libur mingguan dapat tidak memiliki batas akhir.
        DB::statement("ALTER TABLE `hari_libur` MODIFY `tanggal_selesai` DATE NULL");

        // Memigrasikan setiap data lama ke jenis libur, pola libur, hari mingguan, dan tipe batas akhir yang baru.
        foreach ($dataLama as $row) {
            // Menentukan jenis libur baru berdasarkan jenis libur lama.
            $jenisBaru = match ($row->jenis_libur) {
                'Libur Nasional' => 'Nasional',
                'Cuti Bersama' => 'Khusus',
                'Libur Mingguan' => 'Rutin',
                default => 'Lainnya',
            };

            // Menyusun data pembaruan yang dimulai dari jenis libur baru.
            $update = ['jenis_libur' => $jenisBaru];

            // Menangani data libur mingguan lama: hari mingguan ditentukan dari tanggal mulai dan tipe batas akhir ditentukan dari ketersediaan tanggal selesai.
            if ($row->jenis_libur === 'Libur Mingguan' && $row->tanggal_mulai) {
                $isoHari = (int) date('N', strtotime($row->tanggal_mulai));
                $update['pola_libur'] = 'hari_mingguan';
                $update['hari_mingguan'] = json_encode([self::HARI_ISO[$isoHari] ?? 'senin']);
                $update['sampai_tipe'] = $row->tanggal_selesai ? 'pilih_tanggal' : 'tidak_ditentukan';
            // Menangani data libur lainnya sebagai pola tanggal tertentu tanpa hari mingguan dan tipe batas akhir.
            } else {
                $update['pola_libur'] = 'tanggal_tertentu';
                $update['hari_mingguan'] = null;
                $update['sampai_tipe'] = null;
            }

            // Memperbarui data hari libur berdasarkan ID libur dengan nilai yang telah disusun.
            DB::table('hari_libur')->where('id_libur', $row->id_libur)->update($update);
        }

        // Mengubah kolom jenis_libur menjadi ENUM dengan daftar jenis libur yang baru.
        DB::statement("ALTER TABLE `hari_libur` MODIFY `jenis_libur` ENUM('Nasional','Operasional','Khusus','Rutin','Lainnya') NOT NULL DEFAULT 'Lainnya'");
    }

    // Mengembalikan struktur tabel hari_libur ke kondisi sebelumnya ketika migrasi dibatalkan.
    public function down(): void
    {
        // Mengubah kolom jenis_libur menjadi VARCHAR sementara agar nilai jenis lama dapat dipulihkan.
        DB::statement("ALTER TABLE `hari_libur` MODIFY `jenis_libur` VARCHAR(30) NOT NULL DEFAULT 'Lainnya'");

        // Memulihkan jenis libur lama dari jenis libur baru pada setiap data.
        DB::table('hari_libur')->orderBy('id_libur')->each(function ($row) {
            // Menentukan jenis libur lama berdasarkan jenis libur baru.
            $jenisLama = match ($row->jenis_libur) {
                'Nasional' => 'Libur Nasional',
                'Khusus' => 'Cuti Bersama',
                'Rutin' => 'Libur Mingguan',
                default => 'Lainnya',
            };
            DB::table('hari_libur')->where('id_libur', $row->id_libur)->update(['jenis_libur' => $jenisLama]);
        });

        // Mengembalikan kolom jenis_libur ke ENUM dengan daftar jenis libur lama.
        DB::statement("ALTER TABLE `hari_libur` MODIFY `jenis_libur` ENUM('Libur Nasional','Cuti Bersama','Libur Mingguan','Lainnya') NOT NULL DEFAULT 'Lainnya'");
        // Mengisi tanggal selesai yang kosong dengan tanggal mulai agar kolom dapat dikembalikan menjadi wajib diisi.
        DB::statement("UPDATE `hari_libur` SET `tanggal_selesai` = `tanggal_mulai` WHERE `tanggal_selesai` IS NULL");
        // Mengembalikan kolom tanggal_selesai menjadi wajib diisi.
        DB::statement("ALTER TABLE `hari_libur` MODIFY `tanggal_selesai` DATE NOT NULL");

        // Menghapus kolom pola_libur, hari_mingguan, dan sampai_tipe dari tabel hari_libur.
        Schema::table('hari_libur', function (Blueprint $table) {
            $table->dropColumn(['pola_libur', 'hari_mingguan', 'sampai_tipe']);
        });
    }
};