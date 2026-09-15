<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Support\SearchTerm;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Digunakan untuk mengelola data master Shift, meliputi daftar, tambah, ubah, dan hapus data shift beserta aturan jam kerja, buffer, toleransi, dan lembur.
class ShiftController extends Controller
{
    // Menentukan daftar kolom yang diizinkan untuk pengurutan data pada halaman daftar Shift.
    private const SORTABLE = ['nama_shift', 'jam_masuk', 'jam_pulang', 'status'];

    // Menampilkan daftar Shift beserta jumlah karyawan per shift, dengan dukungan pencarian, filter status, pengurutan, dan pagination.
    public function index(Request $request): View
    {
        // Menentukan kolom dan arah pengurutan berdasarkan input pengguna, dengan nilai default jam_masuk menaik.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'jam_masuk';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';

        // Mengambil data Shift beserta jumlah karyawan, disaring berdasarkan kata kunci pencarian dan status jika diisi.
        /** @var \Illuminate\Pagination\LengthAwarePaginator $shift */
        $shift = Shift::withCount('karyawan')
            // Karakter wildcard LIKE ('%' dan '_') di-escape lebih dulu lewat SearchTerm::like() agar
            // diperlakukan sebagai karakter literal, bukan wildcard SQL (lihat Temuan #4 laporan pengujian).
            ->when($request->filled('q'), fn ($q) => $q->where('nama_shift', 'like', SearchTerm::like($request->q)))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderBy($sort, $dir)
            ->paginate(10);
        $shift = $shift->withQueryString();

        return view('master-data.shift', ['shift' => $shift]);
    }

    // Menampilkan halaman form tambah Shift.
    public function create(): View
    {
        return view('master-data.shift-create');
    }

    // Menangani proses penyimpanan data Shift baru setelah data tervalidasi.
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        // Menyimpan data Shift baru ke dalam database.
        $shift = Shift::create($data);

        // Menampilkan pesan sukses setelah data berhasil ditambahkan.
        Toast::success('Shift berhasil ditambahkan.');

        return redirect()->route('shift.index');
    }

    // Menampilkan halaman form edit Shift beserta jumlah karyawan yang memakainya.
    public function edit(Shift $shift): View
    {
        $shift->loadCount('karyawan');

        return view('master-data.shift-edit', ['item' => $shift]);
    }

    // Menangani proses pembaruan data Shift setelah data tervalidasi.
    public function update(Request $request, Shift $shift): RedirectResponse
    {
        $data = $this->validated($request);

        // Memperbarui data Shift dengan data yang sudah divalidasi.
        $shift->update($data);

        // Menampilkan pesan sukses setelah data berhasil diperbarui.
        Toast::success('Shift berhasil diperbarui.');

        return redirect()->route('shift.index');
    }

    // Menangani proses penghapusan data Shift, dengan mencegah penghapusan apabila shift masih dipakai oleh data karyawan atau memiliki riwayat presensi.
    public function destroy(Shift $shift): RedirectResponse
    {
        // Memastikan shift tidak sedang dipakai oleh data karyawan sebelum dihapus.
        if ($shift->karyawan()->exists()) {
            Toast::error('Shift tidak dapat dihapus karena masih digunakan oleh data karyawan.');

            return back();
        }

        // Memastikan shift tidak memiliki riwayat presensi sebelum dihapus, dan menyarankan menonaktifkan sebagai alternatif.
        if ($shift->presensi()->exists()) {
            Toast::error('Shift tidak dapat dihapus karena masih memiliki riwayat presensi. Nonaktifkan shift ini saja jika sudah tidak dipakai.');

            return back();
        }

        $nama = $shift->nama_shift;

        // Menghapus data Shift, dengan menangani kondisi kegagalan akibat masih terhubung dengan data lain di database.
        try {
            $shift->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            Toast::error('Shift tidak dapat dihapus karena masih terhubung dengan data lain.');

            return back();
        }

        // Menampilkan pesan sukses setelah data berhasil dihapus.
        Toast::success('Shift berhasil dihapus.');

        return back();
    }

    // Memvalidasi dan menyusun data Shift dari request, termasuk memastikan konsistensi jam masuk/pulang. Buffer awal/akhir dan toleransi keterlambatan kini bersifat opsional dan selalu berlaku (tidak lagi bergantung pada toggle Batas Waktu Presensi), dan shift tidak lagi memiliki aturan rentang jam lembur sendiri.
    private function validated(Request $request): array
    {
        // Memastikan seluruh data Shift valid; buffer awal/akhir dan toleransi keterlambatan bersifat opsional.
        $data = $request->validate([
            'nama_shift' => ['required', 'string', 'max:50'],
            'status' => ['required', 'in:aktif,nonaktif'],
            'jam_masuk' => ['required', 'date_format:H:i'],
            'jam_pulang' => ['required', 'date_format:H:i'],
            // Rentang buffer_awal/buffer_akhir dibatasi 0-120 menit dan toleransi 0-60 menit sesuai konfirmasi bisnis.
            'buffer_awal' => ['nullable', 'integer', 'min:0', 'max:120'],
            'buffer_akhir' => ['nullable', 'integer', 'min:0', 'max:120'],
            'toleransi' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        // Memastikan jam pulang selalu lebih besar dari jam masuk, agar jendela presensi tetap berada dalam satu hari kalender yang sama (fitur shift lintas hari sudah dihapus).
        $jamMasuk = \Illuminate\Support\Carbon::createFromFormat('H:i', $data['jam_masuk']);
        $jamPulang = \Illuminate\Support\Carbon::createFromFormat('H:i', $data['jam_pulang']);

        // Menangani kondisi ketika jam pulang tidak lebih besar dari jam masuk, dengan menampilkan pesan kesalahan validasi.
        if ($jamPulang->lessThanOrEqualTo($jamMasuk)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'jam_pulang' => 'Jam pulang harus lebih besar dari jam masuk.',
            ]);
        }

        return $data;
    }

    // Mengambil id_user milik akun yang sedang login dari data sesi.
    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}