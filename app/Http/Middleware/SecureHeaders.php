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

        // CSP longgar (bukan strict) karena aplikasi memuat beberapa script/style/embed pihak ketiga:
        // - Tailwind Play CDN & SweetAlert2: https://cdn.tailwindcss.com, https://cdn.jsdelivr.net
        // - Leaflet (peta radius lokasi di halaman Pengaturan): https://unpkg.com - termasuk gambar ikon
        //   marker (marker-icon.png, marker-icon-2x.png, marker-shadow.png) yang di-set eksplisit dari
        //   unpkg.com di public/assets/js/presensi.js (pengaturanLokasi.setupPeta()), sehingga domain ini
        //   WAJIB ada di img-src juga, bukan hanya di script-src/style-src - kalau tidak, ikon marker akan
        //   diblokir CSP dan tampil sebagai gambar rusak/patah di peta meski tile peta tetap normal.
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
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://unpkg.com; ".
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://unpkg.com; ".
            "font-src 'self' https://fonts.gstatic.com; ".
            "img-src 'self' data: https://*.tile.openstreetmap.org https://unpkg.com; ".
            "frame-src 'self' https://www.google.com; ".
            "connect-src 'self'"
        );

        return $response;
    }
}