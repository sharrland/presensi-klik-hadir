<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Support\SearchTerm;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Digunakan untuk mengelola data master shift kerja, meliputi daftar, penambahan, perubahan, dan penghapusan shift beserta aturan jam kerjanya.
class ShiftController extends Controller
{
    // Menentukan kolom yang diizinkan sebagai dasar pengurutan agar parameter sort dari pengguna tidak dapat memakai kolom di luar daftar.
    private const SORTABLE = ['nama_shift', 'jam_masuk', 'jam_pulang', 'status'];

    // Menampilkan daftar shift dalam bentuk tabel dengan fitur pencarian, filter status, pengurutan, dan navigasi halaman.
    public function index(Request $request): View
    {
        // Menentukan kolom dan arah pengurutan berdasarkan parameter permintaan, dengan nilai bawaan jam masuk secara menaik.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'jam_masuk';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';

        // Mengambil data shift beserta jumlah karyawan, difilter berdasarkan pencarian nama dan status, diurutkan, lalu dibagi per 10 data.
        /** @var \Illuminate\Pagination\LengthAwarePaginator $shift */
        $shift = Shift::withCount('karyawan')
            ->when($request->filled('q'), fn ($q) => $q->where('nama_shift', 'like', SearchTerm::like($request->q)))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderBy($sort, $dir)
            ->paginate(10);
        // Mempertahankan parameter pencarian, filter, dan pengurutan pada tautan navigasi halaman.
        $shift = $shift->withQueryString();

        // Menampilkan halaman daftar shift beserta data yang telah diambil.
        return view('master-data.shift', ['shift' => $shift]);
    }

    // Menampilkan halaman form untuk menambah shift baru.
    public function create(): View
    {
        return view('master-data.shift-create');
    }

    // Menyimpan data shift baru ke dalam tabel shift setelah divalidasi.
    public function store(Request $request): RedirectResponse
    {
        // Memastikan data shift valid dan sesuai aturan jam kerja sebelum disimpan.
        $data = $this->validated($request, null);

        // Menyimpan data shift ke dalam model Shift.
        $shift = Shift::create($data);

        // Menampilkan pesan sukses setelah shift berhasil ditambahkan.
        Toast::success('Shift berhasil ditambahkan.');

        // Mengarahkan pengguna ke halaman daftar shift setelah proses penyimpanan.
        return redirect()->route('shift.index');
    }

    // Menampilkan halaman form untuk mengubah data shift terpilih.
    public function edit(Shift $shift): View
    {
        // Mengambil jumlah karyawan yang menggunakan shift untuk ditampilkan pada halaman edit.
        $shift->loadCount('karyawan');

        return view('master-data.shift-edit', ['item' => $shift]);
    }

