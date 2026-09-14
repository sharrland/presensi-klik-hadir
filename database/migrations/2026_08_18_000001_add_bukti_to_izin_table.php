<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan kolom bukti untuk lampiran foto/file pengajuan Izin/Sakit/Cuti,
 * disimpan sebagai path relatif pada disk 'public' (mis. izin/bukti/xxx.jpg),
 * sama seperti foto_masuk/foto_pulang pada tabel presensi. Nullable karena
 * bukti bersifat opsional saat karyawan mengajukan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            $table->string('bukti')->nullable()->after('alasan');
        });
    }

    public function down(): void
    {
        Schema::table('izin', function (Blueprint $table) {
            $table->dropColumn('bukti');
        });
    }
};