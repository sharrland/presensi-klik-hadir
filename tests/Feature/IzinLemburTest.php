<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\PresensiTestCase;

// Digunakan untuk menguji pengajuan izin, sakit, cuti, dan lembur, meliputi validasi tanggal, alasan, rentang, jatah cuti, hak persetujuan, serta pencatatan jejak audit keputusan.
class IzinLemburTest extends PresensiTestCase
{
    // Menyiapkan kondisi awal pengujian dengan mengatur waktu sistem ke 4 Maret 2030 pukul 09:00.
    protected function setUp(): void
    {
        parent::setUp();
        $this->pada('2030-03-04 09:00');
    }

    // Mengirim pengajuan izin sebagai karyawan pertama dengan data bawaan (sakit selama dua hari) yang dapat diubah sesuai kebutuhan pengujian.
    private function ajukan(array $ubah = [])
    {
        return $this->sebagai($this->user1)->post('/izin', array_merge([
            'jenis' => 'Sakit', 'durasi' => 'Hari', 'tanggal_mulai' => '2030-03-11', 'tanggal_selesai' => '2030-03-12', 'alasan' => 'demam',
        ], $ubah));
    }

    // Menentukan apakah pesan toast bertipe error ditampilkan pada sesi.
    private function adaToastError(): bool
    {
        return session('toast.type') === 'error';
    }

    // Memastikan pengajuan yang valid tersimpan dengan status Menunggu.
    public function test_pengajuan_valid_berstatus_menunggu(): void
    {
        $this->ajukan()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Sakit', 'status' => 'Menunggu']);
    }

    // Memastikan pengajuan izin dan cuti dengan tanggal lampau ditolak dan tidak tersimpan.
    public function test_izin_dan_cuti_tidak_boleh_tanggal_lampau(): void
    {
        $this->ajukan(['jenis' => 'Izin', 'tanggal_mulai' => '2030-03-01', 'tanggal_selesai' => '2030-03-01']);
        $this->assertTrue($this->adaToastError());
        $this->assertDatabaseMissing('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Izin']);

