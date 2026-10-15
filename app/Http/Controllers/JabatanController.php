<?php

namespace App\Http\Controllers;

use App\Models\Jabatan;
use App\Support\SearchTerm;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Digunakan untuk mengelola data master jabatan, meliputi daftar, penambahan, perubahan, dan penghapusan jabatan karyawan.
class JabatanController extends Controller
{
    // Menentukan kolom yang diizinkan sebagai dasar pengurutan agar parameter sort dari pengguna tidak dapat memakai kolom di luar daftar.
    private const SORTABLE = ['nama_jabatan', 'status', 'karyawan_count'];

    // Menampilkan daftar jabatan dalam bentuk tabel dengan fitur pencarian, filter status, pengurutan, dan navigasi halaman.
    public function index(Request $request): View
    {
        // Menentukan kolom dan arah pengurutan berdasarkan parameter permintaan, dengan nilai bawaan nama jabatan secara menaik.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'nama_jabatan';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';

        // Mengambil data jabatan beserta jumlah karyawan, difilter berdasarkan pencarian nama dan status, diurutkan, lalu dibagi per 10 data.
        /** @var \Illuminate\Pagination\LengthAwarePaginator $jabatan */
        $jabatan = Jabatan::withCount('karyawan')
            ->when($request->filled('q'), fn ($q) => $q->where('nama_jabatan', 'like', SearchTerm::like($request->q)))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderBy($sort, $dir)
            ->paginate(10);
        // Mempertahankan parameter pencarian, filter, dan pengurutan pada tautan navigasi halaman.
        $jabatan = $jabatan->withQueryString();

        // Menampilkan halaman daftar jabatan beserta data yang telah diambil.
        return view('master-data.jabatan', ['jabatan' => $jabatan]);
    }

    // Menampilkan halaman form untuk menambah jabatan baru.
    public function create(): View
    {
        return view('master-data.jabatan-create');
    }

    // Menyimpan data jabatan baru ke dalam tabel jabatan setelah divalidasi.
    public function store(Request $request): RedirectResponse
    {
        // Memastikan nama jabatan terisi dan belum digunakan, serta status berisi aktif atau nonaktif.
        $data = $request->validate([
            'nama_jabatan' => ['required', 'string', 'max:100', 'unique:jabatan,nama_jabatan'],
            'status' => ['required', 'in:aktif,nonaktif'],
        ]);

        // Menyimpan data jabatan ke dalam model Jabatan.
        $jabatan = Jabatan::create($data);

        // Menampilkan pesan sukses setelah jabatan berhasil ditambahkan.
        Toast::success('Jabatan berhasil ditambahkan.');

        // Mengarahkan pengguna ke halaman daftar jabatan setelah proses penyimpanan.
        return redirect()->route('jabatan.index');
    }

    // Menampilkan halaman form untuk mengubah data jabatan terpilih.
    public function edit(Jabatan $jabatan): View
    {
        // Mengambil jumlah karyawan yang menggunakan jabatan untuk ditampilkan pada halaman edit.
        $jabatan->loadCount('karyawan');

        return view('master-data.jabatan-edit', ['item' => $jabatan]);
    }

    // Memperbarui data jabatan terpilih berdasarkan hasil validasi.
    public function update(Request $request, Jabatan $jabatan): RedirectResponse
    {
        // Memastikan nama jabatan terisi dan tidak sama dengan jabatan lain (data jabatan ini dikecualikan dari pengecekan), serta status valid.
        $data = $request->validate([
            'nama_jabatan' => ['required', 'string', 'max:100', 'unique:jabatan,nama_jabatan,' . $jabatan->id_jabatan . ',id_jabatan'],
            'status' => ['required', 'in:aktif,nonaktif'],
        ]);

        // Memastikan jabatan tidak dinonaktifkan selama masih dipakai karyawan aktif; jika masih dipakai, proses ditolak dengan pesan validasi.
        if ($data['status'] === 'nonaktif' && $jabatan->status !== 'nonaktif') {
            $dipakai = $jabatan->karyawan()->whereHas('user', fn ($q) => $q->where('status', 'aktif'))->count();
            if ($dipakai > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'status' => "Jabatan tidak dapat dinonaktifkan karena masih dipakai {$dipakai} karyawan aktif. Pindahkan karyawan tersebut ke jabatan lain terlebih dahulu.",
                ]);
            }
        }

        // Memperbarui data jabatan berdasarkan hasil validasi.
        $jabatan->update($data);

        // Menampilkan pesan sukses setelah jabatan berhasil diperbarui.
        Toast::success('Jabatan berhasil diperbarui.');

        return redirect()->route('jabatan.index');
    }

    // Menghapus data jabatan terpilih jika tidak lagi digunakan oleh data lain.
    public function destroy(Jabatan $jabatan): RedirectResponse
    {
        // Menangani kondisi ketika jabatan masih digunakan oleh data karyawan, sehingga penghapusan dibatalkan.
        if ($jabatan->karyawan()->exists()) {
            Toast::error('Jabatan tidak dapat dihapus karena masih digunakan oleh data karyawan.');

            return back();
        }

        // Menyimpan nama jabatan sebelum data dihapus.
        $nama = $jabatan->nama_jabatan;

        // Menghapus jabatan dan menangani kondisi ketika penghapusan gagal karena masih terhubung dengan data lain.
        try {
            $jabatan->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            Toast::error('Jabatan tidak dapat dihapus karena masih terhubung dengan data lain.');

            return back();
        }

        // Menampilkan pesan sukses setelah jabatan berhasil dihapus.
        Toast::success('Jabatan berhasil dihapus.');

        return back();
    }

    // Mengambil ID user yang sedang login dari data sesi.
    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}