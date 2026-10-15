<?php

namespace App\Http\Controllers;

use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\Shift;
use App\Models\User;
use App\Services\PresensiService;
use App\Support\AturanAkun;
use App\Support\FaceRecognition;
use App\Support\SearchTerm;
use App\Support\Skema;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

// Digunakan untuk mengelola data master karyawan, meliputi daftar, detail, penambahan, perubahan, dan penghapusan karyawan beserta akun login dan foto wajah referensinya.
class KaryawanController extends Controller
{
    // Menentukan kolom yang diizinkan sebagai dasar pengurutan agar parameter sort dari pengguna tidak dapat memakai kolom di luar daftar.
    private const SORTABLE = ['nama', 'jabatan', 'shift', 'status'];

    // Menyediakan layanan presensi untuk memeriksa status presensi karyawan yang sedang berlangsung.
    public function __construct(private PresensiService $presensiService)
    {
    }

    // Menampilkan daftar karyawan dalam bentuk tabel dengan fitur pencarian, filter jabatan dan status, pengurutan, serta navigasi halaman.
    public function index(Request $request): View
    {
        // Menentukan kolom dan arah pengurutan berdasarkan parameter permintaan, dengan nilai bawaan nama secara menaik.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'nama';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';

        // Memetakan nama kolom pengurutan ke kolom tabel yang sebenarnya pada query.
        $sortMap = [
            'nama' => 'user.nama',
            'jabatan' => 'jabatan.nama_jabatan',
            'shift' => 'shift.nama_shift',
            'status' => 'user.status',
        ];

         // Mengambil data karyawan beserta informasi user, jabatan, dan shift.
         /** @var \Illuminate\Pagination\LengthAwarePaginator $karyawan */
        $karyawan = Karyawan::query()
            ->select('karyawan.*')
            ->join('user', 'user.id_user', '=', 'karyawan.id_user')
            ->join('jabatan', 'jabatan.id_jabatan', '=', 'karyawan.id_jabatan')
            ->join('shift', 'shift.id_shift', '=', 'karyawan.id_shift')
            ->with(['user', 'jabatan', 'shift'])
            // Menyediakan pencarian berdasarkan nama, jabatan, shift, dan nomor HP karyawan.
            ->when($request->filled('q'), function ($q) use ($request) {
                $likeTerm = SearchTerm::like($request->q);
                $q->where(function ($q2) use ($likeTerm) {
                    $q2->where('user.nama', 'like', $likeTerm)
                        ->orWhere('jabatan.nama_jabatan', 'like', $likeTerm)
                        ->orWhere('shift.nama_shift', 'like', $likeTerm)
                        ->orWhere('karyawan.no_hp', 'like', $likeTerm);
                });
            })
            // Menyediakan filter berdasarkan jabatan dan status akun.
            ->when($request->filled('jabatan'), fn ($q) => $q->where('karyawan.id_jabatan', $request->jabatan))
            ->when($request->filled('status'), fn ($q) => $q->where('user.status', $request->status))
            // Mengurutkan data sesuai kolom terpilih lalu membaginya per 10 data.
            ->orderBy($sortMap[$sort], $dir)
            ->paginate(10);
        // Mempertahankan parameter pencarian, filter, dan pengurutan pada tautan navigasi halaman.
        $karyawan = $karyawan->withQueryString();

        // Menampilkan halaman daftar karyawan beserta daftar jabatan untuk filter.
        return view('master-data.karyawan', [
            'karyawan' => $karyawan,
            'jabatanList' => Jabatan::orderBy('nama_jabatan')->get(),
        ]);
    }

    // Menampilkan halaman form tambah karyawan beserta pilihan jabatan dan shift yang berstatus aktif.
    public function create(): View
    {
        return view('master-data.karyawan-create', [
            'jabatanList' => Jabatan::where('status', 'aktif')->orderBy('nama_jabatan')->get(),
            'shiftList' => Shift::where('status', 'aktif')->orderBy('jam_masuk')->get(),
        ]);
    }

