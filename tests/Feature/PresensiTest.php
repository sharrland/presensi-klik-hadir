<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\PresensiTestCase;

// Digunakan untuk menguji alur presensi karyawan, meliputi jendela waktu masuk dan pulang, status hadir dan terlambat, hari libur, pembatasan permintaan, foto selfie, validasi radius lokasi, serta tampilan foto dan riwayat presensi.
class PresensiTest extends PresensiTestCase
{
    // Menentukan tanggal acuan pengujian (4 Maret 2030) yang digunakan pada seluruh skenario.
    private const HARI = '2030-03-04';

    // Mengirim permintaan presensi masuk sebagai user tertentu dalam format JSON.
    private function masuk(int $idUser, array $data = [])
    {
        return $this->sebagai($idUser)->postJson('/presensi/masuk', $data);
    }

    // Mengirim permintaan presensi pulang sebagai user tertentu dalam format JSON.
    private function pulang(int $idUser, array $data = [])
    {
        return $this->sebagai($idUser)->postJson('/presensi/pulang', $data);
    }

    // Mengambil data presensi karyawan pada tanggal acuan dari tabel presensi.
    private function baris(int $idKaryawan)
    {
        return DB::table('presensi')->where('id_karyawan', $idKaryawan)->where('tanggal', self::HARI)->first();
    }

    // Memastikan presensi masuk sebelum jendela buffer awal shift ditolak dan tidak ada data yang tersimpan.
    public function test_masuk_sebelum_jendela_buffer_ditolak(): void
    {
        $this->pada(self::HARI . ' 07:00');
        $this->masuk($this->user1)->assertStatus(422);
        $this->assertNull($this->baris($this->karyawan1));
    }

    // Memastikan presensi masuk dalam jendela buffer berstatus Hadir dan presensi masuk kedua pada hari yang sama ditolak.
    public function test_masuk_dalam_jendela_berstatus_hadir_dan_tidak_bisa_dua_kali(): void
    {
        $this->pada(self::HARI . ' 07:45');
        $this->masuk($this->user1)->assertOk();
        $this->assertSame('Hadir', $this->baris($this->karyawan1)->status);

        $this->masuk($this->user1)->assertStatus(422);
    }

    // Memastikan presensi masuk setelah melewati toleransi berstatus Terlambat dengan menit terlambat minimal 1.
    public function test_masuk_melewati_toleransi_berstatus_terlambat_minimal_1_menit(): void
    {
        $this->pada(self::HARI . ' 08:10:30');
        $this->masuk($this->user2)->assertOk();
        $baris = $this->baris($this->karyawan2);
        $this->assertSame('Terlambat', $baris->status);
        $this->assertSame(1, (int) $baris->menit_terlambat);
    }

    // Memastikan toleransi bernilai 0 berarti keterlambatan tidak dicek sehingga presensi tetap berstatus Hadir.
    public function test_toleransi_nol_berarti_keterlambatan_tidak_dicek(): void
    {
        // Menyimpan shift dengan toleransi 0 beserta karyawan yang menggunakannya sebagai data pengujian.
        $shift = DB::table('shift')->insertGetId([
            'nama_shift' => 'Tanpa Batas', 'jam_masuk' => '08:00', 'jam_pulang' => '16:00', 'buffer_awal' => 30, 'buffer_akhir' => 60, 'toleransi' => 0, 'status' => 'aktif',
        ]);
        $user = $this->buatUser('eka');
        $karyawan = $this->buatKaryawan($user, $shift);

        // Melakukan presensi masuk pada pukul 11:30 lalu memastikan statusnya tetap Hadir.
        $this->pada(self::HARI . ' 11:30');
        $this->masuk($user)->assertOk();
        $this->assertSame('Hadir', $this->baris($karyawan)->status);
    }

    // Memastikan presensi pulang ditolak sebelum jendela buffer pulang dibuka, diterima sesudahnya, dan tidak dapat dilakukan dua kali.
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

    // Memastikan presensi masuk setelah shift berakhir ditolak.
    public function test_masuk_setelah_shift_berakhir_ditolak(): void
    {
        $this->pada(self::HARI . ' 16:00:30');
        $this->masuk($this->user1)->assertStatus(422);
    }

    // Memastikan presensi ditolak pada tanggal yang ditetapkan sebagai hari libur.
    public function test_presensi_ditolak_pada_hari_libur(): void
    {
        // Menyimpan hari libur nasional pada tanggal acuan sebagai data pengujian.
        DB::table('hari_libur')->insert([
            'tanggal_mulai' => self::HARI, 'tanggal_selesai' => self::HARI, 'jenis_libur' => 'Nasional', 'pola_libur' => 'tanggal_tertentu',
        ]);
        $this->pada(self::HARI . ' 07:50');
        $this->masuk($this->user1)->assertStatus(422);
    }

