<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\PresensiTestCase;

class PresensiTest extends PresensiTestCase
{
    private const HARI = '2030-03-04'; // Senin

    private function masuk(int $idUser, array $data = [])
    {
        return $this->sebagai($idUser)->postJson('/presensi/masuk', $data);
    }

    private function pulang(int $idUser, array $data = [])
    {
        return $this->sebagai($idUser)->postJson('/presensi/pulang', $data);
    }

    private function baris(int $idKaryawan)
    {
        return DB::table('presensi')->where('id_karyawan', $idKaryawan)->where('tanggal', self::HARI)->first();
    }

    public function test_masuk_sebelum_jendela_buffer_ditolak(): void
    {
        $this->pada(self::HARI . ' 07:00');
        $this->masuk($this->user1)->assertStatus(422);
        $this->assertNull($this->baris($this->karyawan1));
    }

    public function test_masuk_dalam_jendela_berstatus_hadir_dan_tidak_bisa_dua_kali(): void
    {
        $this->pada(self::HARI . ' 07:45');
        $this->masuk($this->user1)->assertOk();
        $this->assertSame('Hadir', $this->baris($this->karyawan1)->status);

        $this->masuk($this->user1)->assertStatus(422);
    }

    public function test_masuk_melewati_toleransi_berstatus_terlambat_minimal_1_menit(): void
    {
        $this->pada(self::HARI . ' 08:10:30');
        $this->masuk($this->user2)->assertOk();
        $baris = $this->baris($this->karyawan2);
        $this->assertSame('Terlambat', $baris->status);
        $this->assertSame(1, (int) $baris->menit_terlambat);
    }

    // Perilaku yang disengaja (lihat komentar PresensiService::presensiMasuk): toleransi 0/kosong = keterlambatan tidak dicek.
    public function test_toleransi_nol_berarti_keterlambatan_tidak_dicek(): void
    {
        $shift = DB::table('shift')->insertGetId([
            'nama_shift' => 'Tanpa Batas', 'jam_masuk' => '08:00', 'jam_pulang' => '16:00', 'buffer_awal' => 30, 'buffer_akhir' => 60, 'toleransi' => 0, 'status' => 'aktif',
        ]);
        $user = $this->buatUser('eka');
        $karyawan = $this->buatKaryawan($user, $shift);

        $this->pada(self::HARI . ' 11:30');
        $this->masuk($user)->assertOk();
        $this->assertSame('Hadir', $this->baris($karyawan)->status);
    }

    public function test_pulang_sebelum_dan_sesudah_jendela_buffer_pulang(): void
    {
        $this->pada(self::HARI . ' 07:50');
        $this->masuk($this->user1)->assertOk();

        $this->pada(self::HARI . ' 14:30');
        $this->pulang($this->user1)->assertStatus(422);

        $this->pada(self::HARI . ' 15:00');
        $this->pulang($this->user1)->assertOk();
        $this->assertNotNull($this->baris($this->karyawan1)->jam_pulang);

        $this->pulang($this->user1)->assertStatus(422);
    }

    public function test_masuk_setelah_shift_berakhir_ditolak(): void
    {
        $this->pada(self::HARI . ' 16:00:30');
        $this->masuk($this->user1)->assertStatus(422);
    }

    public function test_presensi_ditolak_pada_hari_libur(): void
    {
        DB::table('hari_libur')->insert([
            'tanggal_mulai' => self::HARI, 'tanggal_selesai' => self::HARI, 'jenis_libur' => 'Nasional', 'pola_libur' => 'tanggal_tertentu',
        ]);
        $this->pada(self::HARI . ' 07:50');
        $this->masuk($this->user1)->assertStatus(422);
    }

    // MSL-01: karyawan berbeda dari satu IP tidak saling memblokir pada jam masuk.
    public function test_dua_belas_karyawan_berbeda_bisa_presensi_dari_satu_ip(): void
    {
        $this->pada(self::HARI . ' 07:55');
        $semua = [$this->user1, $this->user2];
        for ($i = 1; $i <= 10; $i++) {
            $user = $this->buatUser("emp{$i}");
            $this->buatKaryawan($user);
            $semua[] = $user;
        }

        foreach ($semua as $user) {
            $this->masuk($user)->assertOk();
        }
    }

