<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\PresensiTestCase;

class AutentikasiTest extends PresensiTestCase
{
    public function test_login_dengan_kolom_kosong_ditolak(): void
    {
        $this->post('/login', [])->assertSessionHasErrors(['username', 'password']);
    }

    public function test_login_berhasil_dan_diarahkan_menurut_peran(): void
    {
        $this->post('/login', ['username' => 'admin', 'password' => 'password123'])->assertRedirect('/dashboard');
        $this->flushSession();
        $this->post('/login', ['username' => 'budi', 'password' => 'password123'])->assertRedirect('/presensi');
        $this->assertSame('budi', session('auth_user.username'));
        $this->assertNotEmpty(session('auth_user.pw_sig'));
    }

    public function test_login_dengan_email_berhasil(): void
    {
        $this->post('/login', ['username' => 'budi@x.id', 'password' => 'password123'])->assertRedirect('/presensi');
    }

    public function test_password_salah_dan_user_tidak_ada_memberi_pesan_yang_sama(): void
    {
        $this->post('/login', ['username' => 'budi', 'password' => 'salahsalah']);
        $pesan1 = session('toast.message');
        $this->assertNull(session('auth_user'));

        $this->post('/login', ['username' => 'tidak-ada', 'password' => 'password123']);
        $this->assertSame($pesan1, session('toast.message'));
    }

    public function test_akun_nonaktif_tidak_bisa_login(): void
    {
        $this->buatUser('mati', 'karyawan', 'password123', 'nonaktif');
        $this->post('/login', ['username' => 'mati', 'password' => 'password123']);
        $this->assertNull(session('auth_user'));
        $this->assertSame('error', session('toast.type'));
    }

    // Panjang minimal password hanya berlaku saat membuat/mengganti password; akun lama dengan password pendek tetap bisa masuk.
    public function test_password_pendek_pada_akun_lama_tetap_bisa_login(): void
    {
        $this->buatUser('lama', 'karyawan', 'abcde');
        $this->post('/login', ['username' => 'lama', 'password' => 'abcde'])->assertRedirect('/presensi');
    }

    // MSL-08: bila username satu akun sama dengan email akun lain (data lama), username diprioritaskan sehingga hasilnya pasti.
    public function test_username_diprioritaskan_daripada_email_pada_data_lama(): void
    {
        $this->buatUser('pemilik-email', 'karyawan', 'passEmail1', 'aktif', 'target@x.id');
        $this->buatUser('target@x.id', 'karyawan', 'passUsername1', 'aktif', 'lain@x.id');

        $this->post('/login', ['username' => 'target@x.id', 'password' => 'passUsername1']);
        $this->assertSame('target@x.id', session('auth_user.username'));
    }

    // MSL-01: karyawan berbeda dari satu IP (satu Wi-Fi restoran) tidak boleh saling memblokir.
    public function test_dua_belas_karyawan_berbeda_bisa_login_dari_satu_ip(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->buatUser("emp{$i}");
        }

        for ($i = 1; $i <= 12; $i++) {
            $this->flushSession();
            $this->post('/login', ['username' => "emp{$i}", 'password' => 'password123'])->assertStatus(302);
            $this->assertSame("emp{$i}", session('auth_user.username'));
        }
    }

    // Percobaan beruntun terhadap SATU akun tetap dibatasi (anti brute force), tetapi akun lain tidak terdampak.
    public function test_percobaan_berulang_pada_satu_akun_dibatasi_tanpa_memblokir_akun_lain(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['username' => 'budi', 'password' => 'salahsalah'])->assertStatus(302);
        }
        $this->post('/login', ['username' => 'budi', 'password' => 'salahsalah'])->assertStatus(429);

        $this->flushSession();
        $this->post('/login', ['username' => 'sari', 'password' => 'password123'])->assertRedirect('/presensi');
    }

    // MSL-25: mengganti password mengakhiri sesi lain milik akun yang sama.
    public function test_sesi_lama_berakhir_setelah_password_diganti(): void
    {
        $this->sebagai($this->user1)->get('/presensi')->assertOk();

        DB::table('user')->where('id_user', $this->user1)->update(['password' => Hash::make('passwordBaru1')]);

        $this->sebagai($this->user1)->withSession([
            'auth_user' => ['id_user' => $this->user1, 'nama' => 'Budi', 'username' => 'budi', 'role' => 'karyawan', 'pw_sig' => 'tanda-lama-0000000000'],
        ])->get('/presensi')->assertRedirect(route('login'));
    }

    public function test_sesi_lama_tanpa_tanda_password_tetap_valid(): void
    {
        $this->withSession(['auth_user' => ['id_user' => $this->user1, 'nama' => 'Budi', 'username' => 'budi', 'role' => 'karyawan']])
            ->get('/presensi')->assertOk();
    }

    public function test_akun_dinonaktifkan_saat_sesi_aktif_langsung_keluar(): void
    {
        DB::table('user')->where('id_user', $this->user1)->update(['status' => 'nonaktif']);
        $this->sebagai($this->user1)->get('/presensi')->assertRedirect(route('login'));
    }

    public function test_ganti_password_wajib_berbeda_dan_memperbarui_sesi(): void
    {
        $this->sebagai($this->user1)->put('/profil/password', [
            'current_password' => 'password123', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('password');

        $this->sebagai($this->user1)->put('/profil/password', [
            'current_password' => 'password123', 'password' => 'passwordBaru1', 'password_confirmation' => 'passwordBaru1',
        ])->assertSessionHasNoErrors();

        $user = User::find($this->user1);
        $this->assertTrue(Hash::check('passwordBaru1', $user->password));
        // Sesi yang sedang dipakai ikut diperbarui sehingga pengguna tidak terlempar keluar.
        $this->get('/presensi')->assertOk();
    }

    public function test_profil_menolak_username_berformat_email_atau_berspasi(): void
    {
        foreach (['sari@x.id', 'a b c', 'budi!'] as $username) {
            $this->sebagai($this->user1)->put('/profil', ['nama' => 'Budi', 'username' => $username, 'email' => 'budi@x.id'])
                ->assertSessionHasErrors('username');
        }
    }

    public function test_hak_akses_per_peran(): void
    {
        foreach (['/karyawan', '/shift', '/jabatan', '/hari-libur', '/laporan/rekap-presensi', '/setting', '/izin/ajukan-lembur'] as $url) {
            $this->sebagai($this->user1)->get($url)->assertForbidden();
        }
        foreach (['/presensi', '/izin/ajukan'] as $url) {
            $this->sebagaiAdmin()->get($url)->assertForbidden();
        }
        $this->flushSession();
        $this->get('/presensi')->assertRedirect(route('login'));
    }
}