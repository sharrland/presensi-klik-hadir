<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Digunakan untuk membatasi akses halaman hanya untuk pengguna yang sudah login, 
// menggunakan sesi ringan (session('auth_user')) alih-alih Auth facade bawaan Laravel 
// agar alur autentikasi tetap sederhana untuk aplikasi ini.
class EnsureAuthenticated
{
    // Memastikan pengguna sudah login dan akunnya masih aktif sebelum melanjutkan request, 
    // sekaligus menyelaraskan data sesi dengan data terbaru di database.
    public function handle(Request $request, Closure $next): Response
    {
        $authUser = $request->session()->get('auth_user');

        // Mengarahkan pengguna ke halaman login apabila belum ada data sesi login.
        if (! $authUser) {
            return redirect()->route('login')->with('toast', [
                'type' => 'error',
                'message' => 'Silakan login terlebih dahulu.',
            ]);
        }

        // Mengambil data user terbaru dari database untuk memastikan perubahan status/role oleh admin langsung berlaku pada sesi yang sedang berjalan.
        $user = User::find($authUser['id_user']);

        // Menangani kondisi ketika akun tidak ditemukan atau berstatus tidak aktif, dengan menghapus sesi dan mengarahkan kembali ke halaman login.
        if (! $user || $user->status !== 'aktif') {
            $request->session()->forget('auth_user');
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('toast', [
                'type' => 'error',
                'message' => 'Sesi Anda telah berakhir karena akun tidak aktif atau tidak ditemukan. Silakan login kembali.',
            ]);
        }

        // Memperbarui data sesi apabila nama, username, atau role di database sudah berubah, agar tidak ada data basi yang dipakai middleware role atau tampilan.
        if ($authUser['nama'] !== $user->nama
            || $authUser['username'] !== $user->username
            || $authUser['role'] !== $user->role
        ) {
            $request->session()->put('auth_user', [
                'id_user' => $user->id_user,
                'nama' => $user->nama,
                'username' => $user->username,
                'role' => $user->role,
            ]);
        }

        return $next($request);
    }
}