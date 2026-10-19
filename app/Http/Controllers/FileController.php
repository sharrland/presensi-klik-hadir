<?php

namespace App\Http\Controllers;

use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

// Digunakan untuk menyajikan file privat (bukti izin, foto presensi, dan foto wajah karyawan) kepada pengguna yang berhak mengaksesnya.
class FileController extends Controller
{
    // Menampilkan bukti izin secara langsung pada browser berdasarkan urutan lampiran.
    public function bukti(Izin $izin, int $urutan = 0): BinaryFileResponse
    {
        return $this->serveBukti($izin, $urutan, unduh: false);
    }

    // Menyediakan unduhan bukti izin berdasarkan urutan lampiran.
    public function buktiUnduh(Izin $izin, int $urutan = 0): BinaryFileResponse
    {
        return $this->serveBukti($izin, $urutan, unduh: true);
    }

    // Menyajikan file bukti izin sebagai tampilan langsung atau unduhan setelah memastikan pengguna berhak mengaksesnya.
    private function serveBukti(Izin $izin, int $urutan, bool $unduh): BinaryFileResponse
    {
        // Membatasi akses bukti izin hanya untuk admin atau karyawan pemilik izin.
        $this->authorizeIzin($izin);

        // Mengambil data lampiran bukti izin berdasarkan urutan, dan menampilkan halaman 404 jika lampiran tidak ada.
        $bukti = $izin->daftarBukti()[$urutan] ?? null;
        abort_unless($bukti, 404);

        // Menentukan lokasi penyimpanan file: storage privat terlebih dahulu, lalu storage publik untuk data lama.
        $disk = Storage::disk('presensi_private')->exists($bukti['path']) ? 'presensi_private' : 'public';

        // Memastikan file benar-benar tersedia di storage sebelum disajikan.
        abort_unless(Storage::disk($disk)->exists($bukti['path']), 404);

        // Mengambil lokasi file sebenarnya pada server beserta nama file asli bukti.
        /** @var \Illuminate\Filesystem\FilesystemAdapter $diskBukti */
        $diskBukti = Storage::disk($disk);
        $pathAsli = $diskBukti->path($bukti['path']);
        $namaFile = $bukti['nama'];

        // Menentukan header anti-cache agar browser selalu mengambil file terbaru dari server, karena URL bukti berbasis urutan lampiran sehingga isi gambar pada urutan yang sama dapat berubah setelah pengajuan diedit.
        $headerCache = ['Cache-Control' => 'no-store, no-cache, must-revalidate'];

        // Mengirim file sebagai unduhan atau tampilan langsung (inline) sesuai pilihan pengguna, tanpa menyimpan salinan lama pada cache browser.
        return $unduh
            ? response()->download($pathAsli, $namaFile, $headerCache)
            : response()->file($pathAsli, $headerCache + [
                'Content-Disposition' => 'inline; filename="' . addslashes($namaFile) . '"',
            ]);
    }

    // Menampilkan foto presensi masuk atau pulang untuk admin atau karyawan pemilik presensi.
    public function fotoPresensi(Presensi $presensi, string $tipe): BinaryFileResponse|Response
    {
        // Membatasi akses foto presensi hanya untuk admin atau karyawan pemilik presensi.
        $this->authorizePresensi($presensi);

        // Menentukan foto yang diminta (masuk atau pulang) berdasarkan parameter tipe, dan menampilkan halaman 404 jika foto belum ada.
        $path = $tipe === 'masuk' ? $presensi->foto_masuk : $presensi->foto_pulang;

        abort_unless($path, 404);

        // Menentukan lokasi penyimpanan foto: storage privat terlebih dahulu, lalu storage publik untuk data lama.
        $disk = Storage::disk('presensi_private')->exists($path) ? 'presensi_private' : 'public';

        // Menangani kondisi ketika file foto tidak ditemukan di storage dengan mencatat peringatan dan menampilkan gambar pengganti.
        if (! Storage::disk($disk)->exists($path)) {
            Log::warning('File foto presensi tidak ditemukan di storage.', ['id_presensi' => $presensi->id_presensi, 'tipe' => $tipe, 'path' => $path]);

            return $this->gambarFotoTidakTersedia();
        }

        // Mengirim file foto presensi sebagai respons gambar.
        /** @var \Illuminate\Filesystem\FilesystemAdapter $diskFoto */
        $diskFoto = Storage::disk($disk);

        return response()->file($diskFoto->path($path));
    }


