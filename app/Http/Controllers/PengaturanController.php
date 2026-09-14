<?php

namespace App\Http\Controllers;

use App\Models\Pengaturan;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Digunakan untuk mengelola halaman Pengaturan Presensi, meliputi pengaturan foto selfie dan radius lokasi presensi.
class PengaturanController extends Controller
{
    // Menampilkan halaman edit Pengaturan beserta data pengaturan aktif saat ini.
    public function edit(): View
    {
        return view('pengaturan.edit', [
            'pengaturan' => Pengaturan::aktif(),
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
}