    // Memastikan 12 karyawan berbeda dapat melakukan presensi dari satu alamat IP yang sama tanpa terblokir.
    public function test_dua_belas_karyawan_berbeda_bisa_presensi_dari_satu_ip(): void
    {
        $this->pada(self::HARI . ' 07:55');
        $semua = [$this->user1, $this->user2];
        // Menyimpan 10 karyawan tambahan sebagai data pengujian.
        for ($i = 1; $i <= 10; $i++) {
            $user = $this->buatUser("emp{$i}");
            $this->buatKaryawan($user);
            $semua[] = $user;
        }

        // Melakukan presensi masuk untuk seluruh karyawan dan memastikan semuanya berhasil.
        foreach ($semua as $user) {
            $this->masuk($user)->assertOk();
        }
    }

    // Memastikan permintaan beruntun pada satu akun dibatasi (status 429) tanpa memengaruhi akun lain.
    public function test_permintaan_beruntun_satu_akun_dibatasi_per_akun(): void
    {
        $this->pada(self::HARI . ' 07:55');
        $this->masuk($this->user1)->assertOk();
        // Mengirim presensi masuk berulang kali pada akun yang sama hingga melebihi batas permintaan.
        for ($i = 2; $i <= 10; $i++) {
            $this->masuk($this->user1)->assertStatus(422);
        }
        $this->masuk($this->user1)->assertStatus(429);

        // Memastikan akun karyawan lain tetap dapat presensi masuk.
        $this->masuk($this->user2)->assertOk();
    }

    // Memastikan admin tidak dapat melakukan presensi (status 403).
    public function test_admin_tidak_bisa_presensi(): void
    {
        $this->pada(self::HARI . ' 07:55');
        $this->sebagaiAdmin()->postJson('/presensi/masuk')->assertForbidden();
    }

    // Memastikan halaman presensi tetap tampil dan pengaturan bawaan dibuat ulang ketika tabel pengaturan kosong.
    public function test_halaman_presensi_tetap_tampil_saat_tabel_pengaturan_kosong(): void
    {
        DB::table('pengaturan')->delete();
        $this->pada(self::HARI . ' 08:00');
        $this->sebagai($this->user1)->get('/presensi')->assertOk();
        $this->assertSame(1, DB::table('pengaturan')->count());
    }

    // Memastikan presensi dengan foto tersimpan di storage privat dan penolakan presensi tidak meninggalkan file foto yang tidak terpakai.
    public function test_presensi_dengan_foto_tersimpan_dan_penolakan_tidak_meninggalkan_file_yatim(): void
    {
        // Menggunakan storage tiruan dan mengaktifkan kewajiban foto selfie pada pengaturan.
        Storage::fake('presensi_private');
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);
        $this->pada(self::HARI . ' 07:55');

        $foto = fn () => UploadedFile::fake()->image('a.jpg', 200, 200);

        // Memastikan presensi pertama berhasil dan satu file foto tersimpan.
        $this->masuk($this->user1, ['foto' => $foto(), 'sumber_foto' => 'kamera'])->assertOk();
        $this->assertCount(1, Storage::disk('presensi_private')->allFiles('presensi'));

