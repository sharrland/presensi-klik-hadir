<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\PresensiTestCase;

class KaryawanTest extends PresensiTestCase
{
    private function data(array $ubah = []): array
    {
        return array_merge([
            'nama' => 'Tono', 'username' => 'tono', 'email' => 'tono@x.id', 'password' => 'password123',
            'id_jabatan' => $this->jabatan, 'id_shift' => $this->shift, 'tanggal_masuk' => '2026-01-05', 'status' => 'aktif',
        ], $ubah);
    }

    public function test_tambah_karyawan_valid(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data())->assertSessionHasNoErrors()->assertRedirect('/karyawan');
        $this->assertDatabaseHas('user', ['username' => 'tono', 'role' => 'karyawan']);
    }

    public function test_username_wajib_sesuai_pola_dan_tidak_boleh_email_atau_berspasi(): void
    {
        foreach (['budi@x.id', 'to no', 'Tono!', 'to/no'] as $username) {
            $this->sebagaiAdmin()->post('/karyawan', $this->data(['username' => $username]))->assertSessionHasErrors('username');
        }
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['username' => 'budi']))->assertSessionHasErrors('username');
    }

    public function test_pola_username_tidak_diterapkan_bila_username_lama_tidak_diubah(): void
    {
        // Akun lama dengan username berspasi tetap bisa disimpan selama username-nya tidak diubah.
        DB::table('user')->where('id_user', $this->user1)->update(['username' => 'budi lama']);

        $this->sebagaiAdmin()->put('/karyawan/' . $this->karyawan1, $this->data([
            'nama' => 'Budi Baru', 'username' => 'budi lama', 'email' => 'budi@x.id',
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('user', ['id_user' => $this->user1, 'nama' => 'Budi Baru']);
    }

    public function test_jabatan_dan_shift_nonaktif_tidak_bisa_dipilih(): void
    {
        $jabatanMati = DB::table('jabatan')->insertGetId(['nama_jabatan' => 'Lama', 'status' => 'nonaktif']);
        $shiftMati = DB::table('shift')->insertGetId([
            'nama_shift' => 'Mati', 'jam_masuk' => '09:00', 'jam_pulang' => '17:00', 'buffer_awal' => 30, 'buffer_akhir' => 60, 'toleransi' => 10, 'status' => 'nonaktif',
        ]);

        $this->sebagaiAdmin()->post('/karyawan', $this->data(['id_jabatan' => $jabatanMati]))->assertSessionHasErrors('id_jabatan');
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['id_shift' => $shiftMati]))->assertSessionHasErrors('id_shift');
    }

    public function test_edit_boleh_mempertahankan_shift_yang_kini_nonaktif(): void
    {
        DB::table('shift')->where('id_shift', $this->shift)->update(['status' => 'nonaktif']);

        $this->sebagaiAdmin()->put('/karyawan/' . $this->karyawan1, $this->data([
            'nama' => 'Budi', 'username' => 'budi', 'email' => 'budi@x.id',
        ]))->assertSessionHasNoErrors();
    }

    public function test_tanggal_masuk_boleh_masa_lalu_hari_ini_dan_masa_depan(): void
    {
        $kasus = [
            'lampau' => now()->subYear()->toDateString(),
            'harini' => now()->toDateString(),
            'depan' => now()->addYear()->toDateString(),
        ];

        foreach ($kasus as $nama => $tanggal) {
            $this->sebagaiAdmin()->post('/karyawan', $this->data(['username' => "uji.$nama", 'email' => "uji.$nama@x.id", 'tanggal_masuk' => $tanggal]))
                ->assertSessionHasNoErrors();
            $this->assertDatabaseHas('user', ['username' => "uji.$nama", 'role' => 'karyawan']);
        }
    }

    public function test_tanggal_masuk_wajib_berupa_tanggal_valid(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['tanggal_masuk' => 'bukan-tanggal']))
            ->assertSessionHasErrors('tanggal_masuk');
    }

    public function test_no_hp_dinormalisasi_dan_divalidasi(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['no_hp' => '0812-3456 789']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('karyawan', ['no_hp' => '08123456789']);

        $this->sebagaiAdmin()->post('/karyawan', $this->data(['username' => 'x1', 'email' => 'x1@x.id', 'no_hp' => '12345']))->assertSessionHasErrors('no_hp');
    }

    public function test_alamat_maksimal_500_karakter(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['alamat' => str_repeat('a', 501)]))->assertSessionHasErrors('alamat');
    }

    public function test_password_minimal_8_karakter_saat_membuat_akun(): void
    {
        $this->sebagaiAdmin()->post('/karyawan', $this->data(['password' => '1234567']))->assertSessionHasErrors('password');
    }

    public function test_upload_foto_valid_tersimpan_dan_file_non_gambar_ditolak(): void
    {
        Storage::fake('presensi_private');

        $this->sebagaiAdmin()->post('/karyawan', $this->data(['foto' => UploadedFile::fake()->create('a.pdf', 100, 'application/pdf')]))
            ->assertSessionHasErrors('foto');

        $this->sebagaiAdmin()->post('/karyawan', $this->data(['foto' => UploadedFile::fake()->image('a.jpg', 300, 300)]))
            ->assertSessionHasNoErrors();
        $path = DB::table('karyawan')->orderByDesc('id_karyawan')->value('foto_wajah');
        $this->assertNotNull($path);
        $this->assertTrue(Storage::disk('presensi_private')->exists($path));
    }

    public function test_hapus_karyawan_berriwayat_ditolak_dan_tanpa_riwayat_berhasil(): void
    {
        DB::table('presensi')->insert(['id_karyawan' => $this->karyawan1, 'id_shift' => $this->shift, 'tanggal' => '2026-10-01', 'status' => 'Hadir']);
        $this->sebagaiAdmin()->delete('/karyawan/' . $this->karyawan1);
        $this->assertDatabaseHas('karyawan', ['id_karyawan' => $this->karyawan1]);

        $this->sebagaiAdmin()->delete('/karyawan/' . $this->karyawan2);
        $this->assertDatabaseMissing('karyawan', ['id_karyawan' => $this->karyawan2]);
    }
}