<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\SesiPengguna;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Digunakan untuk membatasi akses halaman hanya untuk pengguna yang sudah login, memakai sesi ringan (session auth_user) sebagai pengganti Auth facade bawaan Laravel
// agar alur autentikasi tetap sederhana untuk aplikasi ini.
class EnsureAuthenticated
{
    // Memastikan pengguna sudah login dan akunnya masih aktif sebelum request dilanjutkan, sekaligus menyelaraskan data sesi dengan data terbaru di database.
    public function handle(Request $request, Closure $next): Response
    {
        // Mengambil data sesi login (auth_user) dari request.
        $authUser = $request->session()->get('auth_user');

        // Mengarahkan pengguna ke halaman login beserta pesan toast error ketika belum ada data sesi login.
        if (! $authUser) {
            return redirect()->route('login')->with('toast', [
                'type' => 'error',
                'message' => 'Silakan login terlebih dahulu.',
            ]);
        }

        // Mengambil data user terbaru dari database agar perubahan status atau role oleh admin langsung berlaku pada sesi yang sedang berjalan.
        $user = User::find($authUser['id_user']);

        // Menangani kondisi ketika akun tidak ditemukan atau tidak berstatus aktif dengan menghapus sesi dan token CSRF, lalu mengarahkan pengguna ke halaman login.
        if (! $user || $user->status !== 'aktif') {
            $request->session()->forget('auth_user');
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('toast', [
                'type' => 'error',
                'message' => 'Sesi Anda telah berakhir karena akun tidak aktif atau tidak ditemukan. Silakan login kembali.',
            ]);
        }

        // Menghitung tanda password saat ini dari data user (lihat SesiPengguna::tanda()) untuk mendeteksi perubahan password sejak sesi dibuat.
        $tandaSaatIni = SesiPengguna::tanda($user);
        // Menangani kondisi ketika password akun sudah diganti sejak sesi dibuat (misalnya dari perangkat lain atau direset admin) dengan mengakhiri sesi dan mengarahkan pengguna ke halaman login;
        // sesi lama yang dibuat tanpa tanda tidak dikeluarkan, melainkan diberi tanda pada pembaruan sesi di bawah.
        if (isset($authUser['pw_sig']) && ! hash_equals($authUser['pw_sig'], $tandaSaatIni)) {
            $request->session()->forget('auth_user');
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('toast', [
                'type' => 'error',
                'message' => 'Password akun ini telah diubah. Silakan login kembali dengan password yang baru.',
            ]);
        }

        // Memperbarui data sesi apabila tanda password, nama, username, atau role di database sudah berubah, agar tidak ada data usang yang dipakai middleware role atau tampilan.
        if (($authUser['pw_sig'] ?? null) !== $tandaSaatIni
            || $authUser['nama'] !== $user->nama
            || $authUser['username'] !== $user->username
            || $authUser['role'] !== $user->role
        ) {
            $request->session()->put('auth_user', [
                'id_user' => $user->id_user,
                'nama' => $user->nama,
                'username' => $user->username,
                'role' => $user->role,
                'pw_sig' => $tandaSaatIni,
            ]);
        }

        // Melanjutkan request ke tahap berikutnya setelah seluruh pemeriksaan sesi terpenuhi.
        return $next($request);
    }
}