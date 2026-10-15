<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AturanAkun;
use App\Support\SesiPengguna;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

// Digunakan untuk mengelola profil pengguna yang sedang login, meliputi tampilan profil, pembaruan data akun, dan penggantian password.
class ProfilController extends Controller
{
    // Menampilkan halaman profil untuk pengguna yang sedang login.
    public function show(): View
    {
        // Mengambil data user dari sesi login beserta informasi relasi karyawan, jabatan, dan shift.
        $user = User::with('karyawan.jabatan', 'karyawan.shift')
            ->findOrFail(request()->session()->get('auth_user')['id_user']);

        return view('pengaturan.profil', ['user' => $user]);
    }

    // Memperbarui data profil (nama, username, dan email) milik pengguna yang sedang login.
    public function update(Request $request): RedirectResponse
    {
        // Mengambil data user berdasarkan ID pada sesi login.
        $user = User::findOrFail($request->session()->get('auth_user')['id_user']);

        // Memastikan nama, username, dan email valid serta tidak bentrok dengan akun lain sebelum proses penyimpanan.
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'username' => AturanAkun::username($user->id_user),
            'email' => AturanAkun::email($user->id_user),
        ], AturanAkun::pesan());

        // Memperbarui data user berdasarkan hasil validasi.
        $user->update($data);

        // Menyinkronkan nama dan username pada sesi login agar tampilan sistem langsung menyesuaikan data terbaru.
        $request->session()->put('auth_user.nama', $user->nama);
        $request->session()->put('auth_user.username', $user->username);

        // Menampilkan pesan sukses setelah profil berhasil diperbarui.
        Toast::success('Profil berhasil diperbarui.');

        return back();
    }

    // Memperbarui password pengguna yang sedang login setelah memverifikasi password saat ini.
    public function updatePassword(Request $request): RedirectResponse
    {
        // Mengambil data user berdasarkan ID pada sesi login.
        $user = User::findOrFail($request->session()->get('auth_user')['id_user']);

        // Memastikan password saat ini diisi serta password baru memenuhi aturan panjang, konfirmasi, dan berbeda dari password saat ini.
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'different:current_password'],
        ], [
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
        ]);

        // Menangani kondisi ketika password saat ini yang dimasukkan tidak sesuai, lalu menampilkan pesan error.
        if (! Hash::check($data['current_password'], $user->password)) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Password saat ini yang Anda masukkan salah.',
            ]);
        }

        // Menyimpan password baru dalam bentuk hash ke dalam tabel user.
        $user->password = Hash::make($data['password']);
        $user->save();

        // Memperbarui tanda password pada sesi ini agar sesi tetap berlaku, sedangkan sesi lain milik akun yang sama otomatis tidak berlaku.
        // ID sesi juga diperbarui untuk keamanan.
        $request->session()->put('auth_user.pw_sig', SesiPengguna::tanda($user));
        $request->session()->regenerate();

        // Menampilkan pesan sukses setelah password berhasil diperbarui.
        Toast::success('Password berhasil diperbarui.');

        return back();
    }
}