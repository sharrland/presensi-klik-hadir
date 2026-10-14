<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\PresensiTestCase;

class MasterDataTest extends PresensiTestCase
{
    private function shift(array $ubah = []): array
    {
        return array_merge([
            'nama_shift' => 'Siang', 'status' => 'aktif', 'jam_masuk' => '12:00', 'jam_pulang' => '20:00',
            'buffer_awal' => 30, 'buffer_akhir' => 60, 'toleransi' => 10,
        ], $ubah);
    }

    public function test_nama_shift_harus_unik_tetapi_boleh_sama_dengan_dirinya_saat_edit(): void
    {
        $this->sebagaiAdmin()->post('/shift', $this->shift(['nama_shift' => 'Pagi']))->assertSessionHasErrors('nama_shift');
        $this->sebagaiAdmin()->post('/shift', $this->shift())->assertSessionHasNoErrors();

        $this->sebagaiAdmin()->put('/shift/' . $this->shift, $this->shift(['nama_shift' => 'Pagi', 'jam_masuk' => '08:00', 'jam_pulang' => '16:00']))
            ->assertSessionHasNoErrors();
    }

    public function test_jam_pulang_harus_setelah_jam_masuk(): void
    {
        $this->sebagaiAdmin()->post('/shift', $this->shift(['jam_masuk' => '16:00', 'jam_pulang' => '08:00']))->assertSessionHasErrors('jam_pulang');
    }

    // MSL-10: buffer awal tidak boleh membuat jendela presensi dimulai sebelum 00:00 (tidak berfungsi melewati tengah malam).
    public function test_buffer_awal_tidak_boleh_melewati_tengah_malam(): void
    {
        $this->sebagaiAdmin()->post('/shift', $this->shift(['jam_masuk' => '00:30', 'jam_pulang' => '06:00', 'buffer_awal' => 120]))
            ->assertSessionHasErrors('buffer_awal');
        $this->sebagaiAdmin()->post('/shift', $this->shift(['jam_masuk' => '00:30', 'jam_pulang' => '06:00', 'buffer_awal' => 30]))
            ->assertSessionHasNoErrors();
    }

    public function test_buffer_akhir_dan_toleransi_tidak_boleh_melebihi_durasi_shift(): void
    {
        $this->sebagaiAdmin()->post('/shift', $this->shift(['jam_masuk' => '08:00', 'jam_pulang' => '09:00', 'buffer_akhir' => 90, 'toleransi' => 60]))
            ->assertSessionHasErrors('buffer_akhir');
        $this->sebagaiAdmin()->post('/shift', $this->shift(['jam_masuk' => '08:00', 'jam_pulang' => '08:30', 'buffer_akhir' => 10, 'toleransi' => 45]))
            ->assertSessionHasErrors('toleransi');
    }

    public function test_shift_yang_dipakai_karyawan_aktif_tidak_bisa_dinonaktifkan(): void
    {
        $this->sebagaiAdmin()->put('/shift/' . $this->shift, $this->shift(['nama_shift' => 'Pagi', 'jam_masuk' => '08:00', 'jam_pulang' => '16:00', 'status' => 'nonaktif']))
            ->assertSessionHasErrors('status');
        $this->assertSame('aktif', DB::table('shift')->where('id_shift', $this->shift)->value('status'));
    }

    public function test_shift_tanpa_karyawan_aktif_bisa_dinonaktifkan(): void
    {
        $this->sebagaiAdmin()->post('/shift', $this->shift());
        $id = DB::table('shift')->where('nama_shift', 'Siang')->value('id_shift');

        $this->sebagaiAdmin()->put('/shift/' . $id, $this->shift(['status' => 'nonaktif']))->assertSessionHasNoErrors();
        $this->assertSame('nonaktif', DB::table('shift')->where('id_shift', $id)->value('status'));
    }

    public function test_jabatan_yang_dipakai_karyawan_aktif_tidak_bisa_dinonaktifkan(): void
    {
        $this->sebagaiAdmin()->put('/jabatan/' . $this->jabatan, ['nama_jabatan' => 'Kasir', 'status' => 'nonaktif'])->assertSessionHasErrors('status');
        $this->assertSame('aktif', DB::table('jabatan')->where('id_jabatan', $this->jabatan)->value('status'));
    }

    public function test_nama_jabatan_harus_unik(): void
    {
        $this->sebagaiAdmin()->post('/jabatan', ['nama_jabatan' => 'Kasir', 'status' => 'aktif'])->assertSessionHasErrors('nama_jabatan');
    }
}