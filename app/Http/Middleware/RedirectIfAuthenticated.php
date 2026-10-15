<?php

namespace App\Http\Middleware;

use App\Providers\RouteServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// Digunakan untuk mengarahkan pengguna yang sudah terautentikasi (melalui guard bawaan Laravel) menjauh dari halaman tamu ke halaman utama (RouteServiceProvider::HOME).
class RedirectIfAuthenticated
{
    /**
     * Memastikan pengguna belum terautentikasi pada guard yang ditentukan sebelum request dilanjutkan; jika sudah, pengguna diarahkan ke halaman utama.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        // Menentukan guard yang diperiksa, yaitu guard bawaan (null) apabila tidak ada guard yang diberikan.
        $guards = empty($guards) ? [null] : $guards;

        // Mengarahkan pengguna ke halaman utama apabila salah satu guard menyatakan pengguna sudah login.
        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                return redirect(RouteServiceProvider::HOME);
            }
        }

        return $next($request);
    }
}