        // Memastikan presensi kedua ditolak dan foto yang baru diunggah dihapus sehingga jumlah file tetap satu.
        $this->masuk($this->user1, ['foto' => $foto(), 'sumber_foto' => 'kamera'])->assertStatus(422);
        $this->assertCount(1, Storage::disk('presensi_private')->allFiles('presensi'));
    }

    // Memastikan presensi masuk pada waktu yang memiliki mikrodetik tetap berhasil dan foto tidak terhapus.
    public function test_presensi_masuk_dengan_mikrodetik_tetap_berhasil_dan_foto_tidak_terhapus(): void
    {
        Storage::fake('presensi_private');
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);
        $this->pada(self::HARI . ' 07:55:00.600');

        $this->masuk($this->user1, ['foto' => UploadedFile::fake()->image('a.jpg', 200, 200), 'sumber_foto' => 'kamera'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        // Memastikan path foto masuk tersimpan pada database dan file benar-benar ada di storage.
        $baris = $this->baris($this->karyawan1);
        $this->assertNotNull($baris->foto_masuk);
        $this->assertTrue(Storage::disk('presensi_private')->exists($baris->foto_masuk));
    }

    // Memastikan presensi pulang pada waktu yang memiliki mikrodetik tetap berhasil dan kedua foto (masuk dan pulang) tidak terhapus.
    public function test_presensi_pulang_dengan_mikrodetik_tetap_berhasil_dan_foto_tidak_terhapus(): void
    {
        Storage::fake('presensi_private');
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);

        // Melakukan presensi masuk dengan foto sebagai kondisi awal.
        $this->pada(self::HARI . ' 07:50:00.400');
        $this->masuk($this->user1, ['foto' => UploadedFile::fake()->image('m.jpg', 200, 200), 'sumber_foto' => 'kamera'])->assertOk();

        // Melakukan presensi pulang dengan foto dan memastikan responsnya berhasil.
        $this->pada(self::HARI . ' 16:05:00.700');
        $this->pulang($this->user1, ['foto' => UploadedFile::fake()->image('p.jpg', 200, 200), 'sumber_foto' => 'kamera'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        // Memastikan path foto pulang tersimpan, file ada di storage, dan total file foto berjumlah dua.
        $baris = $this->baris($this->karyawan1);
        $this->assertNotNull($baris->foto_pulang);
        $this->assertTrue(Storage::disk('presensi_private')->exists($baris->foto_pulang));
        $this->assertCount(2, Storage::disk('presensi_private')->allFiles('presensi'));
    }

    // Memastikan presensi ganda dijawab dengan status 422 dan kode sudah tercatat.
    public function test_presensi_ganda_dijawab_dengan_kode_sudah_tercatat(): void
    {
        $this->pada(self::HARI . ' 07:45');
        $this->masuk($this->user1)->assertOk();

        $this->masuk($this->user1)
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'kode' => 'sudah_tercatat']);
    }

    // Memastikan foto presensi yang file-nya hilang dari storage menampilkan gambar SVG pengganti, bukan error.
    public function test_foto_yang_file_nya_hilang_menampilkan_gambar_pengganti(): void
    {
        Storage::fake('presensi_private');
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);
        $this->pada(self::HARI . ' 07:55');
        $this->masuk($this->user1, ['foto' => UploadedFile::fake()->image('a.jpg', 200, 200), 'sumber_foto' => 'kamera'])->assertOk();

        $baris = $this->baris($this->karyawan1);
        // Menghapus file foto dari storage untuk mensimulasikan file yang hilang.
        Storage::disk('presensi_private')->delete($baris->foto_masuk);

        // Membuka foto presensi masuk sebagai admin dan memastikan tipe respons berupa gambar SVG.
        $respons = $this->sebagaiAdmin()->get("/riwayat-presensi/{$baris->id_presensi}/foto/masuk");
        $respons->assertOk();
        $this->assertStringContainsString('image/svg+xml', (string) $respons->headers->get('Content-Type'));
    }

    // Memastikan foto wajib dikirim dan hanya file gambar yang diterima ketika foto selfie diaktifkan.
    public function test_foto_wajib_dan_hanya_gambar_saat_selfie_aktif(): void
    {
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1]);
        $this->pada(self::HARI . ' 07:55');

        // Memastikan presensi tanpa foto ditolak.
        $this->masuk($this->user1)->assertStatus(422);
        // Memastikan file non-gambar (PDF) ditolak.
        $this->masuk($this->user2, ['foto' => UploadedFile::fake()->create('a.pdf', 50, 'application/pdf')])->assertStatus(422);
    }

    // Memastikan presensi ditolak ketika posisi di luar radius, akurasi GPS rendah, atau koordinat tidak valid, serta diterima ketika posisi sesuai.
    public function test_radius_lokasi_menolak_presensi_di_luar_radius_dan_akurasi_rendah(): void
    {
        Storage::fake('presensi_private');
        // Mengaktifkan foto selfie dan radius lokasi dengan titik acuan koordinat tertentu.
        DB::table('pengaturan')->update(['gunakan_foto_selfie' => 1, 'gunakan_radius_lokasi' => 1, 'latitude' => -6.2, 'longitude' => 106.8]);
        $this->pada(self::HARI . ' 07:55');

        // Menyusun data presensi dasar berisi foto dan koordinat tepat di titik acuan dengan akurasi baik.
        $dasar = fn (array $ubah = []) => array_merge([
            'foto' => UploadedFile::fake()->image('a.jpg', 200, 200), 'sumber_foto' => 'kamera',
            'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 10,
        ], $ubah);

        // Memastikan akurasi GPS 200 meter (melebihi batas) ditolak.
        $this->masuk($this->user1, $dasar(['accuracy' => 200]))->assertStatus(422);
        // Memastikan posisi di luar radius ditolak.
        $this->masuk($this->user1, $dasar(['latitude' => -6.3, 'longitude' => 106.9]))->assertStatus(422);
        // Memastikan koordinat lintang yang tidak valid ditolak.
        $this->masuk($this->user1, $dasar(['latitude' => 91]))->assertStatus(422);
        // Memastikan posisi yang sesuai diterima dan koordinat presensi masuk tersimpan.
        $this->masuk($this->user1, $dasar())->assertOk();
        $this->assertEquals(-6.2, (float) $this->baris($this->karyawan1)->latitude_masuk);
    }

    // Memastikan tampilan riwayat presensi berstatus Alpha dengan pencarian tidak memicu query lembur berulang untuk setiap baris data.
    public function test_status_baris_alpha_tidak_memicu_query_lembur_per_baris(): void
    {
        $this->pada(self::HARI . ' 09:00');
        // Menyimpan data presensi Alpha pada hari kerja bulan Februari 2030 untuk kedua karyawan sebagai data pengujian.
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

        // Mencatat query database saat halaman riwayat presensi dibuka dengan filter status dan pencarian.
        DB::enableQueryLog();
        $this->sebagaiAdmin()->get('/riwayat-presensi?status=Alpha&q=a')->assertOk();
        // Menghitung jumlah query lembur pada tabel izin dari log query.
        $queryLembur = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from `izin`') && in_array('Lembur', $q['bindings'], true))->count();

        // Memastikan jumlah query lembur tidak melebihi 4 sehingga tidak bertambah seiring jumlah baris.
        $this->assertLessThanOrEqual(4, $queryLembur);
    }
}