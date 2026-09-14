<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan jenis 'Lembur' beserta kolom-kolom terkait pada tabel izin.
     */
    public function up(): void
    {
        // Menambahkan nilai enum jenis dengan raw SQL karena doctrine/dbal tidak
        // terpasang sehingga Blueprint::change() tidak bisa dipakai. 'Lembur' berarti
        // admin mengajukan lembur ke karyawan (kebalikan dari Izin/Sakit/Cuti yang
        // diajukan karyawan ke admin).
        DB::statement("ALTER TABLE izin MODIFY jenis ENUM('Izin', 'Sakit', 'Cuti', 'Lembur') NOT NULL");

        Schema::table('izin', function (Blueprint $table) {
            $table->foreignId('id_shift')->nullable()->after('id_karyawan')
                ->constrained('shift', 'id_shift')->nullOnDelete()
                ->comment('Shift acuan untuk pengajuan Lembur; NULL untuk Izin/Sakit/Cuti');
            $table->time('jam_mulai_lembur')->nullable()->after('tanggal_selesai')
                ->comment('Override jam mulai lembur untuk pengajuan ini; NULL berarti pakai aturan rentang lembur shift');
            $table->time('jam_selesai_lembur')->nullable()->after('jam_mulai_lembur')
                ->comment('Override jam selesai lembur untuk pengajuan ini; NULL berarti pakai aturan rentang lembur shift. Boleh melewati tengah malam.');
        });
    }

    public function down(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_shift');
            $table->dropColumn(['jam_mulai_lembur', 'jam_selesai_lembur']);
        });

        DB::statement("ALTER TABLE izin MODIFY jenis ENUM('Izin', 'Sakit', 'Cuti') NOT NULL");
    }
};