    // Menyimpan data karyawan baru beserta akun login dan foto referensi wajah setelah divalidasi.
    public function store(Request $request): RedirectResponse
    {
        // Menormalkan format nomor HP sebelum divalidasi.
        $request->merge(['no_hp' => AturanAkun::normalisasiNoHp($request->input('no_hp'))]);

        // Memastikan data akun, jabatan aktif, shift aktif, kontak, tanggal masuk, foto (JPG/PNG maksimal 5MB), dan data wajah valid sebelum disimpan.
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'username' => AturanAkun::username(),
            'email' => AturanAkun::email(),
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'id_jabatan' => ['required', Rule::exists('jabatan', 'id_jabatan')->where('status', 'aktif')],
            'id_shift' => ['required', Rule::exists('shift', 'id_shift')->where('status', 'aktif')],
            'no_hp' => ['nullable', 'string', 'regex:' . AturanAkun::POLA_NO_HP],
            'alamat' => ['nullable', 'string', 'max:500'],
            'tanggal_masuk' => ['required', 'date'],
            'status' => ['required', 'in:aktif,nonaktif'],
            'foto' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:5120'],
            'face_descriptor' => ['nullable', 'string', 'max:8000'],
        ], AturanAkun::pesan() + [
            'id_jabatan.exists' => 'Jabatan yang dipilih tidak aktif atau tidak ditemukan.',
            'id_shift.exists' => 'Shift yang dipilih tidak aktif atau tidak ditemukan.',
            'foto.mimes' => 'Foto karyawan hanya boleh berformat JPG atau PNG.',
            'foto.mimetypes' => 'Foto karyawan hanya boleh berformat JPG atau PNG.',
            'foto.max' => 'Ukuran foto karyawan maksimal 5MB.',
            'foto.uploaded' => 'Foto karyawan gagal diunggah. Pastikan ukurannya tidak melebihi batas server.',
        ]);

        // Menangani kondisi ketika foto akan disimpan tetapi database belum memiliki kolom foto, sehingga proses dibatalkan dengan pesan error.
        if (($request->hasFile('foto') || $request->boolean('hapus_foto')) && ! $this->kolomFotoTersedia()) {
            Toast::error('Foto karyawan belum dapat disimpan karena database belum memiliki kolom foto (fitur Face Recognition). Jalankan perintah "php artisan migrate" lalu coba lagi.');

            return back()->withInput();
        }

        // Menyimpan data user dan data karyawan dalam satu transaksi agar keduanya tersimpan bersamaan atau dibatalkan bersamaan.
        $karyawan = DB::transaction(function () use ($data) {
            // Menyimpan akun login karyawan ke dalam tabel user dengan role karyawan dan password yang telah di-hash.
            $user = User::create([
                'nama' => $data['nama'],
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => 'karyawan',
                'status' => $data['status'],
            ]);

            // Menyimpan data karyawan ke dalam tabel karyawan yang terhubung dengan akun user.
            return Karyawan::create([
                'id_user' => $user->id_user,
                'id_jabatan' => $data['id_jabatan'],
                'id_shift' => $data['id_shift'],
                'no_hp' => $data['no_hp'] ?? null,
                'alamat' => $data['alamat'] ?? null,
                'tanggal_masuk' => $data['tanggal_masuk'],
            ]);
        });

        // Menyimpan foto referensi wajah karyawan dan memeriksa apakah wajah pada foto berhasil terbaca.
        $fotoTanpaWajah = $this->simpanFotoReferensi($request, $karyawan);

        // Menampilkan pesan peringatan ketika wajah pada foto tidak terbaca, atau pesan sukses ketika data berhasil ditambahkan.
        if ($fotoTanpaWajah) {
            Toast::warning('Data karyawan berhasil ditambahkan, tetapi wajah pada foto tidak terbaca sehingga Face Recognition belum aktif untuk karyawan ini. Unggah foto wajah yang lebih jelas lewat halaman Edit.');
        } else {
            Toast::success('Data karyawan berhasil ditambahkan.');
        }

        // Mengarahkan pengguna ke halaman daftar karyawan setelah proses penyimpanan.
        return redirect()->route('karyawan.index');
    }

    // Menampilkan halaman detail karyawan beserta 10 riwayat presensi terbaru.
    public function show(Karyawan $karyawan): View
    {
        // Mengambil data karyawan beserta informasi user, jabatan, dan shift.
        $karyawan->load(['user', 'jabatan', 'shift']);

        // Menampilkan data karyawan beserta riwayat presensi terbaru berdasarkan tanggal.
        return view('master-data.karyawan-show', [
            'item' => $karyawan,
            'riwayatPresensi' => $karyawan->presensi()->orderByDesc('tanggal')->limit(10)->get(),
        ]);
    }

    // Menampilkan halaman form ubah karyawan beserta pilihan jabatan dan shift aktif, termasuk jabatan dan shift yang sedang dipakai karyawan.
    public function edit(Karyawan $karyawan): View
    {
        $karyawan->load(['user', 'jabatan', 'shift']);

        // Menyediakan pilihan jabatan dan shift yang berstatus aktif ditambah pilihan yang sedang digunakan karyawan agar tetap tampil.
        return view('master-data.karyawan-edit', [
            'item' => $karyawan,
            'jabatanList' => Jabatan::where('status', 'aktif')
                ->orWhere('id_jabatan', $karyawan->id_jabatan)
                ->orderBy('nama_jabatan')
                ->get(),
            'shiftList' => Shift::where('status', 'aktif')
                ->orWhere('id_shift', $karyawan->id_shift)
                ->orderBy('jam_masuk')
                ->get(),
        ]);
    }

    // Memperbarui data karyawan, akun login, dan foto referensi wajah berdasarkan hasil validasi.
    public function update(Request $request, Karyawan $karyawan): RedirectResponse
    {
        // Mengambil data user yang terhubung dengan karyawan.
        $karyawan->load('user');

        // Menormalkan format nomor HP sebelum divalidasi.
        $request->merge(['no_hp' => AturanAkun::normalisasiNoHp($request->input('no_hp'))]);

        // Menyimpan jabatan dan shift lama agar tetap diizinkan sebagai pilihan walaupun sudah berstatus nonaktif.
        $idJabatanLama = $karyawan->id_jabatan;
        $idShiftLama = $karyawan->id_shift;
        // Memastikan data akun, jabatan, shift, kontak, tanggal masuk, foto, dan permintaan hapus foto valid; password bersifat opsional.
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'username' => AturanAkun::username($karyawan->id_user, $request->input('username') !== $karyawan->user->username),
            'email' => AturanAkun::email($karyawan->id_user),
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
            'id_jabatan' => ['required', Rule::exists('jabatan', 'id_jabatan')->where(fn ($q) => $q->where('status', 'aktif')->orWhere('id_jabatan', $idJabatanLama))],
            'id_shift' => ['required', Rule::exists('shift', 'id_shift')->where(fn ($q) => $q->where('status', 'aktif')->orWhere('id_shift', $idShiftLama))],
            'no_hp' => ['nullable', 'string', 'regex:' . AturanAkun::POLA_NO_HP],
            'alamat' => ['nullable', 'string', 'max:500'],
            'tanggal_masuk' => ['required', 'date'],
            'status' => ['required', 'in:aktif,nonaktif'],
            'foto' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:5120'],
            'face_descriptor' => ['nullable', 'string', 'max:8000'],
            'hapus_foto' => ['nullable', 'boolean'],
        ], AturanAkun::pesan() + [
            'id_jabatan.exists' => 'Jabatan yang dipilih tidak aktif atau tidak ditemukan.',
            'id_shift.exists' => 'Shift yang dipilih tidak aktif atau tidak ditemukan.',
            'foto.mimes' => 'Foto karyawan hanya boleh berformat JPG atau PNG.',
            'foto.mimetypes' => 'Foto karyawan hanya boleh berformat JPG atau PNG.',
            'foto.max' => 'Ukuran foto karyawan maksimal 5MB.',
            'foto.uploaded' => 'Foto karyawan gagal diunggah. Pastikan ukurannya tidak melebihi batas server.',
        ]);

        // Menangani kondisi ketika foto akan disimpan atau dihapus tetapi database belum memiliki kolom foto, sehingga proses dibatalkan dengan pesan error.
        if (($request->hasFile('foto') || $request->boolean('hapus_foto')) && ! $this->kolomFotoTersedia()) {
            Toast::error('Foto karyawan belum dapat disimpan karena database belum memiliki kolom foto (fitur Face Recognition). Jalankan perintah "php artisan migrate" lalu coba lagi.');

            return back()->withInput();
        }

        // Menentukan apakah shift karyawan berubah dan apakah karyawan masih memiliki presensi yang belum selesai pada shift lamanya.
        $shiftBerubah = (int) $data['id_shift'] !== (int) $karyawan->id_shift;
        $sedangBerlangsung = $shiftBerubah && $this->karyawanSedangPresensiBerlangsung($karyawan);

        // Memperbarui data user dan data karyawan dalam satu transaksi agar perubahan tersimpan secara utuh.
        DB::transaction(function () use ($data, $karyawan) {
            $userData = [
                'nama' => $data['nama'],
                'username' => $data['username'],
                'email' => $data['email'],
                'status' => $data['status'],
            ];

            // Memperbarui password hanya apabila kolom password diisi.
            if (! empty($data['password'])) {
                $userData['password'] = Hash::make($data['password']);
            }

            // Memperbarui data akun login karyawan pada tabel user.
            $karyawan->user->update($userData);

            // Memperbarui data karyawan pada tabel karyawan.
            $karyawan->update([
                'id_jabatan' => $data['id_jabatan'],
                'id_shift' => $data['id_shift'],
                'no_hp' => $data['no_hp'] ?? null,
                'alamat' => $data['alamat'] ?? null,
                'tanggal_masuk' => $data['tanggal_masuk'],
            ]);
        });

        // Menyimpan, mengganti, atau menghapus foto referensi wajah karyawan sesuai input pengguna.
        $fotoTanpaWajah = $this->simpanFotoReferensi($request, $karyawan, (bool) ($data['hapus_foto'] ?? false));

        // Menampilkan pesan sesuai kondisi: peringatan jika wajah tidak terbaca, pemberitahuan jika presensi pada shift lama belum selesai, atau pesan sukses.
        if ($fotoTanpaWajah) {
            Toast::warning('Data karyawan diperbarui, tetapi wajah pada foto baru tidak terbaca sehingga Face Recognition belum aktif untuk karyawan ini. Unggah foto wajah yang lebih jelas.');
        } elseif ($sedangBerlangsung) {
            Toast::success('Data karyawan berhasil diperbarui. Perhatian: karyawan ini sedang dalam presensi yang belum selesai (belum presensi pulang) pada shift lamanya - periksa Riwayat Presensi setelah shift tsb berakhir, karena jadwal presensi-pulangnya kini mengikuti shift yang baru.');
        } else {
            Toast::success('Data karyawan berhasil diperbarui.');
        }

        return redirect()->route('karyawan.index');
    }

    // Menghapus data karyawan beserta akun login apabila belum memiliki riwayat presensi maupun izin.
    public function destroy(Karyawan $karyawan): RedirectResponse
    {
        // Mengambil data user yang terhubung dengan karyawan.
        $karyawan->load('user');

        // Menangani kondisi ketika karyawan sudah memiliki riwayat presensi atau izin, sehingga penghapusan dibatalkan dan pengguna diarahkan untuk menonaktifkan akun.
        if ($karyawan->presensi()->exists() || $karyawan->izin()->exists()) {
            Toast::error('Karyawan tidak dapat dihapus karena sudah memiliki riwayat presensi/izin. Nonaktifkan akunnya lewat halaman Edit (Status Akun) sebagai gantinya.');

            return back();
        }

        // Menghapus file foto wajah karyawan dari storage.
        $this->hapusFileFoto($karyawan->foto_wajah);

        // Menyimpan data karyawan dan admin pelaku sebelum penghapusan untuk keperluan pencatatan log.
        $nama = $karyawan->user->nama;
        $username = $karyawan->user->username;
        $idKaryawan = $karyawan->id_karyawan;
        $idUser = $karyawan->id_user;
        $adminPelaku = session('auth_user');

        // Menghapus akun user (data karyawan ikut terhapus) dan menangani kondisi ketika penghapusan gagal karena masih terhubung dengan data lain.
        try {
            $karyawan->user->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            Toast::error('Karyawan tidak dapat dihapus karena masih terhubung dengan data lain.');

            return back();
        }

        // Mencatat log penghapusan karyawan beserta admin pelaku dan waktu penghapusan.
        Log::info('Karyawan dihapus permanen', [
            'dihapus_oleh_id_user' => $adminPelaku['id_user'] ?? null,
            'dihapus_oleh_username' => $adminPelaku['username'] ?? null,
            'karyawan_id_karyawan' => $idKaryawan,
            'karyawan_id_user' => $idUser,
            'karyawan_nama' => $nama,
            'karyawan_username' => $username,
            'waktu' => now()->toDateTimeString(),
        ]);

        // Menampilkan pesan sukses setelah karyawan berhasil dihapus.
        Toast::success('Data karyawan berhasil dihapus.');

        // Mengarahkan pengguna ke halaman daftar karyawan setelah proses penghapusan.
        return redirect()->route('karyawan.index');
    }

    // Menentukan apakah karyawan masih memiliki presensi hari ini yang sedang berlangsung (belum presensi pulang).
    private function karyawanSedangPresensiBerlangsung(Karyawan $karyawan): bool
    {
        // Mengambil data shift karyawan yang belum dimuat.
        $karyawan->loadMissing('shift');
        $presensi = $this->presensiService->presensiHariIni($karyawan);

        // Menangani kondisi ketika karyawan belum memiliki presensi hari ini dengan mengembalikan nilai false.
        if (! $presensi) {
            return false;
        }

        // Mengambil status sedang berlangsung dari layanan presensi.
        return $this->presensiService->statusTampilan($presensi)['sedang_berlangsung'];
    }

    // Menyimpan, mengganti, atau menghapus foto referensi wajah karyawan, dan mengembalikan true jika wajah pada foto tidak terbaca.
    private function simpanFotoReferensi(Request $request, Karyawan $karyawan, bool $hapus = false): bool
    {
        // Menangani permintaan hapus foto tanpa unggahan baru dengan menghapus file serta data wajah karyawan.
        if ($hapus && ! $request->hasFile('foto')) {
            $this->hapusFileFoto($karyawan->foto_wajah);
            $karyawan->update(['foto_wajah' => null, 'face_descriptor' => null]);

            return false;
        }

        // Menangani kondisi ketika tidak ada foto yang diunggah sehingga data foto tidak diubah.
        if (! $request->hasFile('foto')) {
            return false;
        }

        // Menyimpan foto baru ke storage privat dan menyusun data deskriptor wajah dari hasil pembacaan wajah.
        $pathBaru = $request->file('foto')->store('karyawan/foto', 'presensi_private');
        $descriptor = FaceRecognition::susunDescriptor($request->input('face_descriptor'));
        $pathLama = $karyawan->foto_wajah;

        // Memperbarui data foto karyawan, dan menghapus file baru apabila penyimpanan database gagal agar tidak ada file yatim.
        try {
            $karyawan->update(['foto_wajah' => $pathBaru, 'face_descriptor' => $descriptor]);
        } catch (\Throwable $e) {
            $this->hapusFileFoto($pathBaru);

            throw $e;
        }

        // Menghapus file foto lama setelah foto baru berhasil disimpan.
        $this->hapusFileFoto($pathLama);

        // Mengembalikan true apabila deskriptor wajah tidak berhasil dibuat.
        return $descriptor === null;
    }

    // Memastikan kolom foto wajah dan deskriptor wajah sudah tersedia pada tabel karyawan.
    private function kolomFotoTersedia(): bool
    {
        return Skema::punya('karyawan', ['foto_wajah', 'face_descriptor']);
    }

    // Menghapus file foto dari storage privat apabila path foto tersedia.
    private function hapusFileFoto(?string $path): void
    {
        if ($path) {
            Storage::disk('presensi_private')->delete($path);
        }
    }

    // Mengambil ID user yang sedang login dari data sesi.
    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}