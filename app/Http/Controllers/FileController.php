<?php

namespace App\Http\Controllers;

use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

// Digunakan untuk menyajikan file lampiran (bukti izin dan foto presensi masuk/pulang) langsung melalui aplikasi, agar tampilan tetap berfungsi walau symlink storage tidak tersedia di server, dengan hak akses dibatasi sesuai role pengguna.
class FileController extends Controller
{
    // Menampilkan bukti izin langsung di dalam halaman (inline), dipakai untuk pratinjau gambar/PDF pada modal.
    public function bukti(Izin $izin, int $urutan = 0): BinaryFileResponse
    {
        return $this->serveBukti($izin, $urutan, unduh: false);
    }

    // Menyediakan unduhan bukti izin sebagai file lampiran, menggunakan nama file asli seperti yang dilampirkan karyawan.
    public function buktiUnduh(Izin $izin, int $urutan = 0): BinaryFileResponse
    {
        return $this->serveBukti($izin, $urutan, unduh: true);
    }

    // Menyajikan file bukti izin sebagai tampilan inline atau unduhan, setelah memastikan hak akses dan keberadaan filenya.
    private function serveBukti(Izin $izin, int $urutan, bool $unduh): BinaryFileResponse
    {
        // Membatasi akses bukti izin hanya untuk admin atau karyawan pemilik pengajuan tsb.
        $this->authorizeIzin($izin);

        // Memastikan pengajuan ini benar-benar memiliki lampiran sebelum menyentuh Storage sama sekali -
        // Storage::exists() men-throw TypeError (bukan mengembalikan false) ketika diberi path null, sehingga
        // TANPA pengecekan ini di awal, membuka URL bukti untuk pengajuan yang tidak melampirkan apa pun
        // menghasilkan HTTP 500 alih-alih 404 yang seharusnya (perbaikan bug, lihat temuan pengujian mengenai
        // FileController::serveBukti()).
        // Satu pengajuan boleh memiliki hingga 3 bukti: $urutan (mulai 0) menentukan bukti mana yang disajikan,
        // dan 404 bila urutan tsb tidak ada.
        $bukti = $izin->daftarBukti()[$urutan] ?? null;
        abort_unless($bukti, 404);

        // Menentukan disk tempat file bukti tersimpan. File baru disimpan di disk 'presensi_private'
        // (di luar storage/app/public, sehingga tidak pernah ter-expose lewat symlink public/storage).
        // Fallback ke disk 'public' hanya untuk file LAMA yang sempat tersimpan di sana sebelum
        // perbaikan ini diterapkan - hapus fallback ini setelah semua file lama dipindahkan (lihat
        // catatan migrasi data di akhir file ini).
        $disk = Storage::disk('presensi_private')->exists($bukti['path']) ? 'presensi_private' : 'public';

        // Memastikan file bukti benar-benar tersedia di storage sebelum disajikan.
        abort_unless(Storage::disk($disk)->exists($bukti['path']), 404);

        // Storage::disk() bertipe kembalian Filesystem (kontrak) yang tidak mendeklarasikan path(); implementasi aslinya
        // (FilesystemAdapter) memilikinya, sehingga anotasi tipe ini hanya untuk menghilangkan peringatan IDE (P1013).
        /** @var \Illuminate\Filesystem\FilesystemAdapter $diskBukti */
        $diskBukti = Storage::disk($disk);
        $pathAsli = $diskBukti->path($bukti['path']);
        $namaFile = $bukti['nama'];

        // Menentukan cara penyajian file: diunduh sebagai attachment atau ditampilkan inline di dalam halaman.
        return $unduh
            ? response()->download($pathAsli, $namaFile)
            : response()->file($pathAsli, [
                'Content-Disposition' => 'inline; filename="' . addslashes($namaFile) . '"',
            ]);
    }

    // Menampilkan foto presensi masuk/pulang langsung di dalam halaman (inline), dengan $tipe dibatasi ke 'masuk' atau 'pulang'.
    public function fotoPresensi(Presensi $presensi, string $tipe): BinaryFileResponse|Response
    {
        // Membatasi akses foto presensi hanya untuk admin atau karyawan pemilik baris presensi tsb.
        $this->authorizePresensi($presensi);

        $path = $tipe === 'masuk' ? $presensi->foto_masuk : $presensi->foto_pulang;

        // Memastikan baris presensi ini memang memiliki path foto sebelum menyentuh storage.
        abort_unless($path, 404);

        // Fallback disk 'public' hanya untuk foto LAMA yang sempat tersimpan di sana sebelum perbaikan
        // disk privat ini diterapkan — lihat catatan migrasi data di akhir file ini.
        $disk = Storage::disk('presensi_private')->exists($path) ? 'presensi_private' : 'public';

        // Menangani kondisi ketika path foto masih tercatat di database tetapi file-nya sudah tidak ada di storage:
        // menampilkan gambar pengganti "Foto tidak tersedia" (bukan ikon gambar rusak) dan mencatat peringatan ke log.
        if (! Storage::disk($disk)->exists($path)) {
            Log::warning('File foto presensi tidak ditemukan di storage.', ['id_presensi' => $presensi->id_presensi, 'tipe' => $tipe, 'path' => $path]);

            return $this->gambarFotoTidakTersedia();
        }

        // Anotasi tipe agar path() dikenali IDE (P1013); implementasi aslinya FilesystemAdapter.
        /** @var \Illuminate\Filesystem\FilesystemAdapter $diskFoto */
        $diskFoto = Storage::disk($disk);

        return response()->file($diskFoto->path($path));
    }

