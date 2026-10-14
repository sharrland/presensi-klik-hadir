<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\PresensiTestCase;

class IzinLemburTest extends PresensiTestCase
{
    // Hari simulasi: Senin 4 Maret 2030, 09:00 WIB.
    protected function setUp(): void
    {
        parent::setUp();
        $this->pada('2030-03-04 09:00');
    }

    private function ajukan(array $ubah = [])
    {
        return $this->sebagai($this->user1)->post('/izin', array_merge([
            'jenis' => 'Sakit', 'durasi' => 'Hari', 'tanggal_mulai' => '2030-03-11', 'tanggal_selesai' => '2030-03-12', 'alasan' => 'demam',
        ], $ubah));
    }

    private function adaToastError(): bool
    {
        return session('toast.type') === 'error';
    }

    public function test_pengajuan_valid_berstatus_menunggu(): void
    {
        $this->ajukan()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Sakit', 'status' => 'Menunggu']);
    }

    public function test_izin_dan_cuti_tidak_boleh_tanggal_lampau(): void
    {
        $this->ajukan(['jenis' => 'Izin', 'tanggal_mulai' => '2030-03-01', 'tanggal_selesai' => '2030-03-01']);
        $this->assertTrue($this->adaToastError());
        $this->assertDatabaseMissing('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Izin']);

