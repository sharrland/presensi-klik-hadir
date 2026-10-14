<?php

namespace App\Http\Controllers;

use App\Models\Jabatan;
use App\Support\SearchTerm;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Digunakan untuk mengelola data master Jabatan, meliputi daftar, tambah, ubah, dan hapus data jabatan.
class JabatanController extends Controller
{
    // Menentukan daftar kolom yang diizinkan untuk pengurutan data pada halaman daftar Jabatan.
    private const SORTABLE = ['nama_jabatan', 'status', 'karyawan_count'];

    // Menampilkan daftar Jabatan beserta jumlah karyawan per jabatan, dengan dukungan pencarian, filter status, pengurutan, dan pagination.
    public function index(Request $request): View
    {
        // Menentukan kolom dan arah pengurutan berdasarkan input pengguna, dengan nilai default nama_jabatan menaik.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'nama_jabatan';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';

        // Mengambil data Jabatan beserta jumlah karyawan, disaring berdasarkan kata kunci pencarian dan status jika diisi.
        /** @var \Illuminate\Pagination\LengthAwarePaginator $jabatan */
        $jabatan = Jabatan::withCount('karyawan')
            // Karakter wildcard LIKE ('%' dan '_') di-escape lebih dulu lewat SearchTerm::like() agar
            // diperlakukan sebagai karakter literal, bukan wildcard SQL (lihat Temuan #4 laporan pengujian).
            ->when($request->filled('q'), fn ($q) => $q->where('nama_jabatan', 'like', SearchTerm::like($request->q)))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderBy($sort, $dir)
            ->paginate(10);
        $jabatan = $jabatan->withQueryString();

        return view('master-data.jabatan', ['jabatan' => $jabatan]);
    }

    // Menampilkan halaman form tambah Jabatan.
    public function create(): View
    {
        return view('master-data.jabatan-create');
    }

    // Menangani proses penyimpanan data Jabatan baru setelah validasi nama unik dan status.
    public function store(Request $request): RedirectResponse
    {
        // Memastikan nama jabatan unik dan status bernilai valid sebelum data disimpan.
        $data = $request->validate([
            'nama_jabatan' => ['required', 'string', 'max:100', 'unique:jabatan,nama_jabatan'],
            'status' => ['required', 'in:aktif,nonaktif'],
        ]);

        // Menyimpan data Jabatan baru ke dalam database.
        $jabatan = Jabatan::create($data);

        // Menampilkan pesan sukses setelah data berhasil ditambahkan.
        Toast::success('Jabatan berhasil ditambahkan.');

        return redirect()->route('jabatan.index');
    }

    // Menampilkan halaman form edit Jabatan beserta jumlah karyawan yang memakainya.
    public function edit(Jabatan $jabatan): View
    {
        $jabatan->loadCount('karyawan');

        return view('master-data.jabatan-edit', ['item' => $jabatan]);
    }

    // Menangani proses pembaruan data Jabatan setelah validasi nama unik (mengecualikan data itu sendiri) dan status.
    public function update(Request $request, Jabatan $jabatan): RedirectResponse
    {
        // Memastikan nama jabatan unik (kecuali untuk data ini sendiri) dan status bernilai valid sebelum data diperbarui.
        $data = $request->validate([
            'nama_jabatan' => ['required', 'string', 'max:100', 'unique:jabatan,nama_jabatan,' . $jabatan->id_jabatan . ',id_jabatan'],
            'status' => ['required', 'in:aktif,nonaktif'],
        ]);

        // Menolak penonaktifan jabatan yang masih dipakai karyawan aktif (karyawan tetap memakai jabatan nonaktif tanpa disadari admin).
        if ($data['status'] === 'nonaktif' && $jabatan->status !== 'nonaktif') {
            $dipakai = $jabatan->karyawan()->whereHas('user', fn ($q) => $q->where('status', 'aktif'))->count();
            if ($dipakai > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'status' => "Jabatan tidak dapat dinonaktifkan karena masih dipakai {$dipakai} karyawan aktif. Pindahkan karyawan tersebut ke jabatan lain terlebih dahulu.",
                ]);
            }
        }

        // Memperbarui data Jabatan dengan data yang sudah divalidasi.
        $jabatan->update($data);

        // Menampilkan pesan sukses setelah data berhasil diperbarui.
        Toast::success('Jabatan berhasil diperbarui.');

        return redirect()->route('jabatan.index');
    }

    // Menangani proses penghapusan data Jabatan, dengan mencegah penghapusan apabila jabatan masih dipakai oleh data karyawan.
    public function destroy(Jabatan $jabatan): RedirectResponse
    {
        // Memastikan jabatan tidak sedang dipakai oleh data karyawan sebelum dihapus.
        if ($jabatan->karyawan()->exists()) {
            Toast::error('Jabatan tidak dapat dihapus karena masih digunakan oleh data karyawan.');

            return back();
        }

        $nama = $jabatan->nama_jabatan;

        // Menghapus data Jabatan, dengan menangani kondisi kegagalan akibat masih terhubung dengan data lain di database.
        try {
            $jabatan->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            Toast::error('Jabatan tidak dapat dihapus karena masih terhubung dengan data lain.');

            return back();
        }

        // Menampilkan pesan sukses setelah data berhasil dihapus.
        Toast::success('Jabatan berhasil dihapus.');

        return back();
    }

    // Mengambil id_user milik akun yang sedang login dari data sesi.
    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}