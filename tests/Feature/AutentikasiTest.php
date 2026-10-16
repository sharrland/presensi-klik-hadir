<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\PresensiTestCase;

// Digunakan untuk menguji alur autentikasi pengguna, meliputi validasi login, pengalihan berdasarkan role, pembatasan percobaan login, keabsahan sesi, penggantian password, serta hak akses halaman per role.
class AutentikasiTest extends PresensiTestCase
{
    // Memastikan login dengan username dan password kosong ditolak dengan pesan validasi.
    public function test_login_dengan_kolom_kosong_ditolak(): void
    {
        $this->post('/login', [])->assertSessionHasErrors(['username', 'password']);
    }

    // Memastikan login berhasil dan pengguna diarahkan sesuai role: admin ke dashboard, karyawan ke halaman presensi, serta data sesi tersimpan.
    public function test_login_berhasil_dan_diarahkan_menurut_peran(): void
    {
        $this->post('/login', ['username' => 'admin', 'password' => 'password123'])->assertRedirect('/dashboard');
        // Mengosongkan sesi sebelum login sebagai karyawan agar tidak terpengaruh login admin sebelumnya.
        $this->flushSession();
        $this->post('/login', ['username' => 'budi', 'password' => 'password123'])->assertRedirect('/presensi');
        $this->assertSame('budi', session('auth_user.username'));
        $this->assertNotEmpty(session('auth_user.pw_sig'));
    }

    // Memastikan login dapat dilakukan menggunakan email sebagai pengganti username.
    public function test_login_dengan_email_berhasil(): void
    {
        $this->post('/login', ['username' => 'budi@x.id', 'password' => 'password123'])->assertRedirect('/presensi');
    }

    // Memastikan password salah dan akun yang tidak ditemukan menghasilkan pesan error yang sama sehingga tidak membuka informasi keberadaan akun.
    public function test_password_salah_dan_user_tidak_ada_memberi_pesan_yang_sama(): void
    {
        $this->post('/login', ['username' => 'budi', 'password' => 'salahsalah']);
        $pesan1 = session('toast.message');
        $this->assertNull(session('auth_user'));

        $this->post('/login', ['username' => 'tidak-ada', 'password' => 'password123']);
        $this->assertSame($pesan1, session('toast.message'));
    }

    // Memastikan akun berstatus nonaktif tidak dapat login dan menampilkan pesan error.
    public function test_akun_nonaktif_tidak_bisa_login(): void
    {
        $this->buatUser('mati', 'karyawan', 'password123', 'nonaktif');
        $this->post('/login', ['username' => 'mati', 'password' => 'password123']);
        $this->assertNull(session('auth_user'));
        $this->assertSame('error', session('toast.type'));
    }

    // Memastikan akun lama dengan password pendek (kurang dari 8 karakter) tetap dapat login.
    public function test_password_pendek_pada_akun_lama_tetap_bisa_login(): void
    {
        $this->buatUser('lama', 'karyawan', 'abcde');
        $this->post('/login', ['username' => 'lama', 'password' => 'abcde'])->assertRedirect('/presensi');
    }

    // Memastikan username diprioritaskan daripada email apabila terdapat data lama yang username-nya sama dengan email akun lain.
    public function test_username_diprioritaskan_daripada_email_pada_data_lama(): void
    {
        $this->buatUser('pemilik-email', 'karyawan', 'passEmail1', 'aktif', 'target@x.id');
        $this->buatUser('target@x.id', 'karyawan', 'passUsername1', 'aktif', 'lain@x.id');

        $this->post('/login', ['username' => 'target@x.id', 'password' => 'passUsername1']);
        $this->assertSame('target@x.id', session('auth_user.username'));
    }

    // Memastikan 12 karyawan berbeda dapat login dari satu alamat IP yang sama tanpa terblokir.
    public function test_dua_belas_karyawan_berbeda_bisa_login_dari_satu_ip(): void
    {
        // Menyimpan 12 akun karyawan sebagai data pengujian.
        for ($i = 1; $i <= 12; $i++) {
            $this->buatUser("emp{$i}");
        }

        // Melakukan login untuk setiap akun dan memastikan sesi terbentuk sesuai akun masing-masing.
        for ($i = 1; $i <= 12; $i++) {
            $this->flushSession();
            $this->post('/login', ['username' => "emp{$i}", 'password' => 'password123'])->assertStatus(302);
            $this->assertSame("emp{$i}", session('auth_user.username'));
        }
    }

