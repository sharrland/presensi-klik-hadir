<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\PresensiTestCase;

class KoreksiDanInputTest extends PresensiTestCase
{
    private int $idPresensi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pada('2030-03-04 09:00');
        $this->idPresensi = DB::table('presensi')->insertGetId([
            'id_karyawan' => $this->karyawan1, 'id_shift' => $this->shift, 'tanggal' => '2030-03-01', 'status' => 'Hadir',
            'jam_masuk' => '2030-03-01 08:00:00', 'jam_pulang' => '2030-03-01 16:00:00', 'menit_terlambat' => 0,
        ]);
    }

    private function koreksi(array $ubah = [])
    {
        return $this->sebagaiAdmin()->put('/riwayat-presensi/' . $this->idPresensi, array_merge([
            'status' => 'Hadir', 'jam_masuk_tanggal' => '2030-03-01', 'jam_masuk_jam' => '08:00',
            'jam_pulang_tanggal' => '2030-03-01', 'jam_pulang_jam' => '16:00', 'menit_terlambat' => 0,
        ], $ubah));
    }

    public function test_koreksi_valid_mencatat_pengoreksi_dan_waktu(): void
    {
        $this->koreksi(['keterangan' => 'lupa presensi pulang'])->assertSessionHasNoErrors();
        $baris = DB::table('presensi')->where('id_presensi', $this->idPresensi)->first();
        $this->assertSame('lupa presensi pulang', $baris->keterangan);
        $this->assertSame($this->admin, (int) $baris->dikoreksi_oleh);
        $this->assertNotNull($baris->dikoreksi_pada);
    }

    public function test_koreksi_menolak_keterangan_dan_menit_terlalu_besar_tanpa_error_500(): void
    {
        $this->koreksi(['keterangan' => str_repeat('a', 1001)])->assertSessionHasErrors('keterangan');
        $this->koreksi(['status' => 'Terlambat', 'menit_terlambat' => 99999999999])->assertSessionHasErrors('menit_terlambat');
        $this->koreksi(['status' => 'Terlambat', 'menit_terlambat' => 1441])->assertSessionHasErrors('menit_terlambat');
    }

    public function test_koreksi_menolak_jam_pulang_sebelum_jam_masuk_dan_tanggal_masa_depan(): void
    {
        $this->koreksi(['jam_masuk_jam' => '17:00', 'jam_pulang_jam' => '09:00'])->assertSessionHasErrors('jam_pulang_jam');
        $this->koreksi(['jam_masuk_tanggal' => '2031-01-01', 'jam_pulang_tanggal' => '2031-01-01'])->assertSessionHasErrors('jam_masuk_tanggal');
    }

    public function test_karyawan_tidak_bisa_mengoreksi_presensi(): void
    {
        $this->sebagai($this->user1)->put('/riwayat-presensi/' . $this->idPresensi, ['status' => 'Alpha'])->assertForbidden();
    }

    // MSL-21: parameter query berbentuk array tidak boleh membuat halaman error 500.
    public function test_parameter_array_pada_halaman_daftar_tidak_menyebabkan_error(): void
    {
        foreach ([
            '/karyawan?q[]=x', '/jabatan?q[]=x', '/shift?q[]=x', '/hari-libur?q[]=x', '/izin?q[]=x', '/izin?status[]=x',
            '/riwayat-presensi?q[]=x', '/riwayat-presensi?status[]=x', '/riwayat-presensi?sort[]=x',
            '/laporan/rekap-presensi?q[]=x', '/laporan/rekap-presensi?bulan[]=1', '/laporan/rekap-presensi?tahun[]=1',
            '/laporan/rekap-presensi/' . $this->karyawan1 . '?bulan[]=1', '/dashboard?bulan[]=1',
        ] as $url) {
            $this->assertLessThan(500, $this->sebagaiAdmin()->get($url)->getStatusCode(), $url);
        }
        foreach (['/riwayat-presensi?q[]=x', '/izin?q[]=x'] as $url) {
            $this->assertLessThan(500, $this->sebagai($this->user1)->get($url)->getStatusCode(), $url);
        }
    }

    // MSL-22: rute /api/user bawaan sudah dihapus (sebelumnya error 500 bila dipanggil dengan bearer token).
    public function test_rute_api_bawaan_tidak_ada(): void
    {
        $this->getJson('/api/user', ['Authorization' => 'Bearer 1|abcdefghijklmnopqrstuvwxyz'])->assertNotFound();
    }

    // MSL-19/27: header keamanan.
    public function test_header_keamanan_halaman_terautentikasi(): void
    {
        $resp = $this->sebagaiAdmin()->get('/dashboard');
        $resp->assertOk();
        $this->assertStringContainsString('no-store', $resp->headers->get('Cache-Control'));
        $this->assertStringContainsString('camera=(self)', $resp->headers->get('Permissions-Policy'));

        $csp = $resp->headers->get('Content-Security-Policy');
        foreach (['cdn.tailwindcss.com', 'cdn.jsdelivr.net', 'unpkg.com'] as $cdn) {
            $this->assertStringNotContainsString($cdn, $csp);
        }
    }

    public function test_halaman_tidak_lagi_memuat_script_dari_cdn(): void
    {
        foreach (['/dashboard', '/setting'] as $url) {
            $html = $this->sebagaiAdmin()->get($url)->getContent();
            $this->assertStringNotContainsString('cdn.tailwindcss.com', $html, $url);
            $this->assertStringNotContainsString('unpkg.com', $html, $url);
            $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/chart.js', $html, $url);
            $this->assertStringContainsString('assets/css/tailwind.css', $html, $url);
        }
    }
}