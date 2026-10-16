<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\PresensiTestCase;

// Digunakan untuk menguji koreksi presensi oleh admin dan ketahanan aplikasi terhadap input tidak wajar, meliputi validasi koreksi, parameter array pada halaman daftar, rute API bawaan, header keamanan, dan pemuatan aset lokal.
class KoreksiDanInputTest extends PresensiTestCase
{
    // Menyimpan ID presensi awal yang dikoreksi pada pengujian.
    private int $idPresensi;

    // Menyiapkan kondisi awal pengujian dengan mengatur waktu sistem ke 4 Maret 2030 dan menyimpan satu data presensi Hadir pada 1 Maret 2030.
    protected function setUp(): void
    {
        parent::setUp();
        $this->pada('2030-03-04 09:00');
        $this->idPresensi = DB::table('presensi')->insertGetId([
            'id_karyawan' => $this->karyawan1, 'id_shift' => $this->shift, 'tanggal' => '2030-03-01', 'status' => 'Hadir',
            'jam_masuk' => '2030-03-01 08:00:00', 'jam_pulang' => '2030-03-01 16:00:00', 'menit_terlambat' => 0,
        ]);
    }

    // Mengirim koreksi presensi sebagai admin dengan data bawaan yang valid (Hadir pukul 08:00-16:00), dengan nilai yang dapat diubah sesuai kebutuhan pengujian.
    private function koreksi(array $ubah = [])
    {
        return $this->sebagaiAdmin()->put('/riwayat-presensi/' . $this->idPresensi, array_merge([
            'status' => 'Hadir', 'jam_masuk_tanggal' => '2030-03-01', 'jam_masuk_jam' => '08:00',
            'jam_pulang_tanggal' => '2030-03-01', 'jam_pulang_jam' => '16:00', 'menit_terlambat' => 0,
        ], $ubah));
    }

    // Memastikan koreksi yang valid tersimpan beserta keterangan, pencatat koreksi, dan waktu koreksi.
    public function test_koreksi_valid_mencatat_pengoreksi_dan_waktu(): void
    {
        $this->koreksi(['keterangan' => 'lupa presensi pulang'])->assertSessionHasNoErrors();
        $baris = DB::table('presensi')->where('id_presensi', $this->idPresensi)->first();
        $this->assertSame('lupa presensi pulang', $baris->keterangan);
        $this->assertSame($this->admin, (int) $baris->dikoreksi_oleh);
        $this->assertNotNull($baris->dikoreksi_pada);
    }

    // Memastikan keterangan lebih dari 1000 karakter dan menit terlambat yang terlalu besar ditolak dengan pesan validasi, bukan error server.
    public function test_koreksi_menolak_keterangan_dan_menit_terlalu_besar_tanpa_error_500(): void
    {
        $this->koreksi(['keterangan' => str_repeat('a', 1001)])->assertSessionHasErrors('keterangan');
        $this->koreksi(['status' => 'Terlambat', 'menit_terlambat' => 99999999999])->assertSessionHasErrors('menit_terlambat');
        $this->koreksi(['status' => 'Terlambat', 'menit_terlambat' => 1441])->assertSessionHasErrors('menit_terlambat');
    }

    // Memastikan koreksi ditolak ketika jam pulang lebih awal dari jam masuk atau tanggal berada di masa depan.
    public function test_koreksi_menolak_jam_pulang_sebelum_jam_masuk_dan_tanggal_masa_depan(): void
    {
        $this->koreksi(['jam_masuk_jam' => '17:00', 'jam_pulang_jam' => '09:00'])->assertSessionHasErrors('jam_pulang_jam');
        $this->koreksi(['jam_masuk_tanggal' => '2031-01-01', 'jam_pulang_tanggal' => '2031-01-01'])->assertSessionHasErrors('jam_masuk_tanggal');
    }

    // Memastikan karyawan tidak dapat mengoreksi presensi (status 403).
    public function test_karyawan_tidak_bisa_mengoreksi_presensi(): void
    {
        $this->sebagai($this->user1)->put('/riwayat-presensi/' . $this->idPresensi, ['status' => 'Alpha'])->assertForbidden();
    }

    // Memastikan parameter berbentuk array pada halaman daftar, pencarian, filter, dan laporan tidak menyebabkan error server.
    public function test_parameter_array_pada_halaman_daftar_tidak_menyebabkan_error(): void
    {
        // Mengakses halaman admin dengan parameter array dan memastikan status respons di bawah 500.
        foreach ([
            '/karyawan?q[]=x', '/jabatan?q[]=x', '/shift?q[]=x', '/hari-libur?q[]=x', '/izin?q[]=x', '/izin?status[]=x',
            '/riwayat-presensi?q[]=x', '/riwayat-presensi?status[]=x', '/riwayat-presensi?sort[]=x',
            '/laporan/rekap-presensi?q[]=x', '/laporan/rekap-presensi?bulan[]=1', '/laporan/rekap-presensi?tahun[]=1',
            '/laporan/rekap-presensi/' . $this->karyawan1 . '?bulan[]=1', '/dashboard?bulan[]=1',
        ] as $url) {
            $this->assertLessThan(500, $this->sebagaiAdmin()->get($url)->getStatusCode(), $url);
        }
        // Mengakses halaman karyawan dengan parameter array dan memastikan status respons di bawah 500.
        foreach (['/riwayat-presensi?q[]=x', '/izin?q[]=x'] as $url) {
            $this->assertLessThan(500, $this->sebagai($this->user1)->get($url)->getStatusCode(), $url);
        }
    }

    // Memastikan rute API bawaan tidak tersedia (404) walaupun menggunakan token otorisasi.
    public function test_rute_api_bawaan_tidak_ada(): void
    {
        $this->getJson('/api/user', ['Authorization' => 'Bearer 1|abcdefghijklmnopqrstuvwxyz'])->assertNotFound();
    }

    // Memastikan halaman yang memerlukan login memiliki header keamanan: tanpa cache, izin kamera terbatas, dan kebijakan CSP yang tidak mengizinkan CDN eksternal.
    public function test_header_keamanan_halaman_terautentikasi(): void
    {
        $resp = $this->sebagaiAdmin()->get('/dashboard');
        $resp->assertOk();
        $this->assertStringContainsString('no-store', $resp->headers->get('Cache-Control'));
        $this->assertStringContainsString('camera=(self)', $resp->headers->get('Permissions-Policy'));

        // Memastikan kebijakan CSP tidak mengizinkan domain CDN eksternal.
        $csp = $resp->headers->get('Content-Security-Policy');
        foreach (['cdn.tailwindcss.com', 'cdn.jsdelivr.net', 'unpkg.com'] as $cdn) {
            $this->assertStringNotContainsString($cdn, $csp);
        }
    }

    // Memastikan halaman dashboard dan pengaturan tidak memuat skrip dari CDN eksternal dan memakai berkas CSS lokal.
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