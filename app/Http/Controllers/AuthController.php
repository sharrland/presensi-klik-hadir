<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\SesiPengguna;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

// Digunakan untuk menangani proses autentikasi pengguna, meliputi tampilan login, verifikasi kredensial, dan logout dari sistem.
class AuthController extends Controller
{
    // Menampilkan halaman form login.
    public function showLogin(): View
    {
        return view('auth.login');
    }

    // Menangani proses login dengan memvalidasi kredensial, memeriksa status akun, dan mengarahkan pengguna sesuai role setelah berhasil masuk.
    public function login(Request $request): RedirectResponse
    {
        // Memastikan username/email dan password sudah diisi. Login SENGAJA tidak menerapkan panjang minimal password: aturan minimal
        // (8 karakter) hanya berlaku saat password dibuat/diganti, sehingga akun lama dengan password lebih pendek tetap bisa masuk
        // (dan dibatasi hanya oleh batas maksimal 72 karakter, batas efektif enkripsi bcrypt).
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        // Mengambil data user berdasarkan username lebih dulu, lalu email bila username tidak ada. Pencarian dua tahap ini
        // membuat hasilnya pasti (username diprioritaskan) walau pada data lama ada username yang sama dengan email akun lain -
        // sebelumnya 'username = X OR email = X' + first() memilih salah satu baris secara tidak tentu.
        $user = User::where('username', $credentials['username'])->first()
            ?? User::where('email', $credentials['username'])->first();

        // Menangani kondisi ketika akun tidak ditemukan atau password yang diinput tidak cocok.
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

        // Menyimpan data sesi login pengguna setelah kredensial dinyatakan valid.
        $request->session()->regenerate();
        $request->session()->put('auth_user', [
            'id_user' => $user->id_user,
            'nama' => $user->nama,
            'username' => $user->username,
            'role' => $user->role,
            // Tanda password: bila password akun diganti, sesi lain milik akun ini otomatis tidak berlaku (lihat EnsureAuthenticated).
            'pw_sig' => SesiPengguna::tanda($user),
        ]);

        // Menentukan halaman tujuan redirect berdasarkan role akun: admin diarahkan ke dashboard, karyawan diarahkan ke halaman presensi.
        $tujuan = $user->role === 'admin' ? route('dashboard') : route('presensi.index');

        // Mengarahkan pengguna ke halaman tujuan beserta pesan sambutan setelah login berhasil.
        return redirect()->intended($tujuan)->with('toast', [
            'type' => 'success',
            'message' => "Selamat datang kembali, {$user->nama}!",
        ]);
    }

    // Menangani proses logout dengan menghapus data sesi login dan mengarahkan pengguna kembali ke halaman login.
    public function logout(Request $request): RedirectResponse
    {
        // Memakai invalidate() (menghapus SELURUH data sesi, bukan hanya kunci 'auth_user') + regenerateToken()
        // (token CSRF ikut diperbarui) alih-alih sekadar forget()+regenerate() - SEBELUMNYA data sesi lain di
        // luar 'auth_user' (mis. nilai sementara apa pun yang sempat tersimpan) berpotensi bertahan melewati
        // proses logout, dan token CSRF lama masih tetap valid (perbaikan bug, konsisten dengan temuan
        // pengujian mengenai proses logout yang tidak benar-benar membersihkan sesi).
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('toast', [
            'type' => 'info',
            'message' => 'Anda telah keluar dari sistem.',
        ]);
    }
}