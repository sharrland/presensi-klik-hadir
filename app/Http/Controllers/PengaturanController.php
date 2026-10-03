<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Digunakan untuk mengelola halaman Pengaturan Presensi, meliputi pengaturan foto selfie dan radius lokasi
// presensi, serta pemberian/pencabutan izin akses "Pilih dari Galeri" saat presensi per-karyawan (atau
// sekaligus untuk semua karyawan aktif) - lihat Karyawan::bolehGaleri() untuk bagaimana izin ini dipakai
// saat presensi.
class PengaturanController extends Controller
{
    // Menampilkan halaman edit Pengaturan beserta data pengaturan aktif saat ini, daftar karyawan
    // berstatus aktif (dipakai untuk dropdown pemberian izin akses Galeri), dan daftar izin galeri yang
    // MASIH BERLAKU saat ini - supaya panel "Izin Akses Galeri" tetap menampilkan kondisi sebenarnya dari
    // database setiap kali halaman dibuka ulang (sebelumnya panel selalu mulai kosong sehingga izin yang
    // sebenarnya sudah tersimpan terlihat seperti "hilang" setelah refresh).
    public function edit(): View
    {
        return view('pengaturan.edit', [
            'pengaturan' => Pengaturan::aktif(),
            'karyawanList' => Karyawan::query()
                ->join('user', 'user.id_user', '=', 'karyawan.id_user')
                ->where('user.status', 'aktif')
                ->orderBy('user.nama')
                ->get(['karyawan.id_karyawan as id', 'user.nama as nama']),
            'izinAktif' => $this->daftarIzinAktif(),
        ]);
    }

    // Menangani proses pembaruan data Pengaturan, termasuk validasi kewajiban titik lokasi ketika fitur radius lokasi diaktifkan.
    public function update(Request $request): RedirectResponse
    {
        // Memastikan seluruh data pengaturan valid, termasuk latitude/longitude wajib diisi apabila radius lokasi diaktifkan, dan radius boleh bernilai 0 untuk presensi tepat di titik lokasi.
        $data = $request->validate([
            'gunakan_foto_selfie' => ['required', 'in:0,1'],
            'gunakan_radius_lokasi' => ['required', 'in:0,1'],
            'latitude' => ['required_if:gunakan_radius_lokasi,1', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_if:gunakan_radius_lokasi,1', 'nullable', 'numeric', 'between:-180,180'],
            'radius_nilai' => ['required', 'numeric', 'min:0'],
            'radius_satuan' => ['required', 'in:Meter,Kilometer'],
        ], [
            'latitude.required_if' => 'Tentukan titik lokasi presensi di peta terlebih dahulu sebelum mengaktifkan radius lokasi.',
            'longitude.required_if' => 'Tentukan titik lokasi presensi di peta terlebih dahulu sebelum mengaktifkan radius lokasi.',
        ]);

        // Memperbarui data Pengaturan aktif dengan data yang sudah divalidasi.
        Pengaturan::aktif()->update($data);

        // Menampilkan pesan sukses setelah pengaturan berhasil disimpan.
        Toast::success('Setting presensi berhasil disimpan.');

        return back();
    }

    // Menangani proses admin memberikan atau mencabut izin akses "Pilih dari Galeri" saat presensi,
    // untuk satu karyawan tertentu (mis. karena kamera HP-nya sedang rusak) ataupun sekaligus untuk
    // SEMUA karyawan aktif ('id_karyawan' bernilai "semua") - lihat Karyawan::bolehGaleri() untuk bagaimana
    // izin ini dipakai saat presensi. Dipanggil lewat fetch() dari kartu "Izin Akses Galeri" pada
    // halaman Setting Presensi, sehingga respons dikembalikan sebagai JSON beserta daftar izin terbaru
    // ('izin') agar tampilan panel langsung sinkron dengan database tanpa perlu refresh.
    public function izinGaleri(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'id_karyawan' => ['required'],
            'aktifkan' => ['required', 'in:0,1'],
            // Wajib diisi HANYA saat mengaktifkan izin (lihat aturan 'required_if' di bawah) - dibatasi
            // maksimal 30 hari sekali pemberian untuk mendorong admin meninjau ulang secara berkala,
            // alih-alih memberi izin jangka sangat panjang yang berisiko "lupa dicabut".
            'durasi_hari' => ['required_if:aktifkan,1', 'nullable', 'integer', 'min:1', 'max:30'],
        ], [
            'id_karyawan.required' => 'Pilih karyawan terlebih dahulu.',
            'durasi_hari.required_if' => 'Isi berapa hari izin ini berlaku (maksimal 30 hari).',
            'durasi_hari.integer' => 'Durasi izin harus berupa angka bulat (hari).',
            'durasi_hari.min' => 'Durasi izin minimal 1 hari.',
            'durasi_hari.max' => 'Durasi izin maksimal 30 hari.',
        ]);

