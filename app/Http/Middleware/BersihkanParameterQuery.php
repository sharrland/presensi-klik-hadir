<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Digunakan untuk membuang parameter query yang seharusnya bernilai tunggal tetapi dikirim sebagai array (misalnya ?q[]=x atau ?bulan[]=1).
// Tanpa middleware ini, kode yang memperlakukan nilai tersebut sebagai teks/angka dapat melempar TypeError sehingga muncul halaman error 500 hanya karena URL dimanipulasi;
// parameter yang dibuang diperlakukan seperti tidak dikirim, sehingga halaman memakai nilai bawaannya.
class BersihkanParameterQuery
{
    // Menentukan daftar nama parameter query yang selalu bernilai tunggal di aplikasi ini (pencarian, filter, pengurutan, bulan/tahun, paginasi, dan sejenisnya).
    private const PARAMETER_TUNGGAL = [
        'q', 'status', 'sort', 'dir', 'bulan', 'tahun', 'jenis', 'dari', 'sampai', 'page',
        'page_riwayat', 'page_lembur', 'id_karyawan', 'jabatan', 'shift', 'pola', 'durasi',
    ];

    // Memastikan parameter query bernilai tunggal tidak berbentuk array sebelum request diteruskan ke tahap berikutnya.
    public function handle(Request $request, Closure $next): Response
    {
        // Menghapus setiap parameter tunggal dari query string apabila nilainya berbentuk array.
        foreach (self::PARAMETER_TUNGGAL as $nama) {
            if (is_array($request->query->all()[$nama] ?? null)) {
                $request->query->remove($nama);
            }
        }

        return $next($request);
    }
}