    // Memperbarui data shift terpilih berdasarkan hasil validasi.
    public function update(Request $request, Shift $shift): RedirectResponse
    {
        // Memastikan data shift valid dan nama shift tidak sama dengan shift lain (data shift ini dikecualikan dari pengecekan).
        $data = $this->validated($request, $shift);

        // Memastikan shift tidak dinonaktifkan selama masih dipakai karyawan aktif; jika masih dipakai, proses ditolak dengan pesan validasi.
        if ($data['status'] === 'nonaktif' && $shift->status !== 'nonaktif') {
            $dipakai = $shift->karyawan()->whereHas('user', fn ($q) => $q->where('status', 'aktif'))->count();
            if ($dipakai > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'status' => "Shift tidak dapat dinonaktifkan karena masih dipakai {$dipakai} karyawan aktif. Pindahkan karyawan tersebut ke shift lain terlebih dahulu.",
                ]);
            }
        }

        // Memperbarui data shift berdasarkan hasil validasi.
        $shift->update($data);

        // Menampilkan pesan sukses setelah shift berhasil diperbarui.
        Toast::success('Shift berhasil diperbarui.');

        return redirect()->route('shift.index');
    }

    // Menghapus data shift terpilih jika tidak lagi digunakan oleh karyawan maupun riwayat presensi.
    public function destroy(Shift $shift): RedirectResponse
    {
        // Menangani kondisi ketika shift masih digunakan oleh data karyawan, sehingga penghapusan dibatalkan.
        if ($shift->karyawan()->exists()) {
            Toast::error('Shift tidak dapat dihapus karena masih digunakan oleh data karyawan.');

            return back();
        }

        // Menangani kondisi ketika shift masih memiliki riwayat presensi, sehingga penghapusan dibatalkan dan pengguna disarankan menonaktifkan shift.
        if ($shift->presensi()->exists()) {
            Toast::error('Shift tidak dapat dihapus karena masih memiliki riwayat presensi. Nonaktifkan shift ini saja jika sudah tidak dipakai.');

            return back();
        }

        // Menyimpan nama shift sebelum data dihapus.
        $nama = $shift->nama_shift;

        // Menghapus shift dan menangani kondisi ketika penghapusan gagal karena masih terhubung dengan data lain.
        try {
            $shift->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            Toast::error('Shift tidak dapat dihapus karena masih terhubung dengan data lain.');

            return back();
        }

        // Menampilkan pesan sukses setelah shift berhasil dihapus.
        Toast::success('Shift berhasil dihapus.');

        return back();
    }

    // Memvalidasi input shift untuk proses tambah maupun ubah, termasuk kesesuaian jam masuk, jam pulang, buffer, dan toleransi.
    private function validated(Request $request, ?Shift $shift = null): array
    {
        // Memastikan nama shift unik (mengabaikan shift yang sedang diubah), status valid, format jam H:i benar, serta buffer (0-120 menit) dan toleransi (0-60 menit) berupa angka pada rentang yang diizinkan.
        $data = $request->validate([
            'nama_shift' => ['required', 'string', 'max:50', \Illuminate\Validation\Rule::unique('shift', 'nama_shift')->ignore($shift?->id_shift, 'id_shift')],
            'status' => ['required', 'in:aktif,nonaktif'],
            'jam_masuk' => ['required', 'date_format:H:i'],
            'jam_pulang' => ['required', 'date_format:H:i'],
            'buffer_awal' => ['nullable', 'integer', 'min:0', 'max:120'],
            'buffer_akhir' => ['nullable', 'integer', 'min:0', 'max:120'],
            'toleransi' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        // Mengubah input jam masuk dan jam pulang menjadi objek waktu untuk dibandingkan.
        $jamMasuk = \Illuminate\Support\Carbon::createFromFormat('H:i', $data['jam_masuk']);
        $jamPulang = \Illuminate\Support\Carbon::createFromFormat('H:i', $data['jam_pulang']);

        // Memastikan jam pulang lebih besar dari jam masuk; jika tidak, proses ditolak dengan pesan validasi.
        if ($jamPulang->lessThanOrEqualTo($jamMasuk)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'jam_pulang' => 'Jam pulang harus lebih besar dari jam masuk.',
            ]);
        }

        // Menghitung jam masuk dalam satuan menit sejak pukul 00:00 serta durasi shift dalam menit sebagai batas pengecekan buffer dan toleransi.
        $menitMasuk = ((int) $jamMasuk->format('H')) * 60 + (int) $jamMasuk->format('i');
        $durasi = $jamPulang->diffInMinutes($jamMasuk);
        $galat = [];
        // Memastikan buffer awal tidak melewati tengah malam berdasarkan jam masuk.
        if (($data['buffer_awal'] ?? 0) > $menitMasuk) {
            $galat['buffer_awal'] = "Buffer awal melewati tengah malam (jam masuk {$data['jam_masuk']} hanya menyisakan {$menitMasuk} menit sejak 00:00). Kurangi buffer awal atau majukan jam masuk.";
        }
        // Memastikan buffer akhir tidak lebih besar dari durasi shift.
        if (($data['buffer_akhir'] ?? 0) > $durasi) {
            $galat['buffer_akhir'] = "Buffer akhir tidak boleh lebih besar dari durasi shift ({$durasi} menit).";
        }
        // Memastikan toleransi keterlambatan tidak lebih besar dari durasi shift.
        if (($data['toleransi'] ?? 0) > $durasi) {
            $galat['toleransi'] = "Toleransi tidak boleh lebih besar dari durasi shift ({$durasi} menit).";
        }
        // Menolak proses dengan seluruh pesan validasi apabila terdapat kondisi yang tidak sesuai.
        if ($galat) {
            throw \Illuminate\Validation\ValidationException::withMessages($galat);
        }

        // Mengembalikan data shift yang telah lolos seluruh validasi.
        return $data;
    }

    // Mengambil ID user yang sedang login dari data sesi.
    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}