    public function test_permintaan_beruntun_satu_akun_dibatasi_per_akun(): void
    {
        $this->pada(self::HARI . ' 07:55');
        $this->masuk($this->user1)->assertOk();
        for ($i = 2; $i <= 10; $i++) {
            $this->masuk($this->user1)->assertStatus(422);
        }
        $this->masuk($this->user1)->assertStatus(429);

        // Akun lain tetap dilayani.
        $this->masuk($this->user2)->assertOk();
    }

    public function test_admin_tidak_bisa_presensi(): void
    {
        $this->pada(self::HARI . ' 07:55');
        $this->sebagaiAdmin()->postJson('/presensi/masuk')->assertForbidden();
    }

    // MSL-05: tabel pengaturan kosong tidak boleh membuat halaman Presensi error 500.
    public function test_halaman_presensi_tetap_tampil_saat_tabel_pengaturan_kosong(): void
    {
        DB::table('pengaturan')->delete();
        $this->pada(self::HARI . ' 08:00');
        $this->sebagai($this->user1)->get('/presensi')->assertOk();
        $this->assertSame(1, DB::table('pengaturan')->count());
    }

    public function test_presensi_dengan_foto_tersimpan_dan_penolakan_tidak_meninggalkan_file_yatim(): void
    {
        Storage::fake('presensi_private');
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);
        $this->pada(self::HARI . ' 07:55');

        $foto = fn () => UploadedFile::fake()->image('a.jpg', 200, 200);

        $this->masuk($this->user1, ['foto' => $foto(), 'sumber_foto' => 'kamera'])->assertOk();
        $this->assertCount(1, Storage::disk('presensi_private')->allFiles('presensi'));

