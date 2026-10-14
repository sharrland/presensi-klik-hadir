<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Menyisipkan header keamanan dasar pada setiap response HTML, sebagai lapisan pertahanan tambahan
// terhadap MIME-sniffing (mis. file yang lolos validasi tipe dieksekusi browser sebagai HTML/skrip)
// dan clickjacking pada form Setujui/Tolak Izin serta Koreksi Presensi. Pelengkap Temuan #7 (validasi
// tipe file foto) pada laporan audit keamanan Klik Hadir - bukan pengganti validasi tipe file itu sendiri.
class SecureHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // CSP: seluruh script (Tailwind hasil build, SweetAlert2, Chart.js, Leaflet beserta ikon markernya, Alpine, face-api) kini
        // disajikan LOKAL dari public/assets, sehingga tidak ada lagi domain CDN pihak ketiga di script-src/style-src/img-src.
        // 'unsafe-inline' dan 'unsafe-eval' masih dibutuhkan oleh Alpine.js (build standar mengevaluasi ekspresi x-data/x-on) dan
        // script inline pada view; menghapusnya butuh build Alpine CSP dan memindahkan seluruh script inline (perubahan besar).
        // Yang masih berasal dari luar:
        // - Google Fonts: https://fonts.googleapis.com, https://fonts.gstatic.com
        // - Tile peta OpenStreetMap (dipakai Leaflet): https://*.tile.openstreetmap.org
        // - Embed peta Google Maps (iframe di halaman Detail Presensi, resources/views/presensi/riwayat-detail.blade.php): https://www.google.com
        // Daftar ini dikonfirmasi dari isi resources/views/layouts/app.blade.php, pengaturan/edit.blade.php,
        // dan presensi/riwayat-detail.blade.php saat perbaikan ini dibuat - JIKA ada CDN/domain baru
        // ditambahkan ke Blade di kemudian hari, WAJIB ditambahkan juga ke sini, atau fitur terkait akan
        // diam-diam gagal dimuat browser tanpa pesan error yang jelas ke pengguna. Sarankan uji dulu di
        // environment lokal/staging sebelum ke produksi.
        // 'unsafe-eval' pada script-src WAJIB ada selama aplikasi memakai Alpine.js (baik dari CDN
        // maupun disajikan lokal via public/assets/js/alpinejs.min.js - lihat resources/views/layouts/
        // app.blade.php & guest.blade.php): Alpine memakai new Function() di baliknya untuk mengevaluasi
        // SETIAP ekspresi x-data/x-show/x-if/@click/:class dsb di seluruh halaman, dan browser
        // memperlakukan itu setara eval(). Tanpa 'unsafe-eval', Alpine tetap berhasil DIMUAT (tidak ada
        // error network/404) tapi GAGAL TOTAL saat mengeksekusi - browser melempar "Uncaught EvalError:
        // ... violates ... 'unsafe-eval' is not an allowed source of script" di Console untuk setiap
        // directive Alpine yang dievaluasi, membuat SELURUH interaktivitas berbasis Alpine di semua
        // halaman mati tanpa gejala lain yang jelas (bukan 404, bukan syntax error) - persis kegagalan
        // yang sempat terjadi sebelum baris 'unsafe-eval' ini ditambahkan (lihat laporan pengujian).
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

        // Membatasi izin perangkat: kamera dan geolokasi hanya untuk halaman ini sendiri (dibutuhkan presensi), mikrofon dimatikan.
        $response->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');

        // HSTS hanya dikirim pada koneksi HTTPS (pada HTTP lokal header ini diabaikan browser dan tidak berguna).
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Halaman setelah login berisi data pribadi: dilarang disimpan di cache browser sehingga tombol Back setelah logout tidak
        // menampilkan halaman lama. Berkas gambar/unduhan (foto presensi, bukti) tidak ikut agar tetap boleh di-cache.
        $tipe = (string) $response->headers->get('Content-Type');
        if ($request->hasSession() && $request->session()->has('auth_user') && str_starts_with($tipe, 'text/html')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}