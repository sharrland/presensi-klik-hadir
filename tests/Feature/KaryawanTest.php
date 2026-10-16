<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\PresensiTestCase;

// Digunakan untuk menguji pengelolaan data karyawan oleh admin, meliputi validasi akun, jabatan, shift, tanggal masuk, nomor HP, alamat, password, unggah foto wajah, serta penghapusan data.
class KaryawanTest extends PresensiTestCase
{
    // Menyediakan data karyawan bawaan yang valid untuk pengujian, dengan nilai yang dapat diubah sesuai kebutuhan kasus.
    private function data(array $ubah = []): array
    {
        return array_merge([
            'nama' => 'Tono', 'username' => 'tono', 'email' => 'tono@x.id', 'password' => 'password123',
            'id_jabatan' => $this->jabatan, 'id_shift' => $this->shift, 'tanggal_masuk' => '2026-01-05', 'status' => 'aktif',
        ], $ubah);
    }

    // Memastikan penambahan karyawan dengan data valid berhasil dan akun tersimpan dengan role karyawan.
    public function test_tambah_karyawan_valid(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data())->assertSessionHasNoErrors()->assertRedirect('/karyawan');
        $this->assertDatabaseHas('user', ['username' => 'tono', 'role' => 'karyawan']);
    }

    // Memastikan username wajib sesuai pola (tidak berformat email, tidak berspasi, tanpa karakter tidak diizinkan) dan tidak boleh sama dengan username yang sudah ada.
    public function test_username_wajib_sesuai_pola_dan_tidak_boleh_email_atau_berspasi(): void
    {
        foreach (['budi@x.id', 'to no', 'Tono!', 'to/no'] as $username) {
            $this->sebagaiAdmin()->post('/karyawan', $this->data(['username' => $username]))->assertSessionHasErrors('username');
        }
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['username' => 'budi']))->assertSessionHasErrors('username');
    }

    // Memastikan pola username tidak diterapkan ketika username lama tidak diubah saat proses ubah data.
    public function test_pola_username_tidak_diterapkan_bila_username_lama_tidak_diubah(): void
    {
        // Mengubah username karyawan pada database menjadi format lama yang berspasi untuk mensimulasikan data lama.
        DB::table('user')->where('id_user', $this->user1)->update(['username' => 'budi lama']);

        $this->sebagaiAdmin()->put('/karyawan/' . $this->karyawan1, $this->data([
            'nama' => 'Budi Baru', 'username' => 'budi lama', 'email' => 'budi@x.id',
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('user', ['id_user' => $this->user1, 'nama' => 'Budi Baru']);
    }

    // Memastikan jabatan dan shift berstatus nonaktif tidak dapat dipilih saat menambah karyawan.
    public function test_jabatan_dan_shift_nonaktif_tidak_bisa_dipilih(): void
    {
        // Menyimpan data jabatan dan shift nonaktif sebagai data pengujian.
        $jabatanMati = DB::table('jabatan')->insertGetId(['nama_jabatan' => 'Lama', 'status' => 'nonaktif']);
        $shiftMati = DB::table('shift')->insertGetId([
            'nama_shift' => 'Mati', 'jam_masuk' => '09:00', 'jam_pulang' => '17:00', 'buffer_awal' => 30, 'buffer_akhir' => 60, 'toleransi' => 10, 'status' => 'nonaktif',
        ]);

        $this->sebagaiAdmin()->post('/karyawan', $this->data(['id_jabatan' => $jabatanMati]))->assertSessionHasErrors('id_jabatan');
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['id_shift' => $shiftMati]))->assertSessionHasErrors('id_shift');
    }

    // Memastikan proses ubah data tetap boleh mempertahankan shift yang sedang dipakai karyawan walaupun shift tersebut kini nonaktif.
    public function test_edit_boleh_mempertahankan_shift_yang_kini_nonaktif(): void
    {
        DB::table('shift')->where('id_shift', $this->shift)->update(['status' => 'nonaktif']);

        $this->sebagaiAdmin()->put('/karyawan/' . $this->karyawan1, $this->data([
            'nama' => 'Budi', 'username' => 'budi', 'email' => 'budi@x.id',
        ]))->assertSessionHasNoErrors();
    }

    // Memastikan tanggal masuk dapat berupa tanggal lampau, hari ini, maupun tanggal mendatang.
    public function test_tanggal_masuk_boleh_masa_lalu_hari_ini_dan_masa_depan(): void
    {
        // Menyusun tiga kasus tanggal masuk: satu tahun lalu, hari ini, dan satu tahun mendatang.
        $kasus = [
            'lampau' => now()->subYear()->toDateString(),
            'harini' => now()->toDateString(),
            'depan' => now()->addYear()->toDateString(),
        ];

        // Menyimpan karyawan untuk setiap kasus tanggal dan memastikan akun tersimpan tanpa error validasi.
        foreach ($kasus as $nama => $tanggal) {
            $this->sebagaiAdmin()->post('/karyawan', $this->data(['username' => "uji.$nama", 'email' => "uji.$nama@x.id", 'tanggal_masuk' => $tanggal]))
                ->assertSessionHasNoErrors();
            $this->assertDatabaseHas('user', ['username' => "uji.$nama", 'role' => 'karyawan']);
        }
    }

    // Memastikan tanggal masuk yang bukan tanggal valid ditolak dengan pesan validasi.
    public function test_tanggal_masuk_wajib_berupa_tanggal_valid(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['tanggal_masuk' => 'bukan-tanggal']))
            ->assertSessionHasErrors('tanggal_masuk');
    }

    // Memastikan nomor HP dinormalisasi menjadi angka saja dan nomor dengan format tidak valid ditolak.
    public function test_no_hp_dinormalisasi_dan_divalidasi(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['no_hp' => '0812-3456 789']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('karyawan', ['no_hp' => '08123456789']);

        $this->sebagaiAdmin()->post('/karyawan', $this->data(['username' => 'x1', 'email' => 'x1@x.id', 'no_hp' => '12345']))->assertSessionHasErrors('no_hp');
    }

    // Memastikan alamat lebih dari 500 karakter ditolak dengan pesan validasi.
    public function test_alamat_maksimal_500_karakter(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['alamat' => str_repeat('a', 501)]))->assertSessionHasErrors('alamat');
    }

    // Memastikan password minimal 8 karakter saat membuat akun karyawan.
    public function test_password_minimal_8_karakter_saat_membuat_akun(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['password' => '1234567']))->assertSessionHasErrors('password');
    }

    // Memastikan foto bergambar yang valid tersimpan pada storage privat, sedangkan file non-gambar ditolak.
    public function test_upload_foto_valid_tersimpan_dan_file_non_gambar_ditolak(): void
    {
        // Menggunakan storage tiruan agar pengujian tidak menulis file ke storage sebenarnya.
        Storage::fake('presensi_private');

        // Mengunggah file PDF sebagai foto lalu memastikan ditolak dengan pesan validasi.
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['foto' => UploadedFile::fake()->create('a.pdf', 100, 'application/pdf')]))
            ->assertSessionHasErrors('foto');

        // Mengunggah foto gambar yang valid lalu memastikan proses berhasil.
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['foto' => UploadedFile::fake()->image('a.jpg', 300, 300)]))
            ->assertSessionHasNoErrors();
        // Memastikan path foto wajah tersimpan pada database dan file benar-benar ada di storage privat.
        $path = DB::table('karyawan')->orderByDesc('id_karyawan')->value('foto_wajah');
        $this->assertNotNull($path);
        $this->assertTrue(Storage::disk('presensi_private')->exists($path));
    }

    // Memastikan karyawan yang sudah memiliki riwayat presensi tidak dapat dihapus, sedangkan karyawan tanpa riwayat berhasil dihapus.
    public function test_hapus_karyawan_berriwayat_ditolak_dan_tanpa_riwayat_berhasil(): void
    {
        // Menyimpan data riwayat presensi untuk karyawan pertama lalu memastikan penghapusan ditolak.
        DB::table('presensi')->insert(['id_karyawan' => $this->karyawan1, 'id_shift' => $this->shift, 'tanggal' => '2026-10-01', 'status' => 'Hadir']);
        $this->sebagaiAdmin()->delete('/karyawan/' . $this->karyawan1);
        $this->assertDatabaseHas('karyawan', ['id_karyawan' => $this->karyawan1]);

        // Menghapus karyawan kedua yang tidak memiliki riwayat lalu memastikan datanya sudah tidak ada.
        $this->sebagaiAdmin()->delete('/karyawan/' . $this->karyawan2);
        $this->assertDatabaseMissing('karyawan', ['id_karyawan' => $this->karyawan2]);
    }
}