        // Presensi kedua ditolak: tidak boleh ada file foto baru yang tertinggal.
        $this->masuk($this->user1, ['foto' => $foto(), 'sumber_foto' => 'kamera'])->assertStatus(422);
        $this->assertCount(1, Storage::disk('presensi_private')->allFiles('presensi'));
    }

    // Regresi: waktu sistem nyata memiliki mikrodetik, sedangkan kolom jam disimpan per detik. Presensi yang sah tidak boleh
    // dianggap "kalah balapan" (foto terhapus + balasan error padahal data sudah tersimpan), yang membuat foto di riwayat rusak.
    public function test_presensi_masuk_dengan_mikrodetik_tetap_berhasil_dan_foto_tidak_terhapus(): void
    {
        Storage::fake('presensi_private');
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);
        $this->pada(self::HARI . ' 07:55:00.600');

        $this->masuk($this->user1, ['foto' => UploadedFile::fake()->image('a.jpg', 200, 200), 'sumber_foto' => 'kamera'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $baris = $this->baris($this->karyawan1);
        $this->assertNotNull($baris->foto_masuk);
        $this->assertTrue(Storage::disk('presensi_private')->exists($baris->foto_masuk));
    }

    public function test_presensi_pulang_dengan_mikrodetik_tetap_berhasil_dan_foto_tidak_terhapus(): void
    {
        Storage::fake('presensi_private');
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);

        $this->pada(self::HARI . ' 07:50:00.400');
        $this->masuk($this->user1, ['foto' => UploadedFile::fake()->image('m.jpg', 200, 200), 'sumber_foto' => 'kamera'])->assertOk();

        $this->pada(self::HARI . ' 16:05:00.700');
        $this->pulang($this->user1, ['foto' => UploadedFile::fake()->image('p.jpg', 200, 200), 'sumber_foto' => 'kamera'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $baris = $this->baris($this->karyawan1);
        $this->assertNotNull($baris->foto_pulang);
        $this->assertTrue(Storage::disk('presensi_private')->exists($baris->foto_pulang));
        $this->assertCount(2, Storage::disk('presensi_private')->allFiles('presensi'));
    }

    // Presensi kedua dijawab dengan kode 'sudah_tercatat' agar presensi.js memuat ulang halaman dan menampilkan status yang benar.
    public function test_presensi_ganda_dijawab_dengan_kode_sudah_tercatat(): void
    {
        $this->pada(self::HARI . ' 07:45');
        $this->masuk($this->user1)->assertOk();

        $this->masuk($this->user1)
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'kode' => 'sudah_tercatat']);
    }

    // Foto yang path-nya masih tercatat tetapi file-nya sudah hilang ditampilkan sebagai gambar pengganti, bukan error/ikon rusak.
    public function test_foto_yang_file_nya_hilang_menampilkan_gambar_pengganti(): void
    {
        Storage::fake('presensi_private');
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);
        $this->pada(self::HARI . ' 07:55');
        $this->masuk($this->user1, ['foto' => UploadedFile::fake()->image('a.jpg', 200, 200), 'sumber_foto' => 'kamera'])->assertOk();

        $baris = $this->baris($this->karyawan1);
        Storage::disk('presensi_private')->delete($baris->foto_masuk);

        $respons = $this->sebagaiAdmin()->get("/riwayat-presensi/{$baris->id_presensi}/foto/masuk");
        $respons->assertOk();
        $this->assertStringContainsString('image/svg+xml', (string) $respons->headers->get('Content-Type'));
    }

    public function test_foto_wajib_dan_hanya_gambar_saat_selfie_aktif(): void
    {
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);
        $this->pada(self::HARI . ' 07:55');

        $this->masuk($this->user1)->assertStatus(422);
        $this->masuk($this->user2, ['foto' => UploadedFile::fake()->create('a.pdf', 50, 'application/pdf')])->assertStatus(422);
    }

    public function test_radius_lokasi_menolak_presensi_di_luar_radius_dan_akurasi_rendah(): void
    {
        Storage::fake('presensi_private');
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1, 'gunakan_radius_lokasi' => 1, 'latitude' => -6.2, 'longitude' => 106.8]);
        $this->pada(self::HARI . ' 07:55');

        $dasar = fn (array $ubah = []) => array_merge([
            'foto' => UploadedFile::fake()->image('a.jpg', 200, 200), 'sumber_foto' => 'kamera',
            'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 10,
        ], $ubah);

        $this->masuk($this->user1, $dasar(['accuracy' => 200]))->assertStatus(422);
        $this->masuk($this->user1, $dasar(['latitude' => -6.3, 'longitude' => 106.9]))->assertStatus(422);
        $this->masuk($this->user1, $dasar(['latitude' => 91]))->assertStatus(422);
        $this->masuk($this->user1, $dasar())->assertOk();
        $this->assertEquals(-6.2, (float) $this->baris($this->karyawan1)->latitude_masuk);
    }

    // MSL-29/07: status baris Alpha tidak boleh memicu query lembur per baris (N+1).
    public function test_status_baris_alpha_tidak_memicu_query_lembur_per_baris(): void
    {
        $this->pada(self::HARI . ' 09:00');
        $baris = [];
        for ($d = 1; $d <= 28; $d++) {
            $tanggal = sprintf('2030-02-%02d', $d);
            if (date('N', strtotime($tanggal)) >= 6) {
                continue;
            }
            foreach ([$this->karyawan1, $this->karyawan2] as $idKaryawan) {
                $baris[] = ['id_karyawan' => $idKaryawan, 'id_shift' => $this->shift, 'tanggal' => $tanggal, 'status' => 'Alpha', 'menit_terlambat' => 0];
            }
        }
        DB::table('presensi')->insert($baris);

        DB::enableQueryLog();
        $this->sebagaiAdmin()->get('/riwayat-presensi?status=Alpha&q=a')->assertOk();
        $queryLembur = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from `izin`') && in_array('Lembur', $q['bindings'], true))->count();

        // Satu query per karyawan (2), bukan satu per baris (40).
        $this->assertLessThanOrEqual(4, $queryLembur);
    }
}