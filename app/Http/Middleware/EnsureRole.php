<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Digunakan untuk membatasi akses halaman berdasarkan role akun yang sedang login, dipakai melalui penulisan ->middleware('role:admin,owner') pada route.
class EnsureRole
{
    // Memastikan pengguna sudah login dan memiliki salah satu role yang diizinkan ($roles) sebelum request dilanjutkan.
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // Mengambil data sesi login (auth_user) dari request.
        $user = $request->session()->get('auth_user');

        // Menangani kondisi ketika pengguna belum login atau role-nya tidak termasuk dalam daftar yang diizinkan dengan menampilkan halaman error 403.
        if (! $user || ! in_array($user['role'], $roles, true)) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}