        // Menentukan target pembaruan: satu karyawan tertentu, atau seluruh karyawan AKTIF sekaligus ketika
        // 'id_karyawan' bernilai "semua". Akun berstatus nonaktif sengaja tidak ikut diberi izin (tidak
        // bisa login, dan izin yang tidak terlihat di daftar akan sulit dicabut).
        $semuaKaryawan = $data['id_karyawan'] === 'semua';

        if (! $semuaKaryawan && ! Karyawan::where('id_karyawan', $data['id_karyawan'])->exists()) {
            abort(404);
        }

        // Nama karyawan (atau "Semua karyawan") disisipkan ke pesan agar admin tahu persis
        // siapa yang baru diberi/dicabut izinnya, alih-alih pesan generik "karyawan ini".
        $namaUntukPesan = $semuaKaryawan
            ? 'semua karyawan aktif'
            : Karyawan::with('user')->find($data['id_karyawan'])->user->nama;

        $query = $semuaKaryawan
            ? Karyawan::query()->whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            : Karyawan::where('id_karyawan', $data['id_karyawan']);

        if ($data['aktifkan'] === '1') {
            // "Berlaku N hari" dihitung TERMASUK hari ini (N = 1 berarti hanya hari ini). Sebelumnya
            // addDays(N) membuat izin berlaku N+1 hari kalender karena tanggal berlakunya inklusif.
            $query->update([
                'izin_galeri_aktif' => true,
                'izin_galeri_berlaku_sampai' => now()->addDays((int) $data['durasi_hari'] - 1)->toDateString(),
                'izin_galeri_diberikan_oleh' => session('auth_user')['id_user'],
                'izin_galeri_diberikan_pada' => now(),
            ]);

            $pesan = ucfirst($namaUntukPesan).' diizinkan memilih foto dari galeri untuk presensi.';
        } else {
            $query->update(['izin_galeri_aktif' => false]);

            $pesan = "Izin akses galeri {$namaUntukPesan} telah dicabut.";
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => $pesan, 'izin' => $this->daftarIzinAktif()]);
        }

        Toast::success($pesan);

        return back();
    }

    // Mengambil daftar karyawan yang izin galerinya MASIH BERLAKU hari ini (aktif dan belum lewat tanggal
    // berlakunya), lengkap dengan jejak audit siapa pemberi izin dan kapan - format sudah disiapkan agar
    // langsung bisa dipakai oleh panel Alpine di halaman Setting maupun respons JSON izinGaleri().
    // Kondisinya sengaja sama dengan Karyawan::bolehGaleri() supaya yang tampil di panel = yang berlaku
    // saat presensi.
    private function daftarIzinAktif(): array
    {
        return Karyawan::query()
            ->with(['user:id_user,nama', 'pemberiIzinGaleri:id_user,nama'])
            ->where('izin_galeri_aktif', true)
            ->whereNotNull('izin_galeri_berlaku_sampai')
            ->whereDate('izin_galeri_berlaku_sampai', '>=', today())
            ->get()
            ->sortBy(fn ($k) => $k->user->nama ?? '')
            ->map(fn ($k) => [
                'id' => $k->id_karyawan,
                'nama' => $k->user->nama ?? '-',
                'sampai' => $k->izin_galeri_berlaku_sampai->format('d/m/Y'),
                'diberikan_oleh' => $k->pemberiIzinGaleri->nama ?? '-',
                'diberikan_pada' => $k->izin_galeri_diberikan_pada?->format('d/m/Y H:i'),
            ])
            ->values()
            ->all();
    }
}