<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Digunakan untuk mengelola halaman Pengaturan Presensi, meliputi pengaturan foto selfie dan radius lokasi
// presensi, serta pemberian/pencabutan izin akses "Pilih dari Galeri" saat presensi per-karyawan (atau
// sekaligus untuk semua karyawan) - lihat Karyawan::bolehGaleri() untuk bagaimana izin ini dipakai saat
// presensi.
class PengaturanController extends Controller
{
    // Menampilkan halaman edit Pengaturan beserta data pengaturan aktif saat ini dan daftar karyawan
    // berstatus aktif (dipakai untuk dropdown pemberian izin akses Galeri).
    public function edit(): View
    {
        return view('pengaturan.edit', [
            'pengaturan' => Pengaturan::aktif(),
            'karyawanList' => Karyawan::query()
                ->join('user', 'user.id_user', '=', 'karyawan.id_user')
                ->where('user.status', 'aktif')
                ->orderBy('user.nama')
                ->get(['karyawan.id_karyawan as id', 'user.nama as nama']),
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
    // SEMUA karyawan ('id_karyawan' bernilai "semua") - lihat Karyawan::bolehGaleri() untuk bagaimana
    // izin ini dipakai saat presensi. Dipanggil lewat fetch() dari kartu "Izin Akses Galeri" pada
    // halaman Setting Presensi, sehingga respons dikembalikan sebagai JSON.
    public function izinGaleri(Request $request): \Illuminate\Http\JsonResponse|RedirectResponse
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
        ]);

        // Menentukan target pembaruan: satu karyawan tertentu, atau seluruh karyawan sekaligus ketika
        // 'id_karyawan' bernilai "semua".
        $semuaKaryawan = $data['id_karyawan'] === 'semua';

        if (! $semuaKaryawan && ! Karyawan::where('id_karyawan', $data['id_karyawan'])->exists()) {
            abort(404);
        }

        // Nama karyawan (atau "Semua karyawan") disisipkan ke pesan validasi supaya admin tahu persis
        // siapa yang baru diberi/dicabut izinnya, alih-alih pesan generik "karyawan ini".
        $namaUntukPesan = $semuaKaryawan
            ? 'semua karyawan'
            : Karyawan::with('user')->find($data['id_karyawan'])->user->nama;

        $query = $semuaKaryawan ? Karyawan::query() : Karyawan::where('id_karyawan', $data['id_karyawan']);

        if ($data['aktifkan'] === '1') {
            $query->update([
                'izin_galeri_aktif' => true,
                'izin_galeri_berlaku_sampai' => now()->addDays((int) $data['durasi_hari'])->toDateString(),
                'izin_galeri_diberikan_oleh' => session('auth_user')['id_user'],
                'izin_galeri_diberikan_pada' => now(),
            ]);

            $pesan = ucfirst($namaUntukPesan).' diizinkan memilih foto dari galeri untuk presensi.';
        } else {
            $query->update(['izin_galeri_aktif' => false]);

            $pesan = "Izin akses galeri {$namaUntukPesan} telah dicabut.";
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => $pesan]);
        }

        Toast::success($pesan);

        return back();
    }
}