        $this->ajukan(['jenis' => 'Cuti', 'tanggal_mulai' => '2030-03-01', 'tanggal_selesai' => '2030-03-01']);
        $this->assertTrue($this->adaToastError());
    }

    // Memastikan pengajuan sakit hanya boleh mundur sampai batas konfigurasi: dalam batas diterima, melewati batas ditolak.
    public function test_sakit_boleh_mundur_sampai_batas_konfigurasi_saja(): void
    {
        $this->ajukan(['tanggal_mulai' => '2030-03-01', 'tanggal_selesai' => '2030-03-01'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Sakit', 'tanggal_mulai' => '2030-03-01']);

        $this->ajukan(['tanggal_mulai' => '2030-02-20', 'tanggal_selesai' => '2030-02-20']);
        $this->assertTrue($this->adaToastError());
        $this->assertDatabaseMissing('izin', ['id_karyawan' => $this->karyawan1, 'tanggal_mulai' => '2030-02-20']);
    }

    // Memastikan alasan wajib diisi untuk izin dan cuti, tetapi bersifat opsional untuk sakit.
    public function test_alasan_wajib_untuk_izin_dan_cuti_tetapi_tidak_untuk_sakit(): void
    {
        $this->ajukan(['jenis' => 'Izin', 'alasan' => '']);
        $this->assertTrue($this->adaToastError());

        $this->ajukan(['jenis' => 'Sakit', 'alasan' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Sakit']);
    }

    // Memastikan alasan lebih dari 1000 karakter ditolak dengan pesan validasi.
    public function test_alasan_lebih_dari_1000_karakter_ditolak_validasi(): void
    {
        $this->ajukan(['alasan' => str_repeat('a', 1001)])->assertSessionHasErrors('alasan');
    }

    // Memastikan pengajuan yang tanggalnya bertumpang tindih dengan pengajuan sebelumnya ditolak sehingga hanya satu data yang tersimpan.
    public function test_pengajuan_bertumpang_tindih_ditolak(): void
    {
        $this->ajukan()->assertSessionHasNoErrors();
        $this->ajukan(['tanggal_mulai' => '2030-03-12', 'tanggal_selesai' => '2030-03-13']);
        $this->assertSame(1, DB::table('izin')->where('id_karyawan', $this->karyawan1)->count());
    }

    // Memastikan pengajuan dengan rentang lebih dari 31 hari ditolak dengan pesan validasi.
    public function test_rentang_lebih_dari_31_hari_ditolak(): void
    {
        $this->ajukan(['tanggal_mulai' => '2030-04-01', 'tanggal_selesai' => '2030-06-30'])->assertSessionHasErrors();
    }

    // Memastikan jatah cuti tahunan dibatasi: cuti diterima selama jatah mencukupi dan ditolak ketika melebihi jatah.
    public function test_jatah_cuti_tahunan_dibatasi(): void
    {
        // Menetapkan jatah cuti tahunan sebesar 5 hari dan menyiapkan fungsi untuk mengajukan cuti.
        config(['presensi.jatah_cuti_tahunan' => 5]);
        $cuti = fn (string $mulai, string $selesai) => $this->ajukan(['jenis' => 'Cuti', 'tanggal_mulai' => $mulai, 'tanggal_selesai' => $selesai, 'alasan' => 'liburan']);

        // Mengajukan cuti 3 hari yang masih dalam jatah, lalu memastikan data tersimpan.
        $cuti('2030-03-18', '2030-03-20');
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Cuti', 'tanggal_mulai' => '2030-03-18']);

        // Mengajukan cuti 3 hari tambahan yang melebihi jatah, lalu memastikan pengajuan ditolak dengan pesan jatah cuti.
        $cuti('2030-04-01', '2030-04-03');
        $this->assertTrue($this->adaToastError());
        $this->assertStringContainsString('Jatah Cuti', session('toast.message'));
        $this->assertDatabaseMissing('izin', ['id_karyawan' => $this->karyawan1, 'tanggal_mulai' => '2030-04-01']);

        // Mengajukan cuti 2 hari yang masih sesuai sisa jatah, lalu memastikan data tersimpan.
        $cuti('2030-04-08', '2030-04-09');
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'tanggal_mulai' => '2030-04-08']);
    }

    // Memastikan pembatasan jatah cuti dapat dimatikan melalui konfigurasi sehingga cuti panjang tetap diterima.
    public function test_jatah_cuti_dapat_dimatikan_lewat_konfigurasi(): void
    {
        config(['presensi.jatah_cuti_tahunan' => 0]);
        $this->ajukan(['jenis' => 'Cuti', 'tanggal_mulai' => '2030-03-18', 'tanggal_selesai' => '2030-04-10', 'alasan' => 'liburan'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Cuti']);
    }

    // Memastikan persetujuan oleh admin mengubah status menjadi Disetujui serta mencatat pemutus dan waktu keputusan.
    public function test_keputusan_admin_mencatat_jejak_audit(): void
    {
        $this->ajukan()->assertSessionHasNoErrors();
        $id = DB::table('izin')->where('id_karyawan', $this->karyawan1)->value('id_izin');

        $this->sebagaiAdmin()->post("/izin/{$id}/setujui");
        $izin = DB::table('izin')->where('id_izin', $id)->first();
        $this->assertSame('Disetujui', $izin->status);
        $this->assertSame($this->admin, (int) $izin->diputuskan_oleh);
        $this->assertNotNull($izin->diputuskan_pada);
    }

    // Memastikan karyawan tidak dapat menyetujui pengajuan izin miliknya sendiri sehingga status tetap Menunggu.
    public function test_karyawan_tidak_bisa_menyetujui_izin_sendiri(): void
    {
        $this->ajukan();
        $id = DB::table('izin')->where('id_karyawan', $this->karyawan1)->value('id_izin');

        $this->sebagai($this->user1)->post("/izin/{$id}/setujui");
        $this->assertSame('Menunggu', DB::table('izin')->where('id_izin', $id)->value('status'));
    }

    // Memastikan karyawan lain tidak dapat melihat maupun menghapus pengajuan milik karyawan lain (status 403).
    public function test_karyawan_lain_tidak_bisa_melihat_atau_menghapus_izin_orang(): void
    {
        $this->ajukan();
        $id = DB::table('izin')->where('id_karyawan', $this->karyawan1)->value('id_izin');

        $this->sebagai($this->user2)->get("/izin/{$id}")->assertForbidden();
        $this->sebagai($this->user2)->delete("/izin/{$id}")->assertForbidden();
    }

    // Mengirim pengajuan lembur sebagai admin untuk karyawan kedua dengan data bawaan yang dapat diubah sesuai kebutuhan pengujian.
    private function lembur(array $ubah = [])
    {
        return $this->sebagaiAdmin()->post('/izin/lembur', array_merge([
            'id_karyawan' => $this->karyawan2, 'tanggal_lembur' => '2030-03-06', 'id_shift' => $this->shift,
            'mulai_lembur' => '16:00', 'selesai_lembur' => '18:00', 'alasan' => 'stok',
        ], $ubah));
    }

    // Memastikan pengajuan lembur yang valid tersimpan dengan status Menunggu persetujuan karyawan.
    public function test_lembur_valid_tersimpan_menunggu_persetujuan_karyawan(): void
    {
        $this->lembur()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan2, 'jenis' => 'Lembur', 'status' => 'Menunggu']);
    }

    // Memastikan tanggal lembur lampau ditolak, sedangkan tanggal hari ini diterima.
    public function test_lembur_tidak_boleh_tanggal_lampau(): void
    {
        $this->lembur(['tanggal_lembur' => '2030-03-01'])->assertSessionHasErrors('tanggal_lembur');
        $this->lembur(['tanggal_lembur' => '2030-03-04'])->assertSessionHasNoErrors();
    }

    // Memastikan pengajuan lembur untuk karyawan yang akunnya nonaktif ditolak.
    public function test_lembur_untuk_karyawan_nonaktif_ditolak(): void
    {
        DB::table('user')->where('id_user', $this->user2)->update(['status' => 'nonaktif']);
        $this->lembur()->assertSessionHasErrors('id_karyawan');
    }

    // Memastikan alasan lembur lebih dari 1000 karakter ditolak dengan pesan validasi.
    public function test_alasan_lembur_lebih_dari_1000_karakter_ditolak_validasi(): void
    {
        $this->lembur(['alasan' => str_repeat('a', 1001)])->assertSessionHasErrors('alasan');
    }

    // Memastikan lembur hanya dapat disetujui oleh karyawan pemilik lembur, bukan oleh admin maupun karyawan lain.
    public function test_hanya_pemilik_yang_bisa_menyetujui_lembur(): void
    {
        $this->lembur();
        $id = DB::table('izin')->where('jenis', 'Lembur')->value('id_izin');

        // Memastikan persetujuan oleh admin dan karyawan lain tidak mengubah status lembur.
        $this->sebagaiAdmin()->post("/izin/{$id}/setujui");
        $this->sebagai($this->user1)->post("/izin/{$id}/setujui");
        $this->assertSame('Menunggu', DB::table('izin')->where('id_izin', $id)->value('status'));

        // Memastikan persetujuan oleh karyawan pemilik mengubah status menjadi Disetujui dan mencatat pemutusnya.
        $this->sebagai($this->user2)->post("/izin/{$id}/setujui");
        $izin = DB::table('izin')->where('id_izin', $id)->first();
        $this->assertSame('Disetujui', $izin->status);
        $this->assertSame($this->user2, (int) $izin->diputuskan_oleh);
    }
}