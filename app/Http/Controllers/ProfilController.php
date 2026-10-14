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

// Digunakan untuk mengelola halaman Profil akun pengguna yang sedang login, meliputi tampilan data diri, pembaruan profil, dan pembaruan password.
class ProfilController extends Controller
{
    // Menampilkan halaman profil beserta data karyawan, jabatan, dan shift milik akun yang sedang login.
    public function show(): View
    {
        $user = User::with('karyawan.jabatan', 'karyawan.shift')
            ->findOrFail(request()->session()->get('auth_user')['id_user']);

        return view('pengaturan.profil', ['user' => $user]);
    }

    // Menangani proses pembaruan data profil (nama, username, email) akun yang sedang login, sekaligus menyinkronkan data sesi.
    public function update(Request $request): RedirectResponse
    {
        $user = User::findOrFail($request->session()->get('auth_user')['id_user']);

        // Memastikan nama, username, dan email valid, serta username dan email tidak dipakai akun lain.
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'username' => AturanAkun::username($user->id_user),
            'email' => AturanAkun::email($user->id_user),
        ], AturanAkun::pesan());

        // Memperbarui data profil akun dengan data yang sudah divalidasi.
        $user->update($data);

        // Memperbarui nama dan username pada data sesi agar tampilan langsung mengikuti data terbaru tanpa perlu login ulang.
        $request->session()->put('auth_user.nama', $user->nama);
        $request->session()->put('auth_user.username', $user->username);

        // Menampilkan pesan sukses setelah profil berhasil diperbarui.
        Toast::success('Profil berhasil diperbarui.');

        return back();
    }

    // Menangani proses pembaruan password akun yang sedang login, dengan memverifikasi password saat ini terlebih dahulu.
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = User::findOrFail($request->session()->get('auth_user')['id_user']);

        // Memastikan password saat ini diisi dan password baru memenuhi panjang minimal 6 dan maksimal 72 karakter (batas efektif enkripsi bcrypt), serta sudah dikonfirmasi.
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            // Password baru wajib berbeda dari password saat ini.
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', 'different:current_password'],
        ], [
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
        ]);

        // Menangani kondisi ketika password saat ini yang diinput tidak cocok dengan password tersimpan.
        if (! Hash::check($data['current_password'], $user->password)) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Password saat ini yang Anda masukkan salah.',
            ]);
        }

        // Menyimpan password baru dalam bentuk terenkripsi.
        $user->password = Hash::make($data['password']);
        $user->save();

        // Memperbarui tanda password pada sesi ini (sesi lain milik akun yang sama otomatis berakhir) dan mengganti ID sesi.
        $request->session()->put('auth_user.pw_sig', SesiPengguna::tanda($user));
        $request->session()->regenerate();

        // Menampilkan pesan sukses setelah password berhasil diperbarui.
        Toast::success('Password berhasil diperbarui.');

        return back();
    }
}