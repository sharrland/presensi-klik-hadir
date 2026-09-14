<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan dukungan "Pola Libur" pada tabel hari_libur:
 * - tanggal_tertentu : memakai tanggal_mulai & tanggal_selesai seperti sebelumnya.
 * - hari_mingguan    : memakai tanggal_mulai sebagai "Mulai Berlaku", checklist hari
 *                      (senin..minggu) pada kolom hari_mingguan, serta tanggal_selesai
 *                      sebagai "Sampai" (NULL jika sampai_tipe = tidak_ditentukan).
 *
 * jenis_libur juga diseragamkan menjadi: Nasional, Operasional, Khusus, Rutin, Lainnya.
 */
return new class extends Migration
{
    /** Menentukan pemetaan hari ISO (1=Senin..7=Minggu) ke slug yang dipakai form. */
    private const HARI_ISO = [
        1 => 'senin', 2 => 'selasa', 3 => 'rabu', 4 => 'kamis',
        5 => 'jumat', 6 => 'sabtu', 7 => 'minggu',
    ];

    public function up(): void
    {
        // Mengambil data lama dari hari_libur sebelum kolom jenis_libur diubah tipenya.
        $dataLama = DB::table('hari_libur')
            ->select('id_libur', 'jenis_libur', 'tanggal_mulai', 'tanggal_selesai')
            ->get();

        // Menambahkan kolom-kolom baru untuk pola libur.
        Schema::table('hari_libur', function (Blueprint $table) {
            $table->enum('pola_libur', ['tanggal_tertentu', 'hari_mingguan'])
                ->default('tanggal_tertentu')
                ->after('id_karyawan');
            $table->json('hari_mingguan')->nullable()->after('tanggal_selesai');
            $table->enum('sampai_tipe', ['pilih_tanggal', 'tidak_ditentukan'])
                ->nullable()
                ->after('hari_mingguan');
        });

        // Melonggarkan tipe jenis_libur sementara (varchar) agar data lama & baru
        // bisa ditulis bebas tanpa terbentur constraint enum lama/baru.
        DB::statement("ALTER TABLE `hari_libur` MODIFY `jenis_libur` VARCHAR(30) NOT NULL DEFAULT 'Lainnya'");

        // Mengubah tanggal_selesai menjadi nullable: dipakai untuk pola Hari Mingguan
        // ketika "Sampai" = Tidak Ditentukan.
        DB::statement("ALTER TABLE `hari_libur` MODIFY `tanggal_selesai` DATE NULL");

        // Memperbarui data lama agar sesuai dengan skema baru.
        foreach ($dataLama as $row) {
            $jenisBaru = match ($row->jenis_libur) {
                'Libur Nasional' => 'Nasional',
                'Cuti Bersama' => 'Khusus',
                'Libur Mingguan' => 'Rutin',
                default => 'Lainnya',
            };

            $update = ['jenis_libur' => $jenisBaru];

            if ($row->jenis_libur === 'Libur Mingguan' && $row->tanggal_mulai) {
                $isoHari = (int) date('N', strtotime($row->tanggal_mulai));
                $update['pola_libur'] = 'hari_mingguan';
                $update['hari_mingguan'] = json_encode([self::HARI_ISO[$isoHari] ?? 'senin']);
                $update['sampai_tipe'] = $row->tanggal_selesai ? 'pilih_tanggal' : 'tidak_ditentukan';
            } else {
                $update['pola_libur'] = 'tanggal_tertentu';
                $update['hari_mingguan'] = null;
                $update['sampai_tipe'] = null;
            }

            DB::table('hari_libur')->where('id_libur', $row->id_libur)->update($update);
        }

        // Mengunci ulang jenis_libur ke daftar nilai final.
        DB::statement("ALTER TABLE `hari_libur` MODIFY `jenis_libur` ENUM('Nasional','Operasional','Khusus','Rutin','Lainnya') NOT NULL DEFAULT 'Lainnya'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE `hari_libur` MODIFY `jenis_libur` VARCHAR(30) NOT NULL DEFAULT 'Lainnya'");

        // Mengembalikan data jenis_libur ke nilai lama sebelum kolom pola libur ditambahkan.
        DB::table('hari_libur')->orderBy('id_libur')->each(function ($row) {
            $jenisLama = match ($row->jenis_libur) {
                'Nasional' => 'Libur Nasional',
                'Khusus' => 'Cuti Bersama',
                'Rutin' => 'Libur Mingguan',
                default => 'Lainnya',
            };
            DB::table('hari_libur')->where('id_libur', $row->id_libur)->update(['jenis_libur' => $jenisLama]);
        });

        DB::statement("ALTER TABLE `hari_libur` MODIFY `jenis_libur` ENUM('Libur Nasional','Cuti Bersama','Libur Mingguan','Lainnya') NOT NULL DEFAULT 'Lainnya'");
        DB::statement("UPDATE `hari_libur` SET `tanggal_selesai` = `tanggal_mulai` WHERE `tanggal_selesai` IS NULL");
        DB::statement("ALTER TABLE `hari_libur` MODIFY `tanggal_selesai` DATE NOT NULL");

        Schema::table('hari_libur', function (Blueprint $table) {
            $table->dropColumn(['pola_libur', 'hari_mingguan', 'sampai_tipe']);
        });
    }
};