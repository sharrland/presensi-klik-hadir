<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Digunakan untuk mengarahkan pengguna yang sudah login menjauh dari halaman tamu (login) ke halaman utama sesuai role-nya, memakai sesi ringan (session auth_user) yang sama dengan EnsureAuthenticated.
// Sebelumnya middleware ini memeriksa guard bawaan Laravel (Auth::guard) yang tidak dipakai aplikasi ini sehingga selalu dianggap belum login, dan tujuannya (RouteServiceProvider::HOME = /home) juga tidak memiliki route.
class RedirectIfAuthenticated
{
    // Memastikan pengguna belum login sebelum halaman tamu ditampilkan; jika sudah login, pengguna diarahkan ke halaman utama sehingga tombol Back dari dashboard/presensi tidak kembali ke form login.
    public function handle(Request $request, Closure $next): Response
    {
        // Mengambil data sesi login (auth_user) dari request.
        $authUser = $request->session()->get('auth_user');

        // Menangani kondisi ketika sesi login masih ada dengan mengarahkan pengguna ke halaman utama sesuai role: admin ke dashboard, karyawan ke halaman presensi.
        // Validitas akun (status aktif, perubahan password) tetap diperiksa oleh EnsureAuthenticated pada halaman tujuan, sehingga sesi yang sudah tidak valid akan dibersihkan di sana dan pengguna kembali ke login tanpa perulangan pengalihan.
        if ($authUser) {
            $tujuan = ($authUser['role'] ?? null) === 'admin' ? route('dashboard') : route('presensi.index');

            return redirect($tujuan);
        }

        // Melanjutkan request ke halaman tamu ketika pengguna belum login.
        return $next($request);
    }
}