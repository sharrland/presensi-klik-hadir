<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Digunakan untuk menyisipkan header keamanan dasar pada response sebagai lapisan pertahanan tambahan terhadap MIME-sniffing (misalnya file yang lolos validasi tipe dieksekusi browser sebagai HTML/skrip)
// dan clickjacking pada form Setujui/Tolak Izin serta Koreksi Presensi.
// Melengkapi validasi tipe file foto (Temuan #7 pada laporan audit keamanan Klik Hadir), bukan sebagai pengganti validasi tersebut.
class SecureHeaders
{
    // Menjalankan request terlebih dahulu, lalu menambahkan header keamanan pada response yang dihasilkan.
    public function handle(Request $request, Closure $next): Response
    {
        // Mengambil response dari tahap berikutnya agar header dapat ditambahkan setelah response dibuat.
        $response = $next($request);

        // Menetapkan header dasar: mencegah MIME-sniffing (nosniff), membatasi penyematan halaman dalam frame hanya dari origin yang sama (SAMEORIGIN), dan mengatur pengiriman referrer (strict-origin-when-cross-origin).
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Menetapkan Content-Security-Policy yang hanya mengizinkan sumber dari origin sendiri; seluruh script (Tailwind, SweetAlert2, Chart.js, Leaflet, Alpine, face-api) disajikan lokal dari public/assets.
        // Sumber luar yang masih diizinkan: Google Fonts (fonts.googleapis.com dan fonts.gstatic.com), tile peta OpenStreetMap untuk Leaflet, dan embed Google Maps pada halaman Detail Presensi.
        // Menambahkan 'unsafe-inline' dan 'unsafe-eval' pada script-src karena Alpine.js mengevaluasi ekspresi (x-data, x-show, @click, dan sejenisnya) dengan new Function() dan view masih memakai script inline;
        // tanpa 'unsafe-eval', Alpine tetap termuat tetapi seluruh interaktivitasnya gagal dieksekusi di semua halaman.
        // Setiap CDN atau domain baru yang ditambahkan pada Blade wajib ditambahkan juga ke daftar ini, atau fitur terkait akan gagal dimuat browser tanpa pesan error yang jelas; uji terlebih dahulu di lingkungan lokal/staging.
        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; ".
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'; ".
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; ".
            "font-src 'self' https://fonts.gstatic.com; ".
            "img-src 'self' data: https://*.tile.openstreetmap.org; ".
            "frame-src 'self' https://www.google.com; ".
            "connect-src 'self'"
        );

        // Membatasi izin perangkat: kamera dan geolokasi hanya untuk halaman sendiri (dibutuhkan presensi), sedangkan mikrofon dimatikan.
        $response->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');

        // Mengirim header HSTS (Strict-Transport-Security) hanya pada koneksi HTTPS, karena pada HTTP lokal header ini diabaikan browser.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Menentukan jenis konten response untuk membedakan halaman HTML dari berkas gambar/unduhan.
        $tipe = (string) $response->headers->get('Content-Type');
        // Melarang penyimpanan cache browser untuk halaman HTML setelah login karena berisi data pribadi, agar tombol Back setelah logout tidak menampilkan halaman lama;
        // berkas gambar/unduhan (foto presensi, bukti) tidak ikut dibatasi agar tetap boleh di-cache.
        if ($request->hasSession() && $request->session()->has('auth_user') && str_starts_with($tipe, 'text/html')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}