        $this->ajukan(['jenis' => 'Cuti', 'tanggal_mulai' => '2030-03-01', 'tanggal_selesai' => '2030-03-01']);
        $this->assertTrue($this->adaToastError());
    }

    public function test_sakit_boleh_mundur_sampai_batas_konfigurasi_saja(): void
    {
        $this->ajukan(['tanggal_mulai' => '2030-03-01', 'tanggal_selesai' => '2030-03-01'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Sakit', 'tanggal_mulai' => '2030-03-01']);

        $this->ajukan(['tanggal_mulai' => '2030-02-20', 'tanggal_selesai' => '2030-02-20']);
        $this->assertTrue($this->adaToastError());
        $this->assertDatabaseMissing('izin', ['id_karyawan' => $this->karyawan1, 'tanggal_mulai' => '2030-02-20']);
    }

    public function test_alasan_wajib_untuk_izin_dan_cuti_tetapi_tidak_untuk_sakit(): void
    {
        $this->ajukan(['jenis' => 'Izin', 'alasan' => '']);
        $this->assertTrue($this->adaToastError());

        $this->ajukan(['jenis' => 'Sakit', 'alasan' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Sakit']);
    }

    // MSL-04: alasan terlalu panjang harus ditolak validasi, bukan error 500.
    public function test_alasan_lebih_dari_1000_karakter_ditolak_validasi(): void
    {
        $this->ajukan(['alasan' => str_repeat('a', 1001)])->assertSessionHasErrors('alasan');
    }

    public function test_pengajuan_bertumpang_tindih_ditolak(): void
    {
        $this->ajukan()->assertSessionHasNoErrors();
        $this->ajukan(['tanggal_mulai' => '2030-03-12', 'tanggal_selesai' => '2030-03-13']);
        $this->assertSame(1, DB::table('izin')->where('id_karyawan', $this->karyawan1)->count());
    }

    public function test_rentang_lebih_dari_31_hari_ditolak(): void
    {
        $this->ajukan(['tanggal_mulai' => '2030-04-01', 'tanggal_selesai' => '2030-06-30'])->assertSessionHasErrors();
    }

    public function test_jatah_cuti_tahunan_dibatasi(): void
    {
        config(['presensi.jatah_cuti_tahunan' => 5]);
        $cuti = fn (string $mulai, string $selesai) => $this->ajukan(['jenis' => 'Cuti', 'tanggal_mulai' => $mulai, 'tanggal_selesai' => $selesai, 'alasan' => 'liburan']);

        $cuti('2030-03-18', '2030-03-20'); // 3 hari
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Cuti', 'tanggal_mulai' => '2030-03-18']);

        $cuti('2030-04-01', '2030-04-03'); // +3 = 6 > 5
        $this->assertTrue($this->adaToastError());
        $this->assertStringContainsString('Jatah Cuti', session('toast.message'));
        $this->assertDatabaseMissing('izin', ['id_karyawan' => $this->karyawan1, 'tanggal_mulai' => '2030-04-01']);

        $cuti('2030-04-08', '2030-04-09'); // +2 = 5 (pas)
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'tanggal_mulai' => '2030-04-08']);
    }

    public function test_jatah_cuti_dapat_dimatikan_lewat_konfigurasi(): void
    {
        config(['presensi.jatah_cuti_tahunan' => 0]);
        $this->ajukan(['jenis' => 'Cuti', 'tanggal_mulai' => '2030-03-18', 'tanggal_selesai' => '2030-04-10', 'alasan' => 'liburan'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan1, 'jenis' => 'Cuti']);
    }

    // MSL-17: keputusan admin tercatat siapa dan kapan.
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

    public function test_karyawan_tidak_bisa_menyetujui_izin_sendiri(): void
    {
        $this->ajukan();
        $id = DB::table('izin')->where('id_karyawan', $this->karyawan1)->value('id_izin');

        $this->sebagai($this->user1)->post("/izin/{$id}/setujui");
        $this->assertSame('Menunggu', DB::table('izin')->where('id_izin', $id)->value('status'));
    }

    public function test_karyawan_lain_tidak_bisa_melihat_atau_menghapus_izin_orang(): void
    {
        $this->ajukan();
        $id = DB::table('izin')->where('id_karyawan', $this->karyawan1)->value('id_izin');

        $this->sebagai($this->user2)->get("/izin/{$id}")->assertForbidden();
        $this->sebagai($this->user2)->delete("/izin/{$id}")->assertForbidden();
    }

    private function lembur(array $ubah = [])
    {
        return $this->sebagaiAdmin()->post('/izin/lembur', array_merge([
            'id_karyawan' => $this->karyawan2, 'tanggal_lembur' => '2030-03-06', 'id_shift' => $this->shift,
            'mulai_lembur' => '16:00', 'selesai_lembur' => '18:00', 'alasan' => 'stok',
        ], $ubah));
    }

    public function test_lembur_valid_tersimpan_menunggu_persetujuan_karyawan(): void
    {
        $this->lembur()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('izin', ['id_karyawan' => $this->karyawan2, 'jenis' => 'Lembur', 'status' => 'Menunggu']);
    }

    // MSL-16: lembur lampau langsung kedaluwarsa, jadi tidak boleh dibuat.
    public function test_lembur_tidak_boleh_tanggal_lampau(): void
    {
        $this->lembur(['tanggal_lembur' => '2030-03-01'])->assertSessionHasErrors('tanggal_lembur');
        $this->lembur(['tanggal_lembur' => '2030-03-04'])->assertSessionHasNoErrors(); // hari ini masih boleh
    }

    public function test_lembur_untuk_karyawan_nonaktif_ditolak(): void
    {
        DB::table('user')->where('id_user', $this->user2)->update(['status' => 'nonaktif']);
        $this->lembur()->assertSessionHasErrors('id_karyawan');
    }

    public function test_alasan_lembur_lebih_dari_1000_karakter_ditolak_validasi(): void
    {
        $this->lembur(['alasan' => str_repeat('a', 1001)])->assertSessionHasErrors('alasan');
    }

    public function test_hanya_pemilik_yang_bisa_menyetujui_lembur(): void
    {
        $this->lembur();
        $id = DB::table('izin')->where('jenis', 'Lembur')->value('id_izin');

        $this->sebagaiAdmin()->post("/izin/{$id}/setujui");
        $this->sebagai($this->user1)->post("/izin/{$id}/setujui");
        $this->assertSame('Menunggu', DB::table('izin')->where('id_izin', $id)->value('status'));

        $this->sebagai($this->user2)->post("/izin/{$id}/setujui");
        $izin = DB::table('izin')->where('id_izin', $id)->first();
        $this->assertSame('Disetujui', $izin->status);
        $this->assertSame($this->user2, (int) $izin->diputuskan_oleh);
    }
}