    // Menampilkan foto wajah referensi karyawan khusus untuk admin atau karyawan yang bersangkutan.
    public function fotoKaryawan(Karyawan $karyawan): BinaryFileResponse
    {
        // Membatasi akses foto wajah hanya untuk admin atau pemilik foto tersebut.
        $role = session('auth_user')['role'];
        abort_unless($role === 'admin' || (int) $karyawan->id_karyawan === (int) $this->currentKaryawanId(), 403);

        // Memastikan foto wajah tersedia pada storage privat, dan menampilkan halaman 404 jika tidak ada.
        $path = $karyawan->foto_wajah;
        abort_unless($path && Storage::disk('presensi_private')->exists($path), 404);

        // Mengirim file foto wajah dengan cache privat selama 5 menit.
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk('presensi_private');

        return response()->file($disk->path($path), ['Cache-Control' => 'private, max-age=300']);
    }

    // Membuat gambar SVG pengganti yang ditampilkan ketika foto presensi tidak tersedia.
    private function gambarFotoTidakTersedia(): Response
    {
        // Menyusun gambar SVG berisi ikon kamera tercoret dan teks keterangan foto tidak tersedia.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 320" width="320" height="320">'
            . '<rect width="320" height="320" fill="#eceff1"/>'
            . '<g fill="none" stroke="#90a4ae" stroke-width="10" stroke-linecap="round" stroke-linejoin="round">'
            . '<path d="M98 132h26l12-20h48l12 20h26a14 14 0 0 1 14 14v70a14 14 0 0 1-14 14H98a14 14 0 0 1-14-14v-70a14 14 0 0 1 14-14z"/>'
            . '<circle cx="160" cy="180" r="28"/>'
            . '<path d="M72 92l176 176"/></g>'
            . '<text x="160" y="284" text-anchor="middle" font-family="Arial, sans-serif" font-size="22" fill="#607d8b">Foto tidak tersedia</text>'
            . '</svg>';

        // Mengembalikan gambar SVG tanpa cache agar foto asli tetap dapat tampil jika file sudah tersedia kembali.
        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store']);
    }

    // Memastikan pengguna berhak melihat bukti izin berdasarkan role dan kepemilikan data izin.
    private function authorizeIzin(Izin $izin): void
    {
        // Mengambil role pengguna dari sesi login.
        $role = session('auth_user')['role'];

        // Menolak akses (403) apabila pengguna tidak berhak melihat bukti izin tersebut.
        abort_unless(\App\Support\Akses::bolehLihatIzin($role, $role === 'admin' ? null : $this->currentKaryawanId(), $izin), 403);
    }

    // Memastikan pengguna berhak melihat foto presensi berdasarkan role dan kepemilikan data presensi.
    private function authorizePresensi(Presensi $presensi): void
    {
        // Mengambil role pengguna dari sesi login.
        $role = session('auth_user')['role'];

        // Menolak akses (403) apabila pengguna tidak berhak melihat foto presensi tersebut.
        abort_unless(\App\Support\Akses::bolehLihatPresensi($role, $role === 'admin' ? null : $this->currentKaryawanId(), $presensi), 403);
    }

    // Mengambil ID karyawan milik pengguna yang sedang login berdasarkan ID user pada sesi.
    private function currentKaryawanId(): int
    {
        return Karyawan::where('id_user', session('auth_user')['id_user'])->value('id_karyawan');
    }
}