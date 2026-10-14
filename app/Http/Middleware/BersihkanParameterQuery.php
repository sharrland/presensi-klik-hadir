<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Membuang parameter query yang seharusnya berupa nilai tunggal tetapi dikirim sebagai array (mis. ?q[]=x atau ?bulan[]=1).
// Tanpa ini, kode yang memperlakukan nilai tersebut sebagai teks/angka melempar TypeError sehingga halaman error 500 hanya karena
// URL yang dimanipulasi. Parameter yang dibuang diperlakukan sama seperti tidak dikirim (memakai nilai bawaan halaman).
class BersihkanParameterQuery
{
    // Nama parameter query yang selalu bernilai tunggal di aplikasi ini.
    private const PARAMETER_TUNGGAL = [
        'q', 'status', 'sort', 'dir', 'bulan', 'tahun', 'jenis', 'dari', 'sampai', 'page',
        'page_riwayat', 'page_lembur', 'id_karyawan', 'jabatan', 'shift', 'pola', 'durasi',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::PARAMETER_TUNGGAL as $nama) {
            if (is_array($request->query->all()[$nama] ?? null)) {
                $request->query->remove($nama);
            }
        }

        return $next($request);
    }
}