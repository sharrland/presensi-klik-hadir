<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus fitur shift lintas hari: kolom lintas_hari pada tabel shift tidak
 * dipakai lagi. Jam pulang shift kini selalu wajib lebih besar dari jam masuk
 * (validasi di ShiftController), sehingga jendela shift selalu berada dalam
 * satu hari kalender yang sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift', function (Blueprint $table) {
            $table->dropColumn('lintas_hari');
        });
    }

    public function down(): void
    {
        Schema::table('shift', function (Blueprint $table) {
            $table->boolean('lintas_hari')->default(false)->after('toleransi');
        });
    }
};