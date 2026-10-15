<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Digunakan untuk mengelola pengaturan presensi, meliputi penggunaan foto selfie, radius lokasi presensi, dan izin akses galeri bagi karyawan.
class PengaturanController extends Controller
{
    // Menampilkan halaman pengaturan presensi beserta daftar karyawan aktif dan daftar izin galeri yang sedang berlaku.
    public function edit(): View
    {
        // Mengambil pengaturan presensi yang aktif, daftar karyawan berstatus aktif yang diurutkan berdasarkan nama, dan daftar izin galeri aktif.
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

    // Menyimpan perubahan pengaturan presensi (selfie, radius lokasi, titik koordinat, dan radius) setelah divalidasi.
    public function update(Request $request): RedirectResponse
    {
        // Memastikan titik koordinat wajib diisi ketika radius lokasi diaktifkan serta nilai koordinat dan radius valid.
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

        // Memperbarui data pengaturan presensi yang sedang aktif berdasarkan hasil validasi.
        Pengaturan::aktif()->update($data);

        // Menampilkan pesan sukses setelah pengaturan presensi berhasil disimpan.
        Toast::success('Setting presensi berhasil disimpan.');

        return back();
    }

    // Mengatur izin akses galeri untuk satu karyawan atau seluruh karyawan aktif, baik pemberian maupun pencabutan izin.
    public function izinGaleri(Request $request): JsonResponse|RedirectResponse
    {
        // Memastikan karyawan dipilih, status izin valid, dan durasi izin (1 sampai 30 hari) diisi ketika izin diaktifkan.
        $data = $request->validate([
            'id_karyawan' => ['required'],
            'aktifkan' => ['required', 'in:0,1'],
            'durasi_hari' => ['required_if:aktifkan,1', 'nullable', 'integer', 'min:1', 'max:30'],
        ], [
            'id_karyawan.required' => 'Pilih karyawan terlebih dahulu.',
            'durasi_hari.required_if' => 'Isi berapa hari izin ini berlaku (maksimal 30 hari).',
            'durasi_hari.integer' => 'Durasi izin harus berupa angka bulat (hari).',
            'durasi_hari.min' => 'Durasi izin minimal 1 hari.',
            'durasi_hari.max' => 'Durasi izin maksimal 30 hari.',
        ]);

        // Menentukan apakah izin berlaku untuk seluruh karyawan aktif atau hanya satu karyawan terpilih.
        $semuaKaryawan = $data['id_karyawan'] === 'semua';

        // Menangani kondisi ketika karyawan terpilih tidak ditemukan dengan menampilkan halaman 404.
        if (! $semuaKaryawan && ! Karyawan::where('id_karyawan', $data['id_karyawan'])->exists()) {
            abort(404);
        }

        // Menentukan nama yang ditampilkan pada pesan hasil proses.
        $namaUntukPesan = $semuaKaryawan
            ? 'semua karyawan aktif'
            : Karyawan::with('user')->find($data['id_karyawan'])->user->nama;

        // Menentukan data karyawan yang akan diperbarui: seluruh karyawan aktif atau hanya karyawan terpilih.
        $query = $semuaKaryawan
            ? Karyawan::query()->whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            : Karyawan::where('id_karyawan', $data['id_karyawan']);

        // Memperbarui data izin galeri berdasarkan pilihan aktifkan atau cabut.
        if ($data['aktifkan'] === '1') {
            // Mengaktifkan izin dengan menyimpan masa berlaku, pemberi izin, dan waktu pemberian izin.
            $query->update([
                'izin_galeri_aktif' => true,
                'izin_galeri_berlaku_sampai' => now()->addDays((int) $data['durasi_hari'] - 1)->toDateString(),
                'izin_galeri_diberikan_oleh' => session('auth_user')['id_user'],
                'izin_galeri_diberikan_pada' => now(),
            ]);

            $pesan = ucfirst($namaUntukPesan).' diizinkan memilih foto dari galeri untuk presensi.';
        } else {
            // Mencabut izin galeri tanpa mengubah data masa berlaku sebelumnya.
            $query->update(['izin_galeri_aktif' => false]);

            $pesan = "Izin akses galeri {$namaUntukPesan} telah dicabut.";
        }

        // Mengembalikan respons JSON beserta daftar izin terbaru apabila permintaan berasal dari proses AJAX.
        if ($request->wantsJson()) {
            return response()->json(['message' => $pesan, 'izin' => $this->daftarIzinAktif()]);
        }

        // Menampilkan pesan sukses setelah proses izin galeri selesai.
        Toast::success($pesan);

        return back();
    }

    // Mengambil daftar izin galeri yang masih berlaku beserta nama karyawan dan pemberi izin, diurutkan berdasarkan nama karyawan.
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