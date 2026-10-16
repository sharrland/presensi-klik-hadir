<?php

namespace Tests;

use App\Models\User;
use App\Support\SesiPengguna;
use App\Support\Skema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// Digunakan sebagai kelas dasar pengujian presensi yang menyediakan data awal (pengaturan, user, jabatan, shift, dan karyawan) serta fungsi bantu untuk simulasi login dan waktu.
abstract class PresensiTestCase extends TestCase
{
    // Menyediakan database yang direset pada setiap pengujian agar data antar pengujian tidak saling memengaruhi.
    use RefreshDatabase;

    // Menyimpan ID data awal (admin, user dan karyawan, jabatan, serta shift) yang digunakan bersama oleh pengujian turunan.
    protected int $admin;
    protected int $user1;
    protected int $user2;
    protected int $karyawan1;
    protected int $karyawan2;
    protected int $jabatan;
    protected int $shift;

    // Menyiapkan kondisi awal sebelum setiap pengujian dijalankan.
    protected function setUp(): void
    {
        parent::setUp();
        // Mereset penyimpanan sementara informasi skema database agar pengecekan kolom tidak terbawa dari pengujian sebelumnya.
        Skema::lupakan();

        // Menandai proses penandaan Alpha otomatis sudah dijalankan agar tidak berjalan otomatis dan mengubah data selama pengujian.
        Cache::put('presensi_tandai_alpha_terakhir_dijalankan', now(), now()->addHour());

        // Menyimpan pengaturan presensi bawaan: foto selfie dan radius lokasi dinonaktifkan dengan radius 100 meter.
        DB::table('pengaturan')->insert([
            'id' => 1, 'gunakan_foto_selfie' => 0, 'gunakan_radius_lokasi' => 0, 'radius_nilai' => 100, 'radius_satuan' => 'Meter',
        ]);

        // Menyimpan satu akun admin dan dua akun karyawan sebagai data awal.
        $this->admin = $this->buatUser('admin', 'admin');
        $this->user1 = $this->buatUser('budi');
        $this->user2 = $this->buatUser('sari');
        // Menyimpan data jabatan Kasir yang berstatus aktif.
        $this->jabatan = DB::table('jabatan')->insertGetId(['nama_jabatan' => 'Kasir', 'status' => 'aktif']);
        // Menyimpan data shift Pagi (08:00-16:00) beserta buffer dan toleransi keterlambatan sebagai jadwal bawaan.
        $this->shift = DB::table('shift')->insertGetId([
            'nama_shift' => 'Pagi', 'jam_masuk' => '08:00', 'jam_pulang' => '16:00',
            'buffer_awal' => 30, 'buffer_akhir' => 60, 'toleransi' => 10, 'status' => 'aktif',
        ]);
        // Menyimpan data dua karyawan yang masing-masing terhubung dengan akun user.
        $this->karyawan1 = $this->buatKaryawan($this->user1);
        $this->karyawan2 = $this->buatKaryawan($this->user2);
    }

    // Membersihkan kondisi setelah setiap pengujian selesai.
    protected function tearDown(): void
    // Mengembalikan waktu pengujian ke waktu sebenarnya.
    {
        // Mereset penyimpanan sementara informasi skema database.
        Carbon::setTestNow();
        Skema::lupakan();
        parent::tearDown();
    }

    // Menyimpan akun user ke dalam tabel user dan mengembalikan ID-nya; role, password, status, dan email dapat disesuaikan.
    protected function buatUser(string $username, string $role = 'karyawan', string $password = 'password123', string $status = 'aktif', ?string $email = null): int
    {
        return DB::table('user')->insertGetId([
            'nama' => ucfirst($username), 'username' => $username, 'email' => $email ?? "{$username}@x.id",
            'password' => Hash::make($password), 'role' => $role, 'status' => $status,
        ]);
    }

    // Menyimpan data karyawan ke dalam tabel karyawan untuk user tertentu dengan jabatan bawaan serta shift dan tanggal masuk yang dapat disesuaikan.
    protected function buatKaryawan(int $idUser, ?int $idShift = null, string $tanggalMasuk = '2026-01-01'): int
    {
        return DB::table('karyawan')->insertGetId([
            'id_user' => $idUser, 'id_jabatan' => $this->jabatan, 'id_shift' => $idShift ?? $this->shift, 'tanggal_masuk' => $tanggalMasuk,
        ]);
    }

    // Mensimulasikan pengguna yang sudah login dengan mengisi data sesi sesuai data user, termasuk tanda password.
    protected function sebagai(int $idUser): static
    {
        $user = User::findOrFail($idUser);

        return $this->withSession(['auth_user' => [
            'id_user' => $user->id_user, 'nama' => $user->nama, 'username' => $user->username, 'role' => $user->role,
            'pw_sig' => SesiPengguna::tanda($user),
        ]]);
    }

    // Mensimulasikan login sebagai admin.
    protected function sebagaiAdmin(): static
    {
        return $this->sebagai($this->admin);
    }

    // Mengatur waktu sistem pada saat pengujian ke waktu tertentu dan menandai penandaan Alpha otomatis sudah dijalankan.
    protected function pada(string $waktu): void
    {
        Carbon::setTestNow(Carbon::parse($waktu, config('app.timezone')));
        Cache::put('presensi_tandai_alpha_terakhir_dijalankan', now(), now()->addHour());
    }
}