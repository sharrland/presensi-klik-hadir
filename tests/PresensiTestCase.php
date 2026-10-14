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

// Kelas dasar pengujian sistem presensi: menyiapkan pengaturan, satu admin, dua karyawan (satu jabatan dan satu shift 08:00-16:00,
// buffer awal 30 menit, buffer akhir 60 menit, toleransi 10 menit) serta alat bantu login lewat sesi dan simulasi waktu.
abstract class PresensiTestCase extends TestCase
{
    use RefreshDatabase;

    protected int $admin;
    protected int $user1;
    protected int $user2;
    protected int $karyawan1;
    protected int $karyawan2;
    protected int $jabatan;
    protected int $shift;

    protected function setUp(): void
    {
        parent::setUp();
        Skema::lupakan();

        // Menonaktifkan penanda Alpha otomatis (middleware) selama pengujian agar tidak menambah baris presensi di luar skenario uji.
        Cache::put('presensi_tandai_alpha_terakhir_dijalankan', now(), now()->addHour());

        DB::table('pengaturan')->insert([
            'id' => 1, 'gunakan_foto_selfie' => 0, 'gunakan_radius_lokasi' => 0, 'radius_nilai' => 100, 'radius_satuan' => 'Meter',
        ]);

        $this->admin = $this->buatUser('admin', 'admin');
        $this->user1 = $this->buatUser('budi');
        $this->user2 = $this->buatUser('sari');
        $this->jabatan = DB::table('jabatan')->insertGetId(['nama_jabatan' => 'Kasir', 'status' => 'aktif']);
        $this->shift = DB::table('shift')->insertGetId([
            'nama_shift' => 'Pagi', 'jam_masuk' => '08:00', 'jam_pulang' => '16:00',
            'buffer_awal' => 30, 'buffer_akhir' => 60, 'toleransi' => 10, 'status' => 'aktif',
        ]);
        $this->karyawan1 = $this->buatKaryawan($this->user1);
        $this->karyawan2 = $this->buatKaryawan($this->user2);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Skema::lupakan();
        parent::tearDown();
    }

    protected function buatUser(string $username, string $role = 'karyawan', string $password = 'password123', string $status = 'aktif', ?string $email = null): int
    {
        return DB::table('user')->insertGetId([
            'nama' => ucfirst($username), 'username' => $username, 'email' => $email ?? "{$username}@x.id",
            'password' => Hash::make($password), 'role' => $role, 'status' => $status,
        ]);
    }

    protected function buatKaryawan(int $idUser, ?int $idShift = null, string $tanggalMasuk = '2026-01-01'): int
    {
        return DB::table('karyawan')->insertGetId([
            'id_user' => $idUser, 'id_jabatan' => $this->jabatan, 'id_shift' => $idShift ?? $this->shift, 'tanggal_masuk' => $tanggalMasuk,
        ]);
    }

    // Mensimulasikan login dengan mengisi sesi seperti AuthController::login().
    protected function sebagai(int $idUser): static
    {
        $user = User::findOrFail($idUser);

        return $this->withSession(['auth_user' => [
            'id_user' => $user->id_user, 'nama' => $user->nama, 'username' => $user->username, 'role' => $user->role,
            'pw_sig' => SesiPengguna::tanda($user),
        ]]);
    }

    protected function sebagaiAdmin(): static
    {
        return $this->sebagai($this->admin);
    }

    // Mengatur waktu simulasi (WIB) dan menonaktifkan penanda Alpha otomatis (middleware) agar tidak menambah baris di luar skenario uji.
    protected function pada(string $waktu): void
    {
        Carbon::setTestNow(Carbon::parse($waktu, config('app.timezone')));
        Cache::put('presensi_tandai_alpha_terakhir_dijalankan', now(), now()->addHour());
    }
}