    // Memastikan percobaan login gagal berulang pada satu akun dibatasi (status 429) tanpa memblokir akun lain.
    public function test_percobaan_berulang_pada_satu_akun_dibatasi_tanpa_memblokir_akun_lain(): void
    {
        // Melakukan 10 kali percobaan login dengan password salah, lalu memastikan percobaan berikutnya ditolak karena melebihi batas.
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['username' => 'budi', 'password' => 'salahsalah'])->assertStatus(302);
        }
        $this->post('/login', ['username' => 'budi', 'password' => 'salahsalah'])->assertStatus(429);

        // Memastikan akun lain tetap dapat login setelah akun pertama dibatasi.
        $this->flushSession();
        $this->post('/login', ['username' => 'sari', 'password' => 'password123'])->assertRedirect('/presensi');
    }

    // Memastikan sesi lama berakhir dan pengguna diarahkan ke halaman login setelah password diganti.
    public function test_sesi_lama_berakhir_setelah_password_diganti(): void
    {
        // Memastikan sesi yang valid dapat membuka halaman presensi sebelum password diganti.
        $this->sebagai($this->user1)->get('/presensi')->assertOk();

        // Mengganti password pada database untuk mensimulasikan perubahan password dari perangkat lain.
        DB::table('user')->where('id_user', $this->user1)->update(['password' => Hash::make('passwordBaru1')]);

        // Mensimulasikan sesi lama dengan tanda password yang sudah tidak sesuai, lalu memastikan pengguna diarahkan ke halaman login.
        $this->sebagai($this->user1)->withSession([
            'auth_user' => ['id_user' => $this->user1, 'nama' => 'Budi', 'username' => 'budi', 'role' => 'karyawan', 'pw_sig' => 'tanda-lama-0000000000'],
        ])->get('/presensi')->assertRedirect(route('login'));
    }

    // Memastikan sesi lama yang belum memiliki tanda password tetap dianggap valid.
    public function test_sesi_lama_tanpa_tanda_password_tetap_valid(): void
    {
        $this->withSession(['auth_user' => ['id_user' => $this->user1, 'nama' => 'Budi', 'username' => 'budi', 'role' => 'karyawan']])
            ->get('/presensi')->assertOk();
    }

    // Memastikan pengguna yang akunnya dinonaktifkan saat sesi masih aktif langsung diarahkan keluar ke halaman login.
    public function test_akun_dinonaktifkan_saat_sesi_aktif_langsung_keluar(): void
    {
        DB::table('user')->where('id_user', $this->user1)->update(['status' => 'nonaktif']);
        $this->sebagai($this->user1)->get('/presensi')->assertRedirect(route('login'));
    }

    // Memastikan password baru wajib berbeda dengan password saat ini dan sesi tetap valid setelah password berhasil diganti.
    public function test_ganti_password_wajib_berbeda_dan_memperbarui_sesi(): void
    {
        // Memastikan password baru yang sama dengan password saat ini ditolak dengan pesan validasi.
        $this->sebagai($this->user1)->put('/profil/password', [
            'current_password' => 'password123', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('password');

        // Memastikan penggantian password dengan password baru yang berbeda berhasil tanpa error validasi.
        $this->sebagai($this->user1)->put('/profil/password', [
            'current_password' => 'password123', 'password' => 'passwordBaru1', 'password_confirmation' => 'passwordBaru1',
        ])->assertSessionHasNoErrors();

        // Memastikan password tersimpan dalam bentuk hash yang sesuai dan sesi pengguna masih dapat membuka halaman presensi.
        $user = User::find($this->user1);
        $this->assertTrue(Hash::check('passwordBaru1', $user->password));
        $this->get('/presensi')->assertOk();
    }

    // Memastikan profil menolak username berformat email, mengandung spasi, atau mengandung karakter tidak diizinkan.
    public function test_profil_menolak_username_berformat_email_atau_berspasi(): void
    {
        foreach (['sari@x.id', 'a b c', 'budi!'] as $username) {
            $this->sebagai($this->user1)->put('/profil', ['nama' => 'Budi', 'username' => $username, 'email' => 'budi@x.id'])
                ->assertSessionHasErrors('username');
        }
    }

    // Memastikan pembatasan akses halaman per role: halaman admin ditolak untuk karyawan, halaman karyawan ditolak untuk admin, dan pengguna tanpa login diarahkan ke halaman login.
    public function test_hak_akses_per_peran(): void
    {
        // Memastikan karyawan tidak dapat membuka halaman khusus admin (status 403).
        foreach (['/karyawan', '/shift', '/jabatan', '/hari-libur', '/laporan/rekap-presensi', '/setting', '/izin/ajukan-lembur'] as $url) {
            $this->sebagai($this->user1)->get($url)->assertForbidden();
        }
        // Memastikan admin tidak dapat membuka halaman khusus karyawan (status 403).
        foreach (['/presensi', '/izin/ajukan'] as $url) {
            $this->sebagaiAdmin()->get($url)->assertForbidden();
        }
        // Memastikan pengguna yang belum login diarahkan ke halaman login.
        $this->flushSession();
        $this->get('/presensi')->assertRedirect(route('login'));
    }
}