<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Digunakan untuk membersihkan atribut dan tabel yang tidak terpakai, yaitu kolom izin_galeri_alasan serta tabel bawaan Laravel (personal_access_tokens, failed_jobs, dan password_reset_tokens).
return new class extends Migration
{
    // Menghapus kolom dan tabel yang tidak terpakai ketika migrasi dijalankan.
    public function up(): void
    {
        // Memperbarui struktur tabel karyawan dengan menghapus kolom.
        Schema::table('karyawan', function (Blueprint $table) {
            // Menghapus kolom izin_galeri_alasan.
            $table->dropColumn('izin_galeri_alasan');
        });

        // Menghapus tabel personal_access_tokens, failed_jobs, dan password_reset_tokens apabila tersedia.
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('password_reset_tokens');
    }

    // Mengembalikan kolom dan tabel yang dihapus ketika migrasi dibatalkan.
    public function down(): void
    {
        // Memperbarui struktur tabel karyawan dengan menambahkan kembali kolom.
        Schema::table('karyawan', function (Blueprint $table) {
            // Menambahkan kembali kolom izin_galeri_alasan yang bersifat opsional, setelah kolom izin_galeri_berlaku_sampai.
            $table->string('izin_galeri_alasan', 255)->nullable()->after('izin_galeri_berlaku_sampai');
        });

        // Membuat kembali tabel password_reset_tokens.
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        // Membuat kembali tabel failed_jobs.
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        // Membuat kembali tabel personal_access_tokens.
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }
};