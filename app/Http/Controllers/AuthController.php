<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\SesiPengguna;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

// Digunakan untuk menangani proses autentikasi pengguna, meliputi tampilan login, verifikasi kredensial, pembuatan sesi, dan logout dari sistem.
class AuthController extends Controller
{
    // Menampilkan halaman form login untuk pengguna yang belum masuk ke sistem.
    public function showLogin(): View
    {
        return view('auth.login');
    }

    // Menangani proses login dengan memvalidasi kredensial, memeriksa status akun, dan mengarahkan pengguna sesuai role setelah berhasil masuk.
    public function login(Request $request): RedirectResponse
    {
        // Memastikan username/email dan password sudah diisi sebelum proses verifikasi.
        // Panjang minimal password sengaja tidak diterapkan saat login agar akun lama dengan password lebih pendek tetap dapat masuk; hanya batas maksimal 72 karakter (batas bcrypt) yang diberlakukan.
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        // Mengambil data user berdasarkan username terlebih dahulu, lalu berdasarkan email jika username tidak ditemukan.
        // Pencarian dua tahap ini memastikan username diprioritaskan apabila terdapat username yang sama dengan email akun lain.
        $user = User::where('username', $credentials['username'])->first()
            ?? User::where('email', $credentials['username'])->first();

        // Menangani kondisi ketika akun tidak ditemukan atau password yang dimasukkan tidak cocok, lalu menampilkan pesan error tanpa membedakan penyebabnya.
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput($request->only('username'))
                ->with('toast', [
                    'type' => 'error',
                    'message' => 'Username/email atau password salah.',
                ]);
        }

        // Menangani kondisi ketika akun ditemukan namun berstatus tidak aktif, sehingga login ditolak.
        if ($user->status !== 'aktif') {
            return back()->with('toast', [
                'type' => 'error',
                'message' => 'Akun Anda sedang tidak aktif. Hubungi administrator.',
            ]);
        }

        // Menyimpan data sesi login pengguna setelah kredensial dinyatakan valid dan memperbarui ID sesi untuk mencegah session fixation.
        // Tanda password (pw_sig) disimpan agar sesi lain milik akun ini otomatis tidak berlaku ketika password diganti.
        $request->session()->regenerate();
        $request->session()->put('auth_user', [
            'id_user' => $user->id_user,
            'nama' => $user->nama,
            'username' => $user->username,
            'role' => $user->role,
            'pw_sig' => SesiPengguna::tanda($user),
        ]);

        // Menentukan halaman tujuan berdasarkan role akun: admin ke dashboard, karyawan ke halaman presensi.
        $tujuan = $user->role === 'admin' ? route('dashboard') : route('presensi.index');

        // Mengarahkan pengguna ke halaman tujuan setelah login berhasil beserta pesan sambutan.
        return redirect()->intended($tujuan)->with('toast', [
            'type' => 'success',
            'message' => "Selamat datang kembali, {$user->nama}!",
        ]);
    }

    // Menangani proses logout dengan menghapus data sesi login dan mengarahkan pengguna kembali ke halaman login.
    public function logout(Request $request): RedirectResponse
    {
        // Menghapus seluruh data sesi dan memperbarui token CSRF agar tidak ada data sesi atau token lama yang tersisa setelah logout.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Mengarahkan pengguna ke halaman login setelah logout dengan menampilkan pesan informasi.
        return redirect()->route('login')->with('toast', [
            'type' => 'info',
            'message' => 'Anda telah keluar dari sistem.',
        ]);
    }
}