    // ------------------------------------------------------------------------------------------------
    // CATATAN MIGRASI DATA (perlu dijalankan sekali secara manual setelah perbaikan disk privat ini
    // di-deploy, TIDAK otomatis dijalankan oleh kode ini): pindahkan file lama dari disk 'public' ke
    // 'presensi_private' agar fallback di atas bisa dihapus. Contoh perintah via Tinker/artisan command:
    //
    //   foreach (['presensi/masuk', 'presensi/pulang', 'izin/bukti'] as $folder) {
    //       foreach (Storage::disk('public')->allFiles($folder) as $file) {
    //           Storage::disk('presensi_private')->put($file, Storage::disk('public')->get($file));
    //       }
    //   }
    //
    // Setelah dipastikan semua foto/bukti lama masih bisa dibuka lewat FileController dari disk baru,
    // hapus folder 'presensi', 'izin' di storage/app/public/ dan hapus baris fallback di atas.
    // ------------------------------------------------------------------------------------------------

    // Membatasi akses bukti izin: admin boleh mengakses semua, karyawan hanya boleh mengakses pengajuan izin miliknya sendiri.
    // Logika kepemilikan disentralisasi lewat App\Support\Akses, dipakai bersama oleh IzinController (lihat perbaikan I11 pada laporan pengujian).
    // Menyajikan foto referensi karyawan (dipakai untuk Face Recognition dan ikon profil). Admin boleh melihat foto semua
    // karyawan, sedangkan karyawan hanya boleh melihat fotonya sendiri.
    public function fotoKaryawan(Karyawan $karyawan): BinaryFileResponse
    {
        $role = session('auth_user')['role'];
        abort_unless($role === 'admin' || (int) $karyawan->id_karyawan === (int) $this->currentKaryawanId(), 403);

        $path = $karyawan->foto_wajah;
        abort_unless($path && Storage::disk('presensi_private')->exists($path), 404);

        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk('presensi_private');

        return response()->file($disk->path($path), ['Cache-Control' => 'private, max-age=300']);
    }

    // Menyusun gambar pengganti (SVG statis) bertuliskan "Foto tidak tersedia", ditampilkan ketika file foto presensi tidak ditemukan di storage agar halaman tidak menampilkan ikon gambar rusak. Tidak di-cache agar foto yang kemudian dipulihkan langsung tampil.
    private function gambarFotoTidakTersedia(): Response
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 320" width="320" height="320">'
            . '<rect width="320" height="320" fill="#eceff1"/>'
            . '<g fill="none" stroke="#90a4ae" stroke-width="10" stroke-linecap="round" stroke-linejoin="round">'
            . '<path d="M98 132h26l12-20h48l12 20h26a14 14 0 0 1 14 14v70a14 14 0 0 1-14 14H98a14 14 0 0 1-14-14v-70a14 14 0 0 1 14-14z"/>'
            . '<circle cx="160" cy="180" r="28"/>'
            . '<path d="M72 92l176 176"/></g>'
            . '<text x="160" y="284" text-anchor="middle" font-family="Arial, sans-serif" font-size="22" fill="#607d8b">Foto tidak tersedia</text>'
            . '</svg>';

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store']);
    }

    private function authorizeIzin(Izin $izin): void
    {
        $role = session('auth_user')['role'];

        abort_unless(\App\Support\Akses::bolehLihatIzin($role, $role === 'admin' ? null : $this->currentKaryawanId(), $izin), 403);
    }

    // Membatasi akses foto presensi: admin boleh mengakses semua, karyawan hanya boleh mengakses baris presensi miliknya sendiri.
    private function authorizePresensi(Presensi $presensi): void
    {
        $role = session('auth_user')['role'];

        abort_unless(\App\Support\Akses::bolehLihatPresensi($role, $role === 'admin' ? null : $this->currentKaryawanId(), $presensi), 403);
    }

    // Mengambil id_karyawan milik akun user yang sedang login, dipakai untuk pengecekan hak akses.
    private function currentKaryawanId(): int
    {
        return Karyawan::where('id_user', session('auth_user')['id_user'])->value('id_karyawan');
    }
}