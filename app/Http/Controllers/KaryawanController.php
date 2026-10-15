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

// Digunakan untuk mengelola data master Karyawan beserta akun login, jabatan, dan shift-nya, meliputi daftar, tambah, ubah, lihat detail, dan hapus data.
class KaryawanController extends Controller
{
    // Menentukan daftar kolom yang diizinkan untuk pengurutan data pada halaman daftar Karyawan.
    private const SORTABLE = ['nama', 'jabatan', 'shift', 'status'];

    // Digunakan untuk menyuntikkan PresensiService, dipakai memeriksa status presensi karyawan yang sedang berlangsung.
    public function __construct(private PresensiService $presensiService)
    {
    }

    // Menampilkan daftar Karyawan beserta data user, jabatan, dan shift terkait, dengan dukungan pencarian, filter jabatan/status, pengurutan, dan pagination.
    public function index(Request $request): View
    {
        // Menentukan kolom dan arah pengurutan berdasarkan input pengguna, dengan nilai default nama menaik.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'nama';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';

        // Menentukan pemetaan nama kolom pengurutan ke kolom tabel yang sesungguhnya, karena beberapa kolom berasal dari tabel relasi.
        $sortMap = [
            'nama' => 'user.nama',
            'jabatan' => 'jabatan.nama_jabatan',
            'shift' => 'shift.nama_shift',
            'status' => 'user.status',
        ];

        // Mengambil data Karyawan beserta informasi user, jabatan, dan shift, disaring berdasarkan kata kunci pencarian, jabatan, dan status jika diisi.
         /** @var \Illuminate\Pagination\LengthAwarePaginator $karyawan */
        $karyawan = Karyawan::query()
            ->select('karyawan.*')
            ->join('user', 'user.id_user', '=', 'karyawan.id_user')
            ->join('jabatan', 'jabatan.id_jabatan', '=', 'karyawan.id_jabatan')
            ->join('shift', 'shift.id_shift', '=', 'karyawan.id_shift')
            ->with(['user', 'jabatan', 'shift'])
            ->when($request->filled('q'), function ($q) use ($request) {
                // Karakter wildcard LIKE ('%' dan '_') di-escape lebih dulu lewat SearchTerm::like() agar
                // diperlakukan sebagai karakter literal, bukan wildcard SQL (lihat Temuan #4 laporan pengujian).
                $likeTerm = SearchTerm::like($request->q);
                $q->where(function ($q2) use ($likeTerm) {
                    $q2->where('user.nama', 'like', $likeTerm)
                        ->orWhere('jabatan.nama_jabatan', 'like', $likeTerm)
                        ->orWhere('shift.nama_shift', 'like', $likeTerm)
                        ->orWhere('karyawan.no_hp', 'like', $likeTerm);
                });
            })
            ->when($request->filled('jabatan'), fn ($q) => $q->where('karyawan.id_jabatan', $request->jabatan))
            ->when($request->filled('status'), fn ($q) => $q->where('user.status', $request->status))
            ->orderBy($sortMap[$sort], $dir)
            ->paginate(10);
        $karyawan = $karyawan->withQueryString();

        return view('master-data.karyawan', [
            'karyawan' => $karyawan,
            'jabatanList' => Jabatan::orderBy('nama_jabatan')->get(),
        ]);
    }

    // Menampilkan halaman form tambah Karyawan beserta daftar jabatan dan shift yang berstatus aktif.
    public function create(): View
    {
        return view('master-data.karyawan-create', [
            'jabatanList' => Jabatan::where('status', 'aktif')->orderBy('nama_jabatan')->get(),
            'shiftList' => Shift::where('status', 'aktif')->orderBy('jam_masuk')->get(),
        ]);
    }

    // Menangani proses penyimpanan data Karyawan baru beserta akun login yang menyertainya, dilakukan dalam satu transaksi database.
    public function store(Request $request): RedirectResponse
    {
        // Menyeragamkan penulisan No. HP (spasi/tanda hubung dibuang) sebelum divalidasi.
        $request->merge(['no_hp' => AturanAkun::normalisasiNoHp($request->input('no_hp'))]);

        // Memastikan data karyawan dan akun login valid, termasuk username/email unik, password 8-72 karakter (batas efektif enkripsi bcrypt),
        // serta jabatan/shift yang dipilih berstatus aktif.
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'username' => AturanAkun::username(),
            'email' => AturanAkun::email(),
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'id_jabatan' => ['required', Rule::exists('jabatan', 'id_jabatan')->where('status', 'aktif')],
            'id_shift' => ['required', Rule::exists('shift', 'id_shift')->where('status', 'aktif')],
            'no_hp' => ['nullable', 'string', 'regex:' . AturanAkun::POLA_NO_HP],
            'alamat' => ['nullable', 'string', 'max:500'],
            // Menerima tanggal masuk di masa lalu, hari ini, maupun masa depan, sehingga karyawan baru dapat dijadwalkan lebih dulu.
            'tanggal_masuk' => ['required', 'date'],
            // Status akun wajib dipilih admin saat menambah karyawan (Aktif/Nonaktif), sama seperti pada form edit.
            'status' => ['required', 'in:aktif,nonaktif'],
            // Foto karyawan = data referensi Face Recognition (hanya JPG/PNG, maks 5MB; hanya admin yang dapat mengubahnya).
            // face_descriptor = sidik wajah foto tsb hasil ekstraksi di browser admin (JSON 128 angka).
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

        // Menolak penyimpanan foto SEBELUM data apa pun disimpan bila kolom foto referensi belum ada di database (migrasi
        // belum dijalankan) - sebelumnya data karyawan sudah tersimpan lalu halaman error 500 saat menyimpan foto.
        if (($request->hasFile('foto') || $request->boolean('hapus_foto')) && ! $this->kolomFotoTersedia()) {
            Toast::error('Foto karyawan belum dapat disimpan karena database belum memiliki kolom foto (fitur Face Recognition). Jalankan perintah "php artisan migrate" lalu coba lagi.');

            return back()->withInput();
        }

        // Menyimpan data akun User dan data Karyawan sekaligus dalam satu transaksi, agar keduanya konsisten (tidak ada akun tanpa data karyawan atau sebaliknya).
        $karyawan = DB::transaction(function () use ($data) {
            $user = User::create([
                'nama' => $data['nama'],
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => 'karyawan',
                'status' => $data['status'],
            ]);

            return Karyawan::create([
                'id_user' => $user->id_user,
                'id_jabatan' => $data['id_jabatan'],
                'id_shift' => $data['id_shift'],
                'no_hp' => $data['no_hp'] ?? null,
                'alamat' => $data['alamat'] ?? null,
                'tanggal_masuk' => $data['tanggal_masuk'],
            ]);
        });

        // Menyimpan foto referensi (bila diunggah) beserta sidik wajahnya; peringatan bila wajah pada foto tidak terbaca.
        $fotoTanpaWajah = $this->simpanFotoReferensi($request, $karyawan);

        if ($fotoTanpaWajah) {
            Toast::warning('Data karyawan berhasil ditambahkan, tetapi wajah pada foto tidak terbaca sehingga Face Recognition belum aktif untuk karyawan ini. Unggah foto wajah yang lebih jelas lewat halaman Edit.');
        } else {
            Toast::success('Data karyawan berhasil ditambahkan.');
        }

        return redirect()->route('karyawan.index');
    }

    // Menampilkan halaman detail Karyawan beserta data user, jabatan, shift, dan 10 riwayat presensi terbaru.
    public function show(Karyawan $karyawan): View
    {
        $karyawan->load(['user', 'jabatan', 'shift']);

        return view('master-data.karyawan-show', [
            'item' => $karyawan,
            'riwayatPresensi' => $karyawan->presensi()->orderByDesc('tanggal')->limit(10)->get(),
        ]);
    }

    // Menampilkan halaman form edit Karyawan, dengan daftar jabatan/shift yang aktif ditambah jabatan/shift yang sedang dipakai karyawan ini walau berstatus nonaktif, agar nilai terpilih tetap tampil di dropdown.
    public function edit(Karyawan $karyawan): View
    {
        $karyawan->load(['user', 'jabatan', 'shift']);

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

    // Menangani proses pembaruan data Karyawan beserta akun login-nya, termasuk memberi peringatan bila shift diganti saat karyawan sedang dalam presensi yang belum selesai.
    public function update(Request $request, Karyawan $karyawan): RedirectResponse
    {
        $karyawan->load('user');

        // Menyeragamkan penulisan No. HP (spasi/tanda hubung dibuang) sebelum divalidasi.
        $request->merge(['no_hp' => AturanAkun::normalisasiNoHp($request->input('no_hp'))]);

        // Memastikan data karyawan dan akun login valid, dengan username/email unik (mengecualikan data ini sendiri) dan password bersifat opsional saat pembaruan.
        // Jabatan/shift harus aktif, kecuali nilai yang sedang dipakai karyawan ini (agar karyawan dengan shift nonaktif tetap bisa diedit tanpa mengganti shift).
        $idJabatanLama = $karyawan->id_jabatan;
        $idShiftLama = $karyawan->id_shift;
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'username' => AturanAkun::username($karyawan->id_user, $request->input('username') !== $karyawan->user->username),
            'email' => AturanAkun::email($karyawan->id_user),
            'password' => ['nullable', 'string', 'min:8', 'max:72'],
            'id_jabatan' => ['required', Rule::exists('jabatan', 'id_jabatan')->where(fn ($q) => $q->where('status', 'aktif')->orWhere('id_jabatan', $idJabatanLama))],
            'id_shift' => ['required', Rule::exists('shift', 'id_shift')->where(fn ($q) => $q->where('status', 'aktif')->orWhere('id_shift', $idShiftLama))],
            'no_hp' => ['nullable', 'string', 'regex:' . AturanAkun::POLA_NO_HP],
            'alamat' => ['nullable', 'string', 'max:500'],
            // Menerima tanggal masuk di masa lalu, hari ini, maupun masa depan, sehingga karyawan baru dapat dijadwalkan lebih dulu.
            'tanggal_masuk' => ['required', 'date'],
            'status' => ['required', 'in:aktif,nonaktif'],
            // Foto karyawan = data referensi Face Recognition (hanya JPG/PNG, maks 5MB; hanya admin yang dapat mengubahnya).
            // face_descriptor = sidik wajah foto tsb hasil ekstraksi di browser admin (JSON 128 angka).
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

        // Menolak penyimpanan foto SEBELUM data apa pun disimpan bila kolom foto referensi belum ada di database (migrasi
        // belum dijalankan) - sebelumnya data karyawan sudah tersimpan lalu halaman error 500 saat menyimpan foto.
        if (($request->hasFile('foto') || $request->boolean('hapus_foto')) && ! $this->kolomFotoTersedia()) {
            Toast::error('Foto karyawan belum dapat disimpan karena database belum memiliki kolom foto (fitur Face Recognition). Jalankan perintah "php artisan migrate" lalu coba lagi.');

            return back()->withInput();
        }

        // Menentukan apakah shift diganti sekaligus karyawan sedang dalam presensi yang belum selesai pada shift lamanya, untuk ditampilkan sebagai peringatan setelah data disimpan (tidak memblokir penyimpanan).
        $shiftBerubah = (int) $data['id_shift'] !== (int) $karyawan->id_shift;
        $sedangBerlangsung = $shiftBerubah && $this->karyawanSedangPresensiBerlangsung($karyawan);

        // Memperbarui data akun User dan data Karyawan sekaligus dalam satu transaksi, termasuk memperbarui password hanya jika diisi.
        DB::transaction(function () use ($data, $karyawan) {
            $userData = [
                'nama' => $data['nama'],
                'username' => $data['username'],
                'email' => $data['email'],
                'status' => $data['status'],
            ];

            // Menangani kondisi ketika password baru diisi, password disimpan dalam bentuk terenkripsi.
            if (! empty($data['password'])) {
                $userData['password'] = Hash::make($data['password']);
            }

            $karyawan->user->update($userData);

            $karyawan->update([
                'id_jabatan' => $data['id_jabatan'],
                'id_shift' => $data['id_shift'],
                'no_hp' => $data['no_hp'] ?? null,
                'alamat' => $data['alamat'] ?? null,
                'tanggal_masuk' => $data['tanggal_masuk'],
            ]);
        });

        // Memperbarui foto referensi: dihapus bila diminta, diganti bila ada foto baru; sidik wajah ikut diperbarui.
        $fotoTanpaWajah = $this->simpanFotoReferensi($request, $karyawan, (bool) ($data['hapus_foto'] ?? false));

        // Menampilkan pesan sukses beserta peringatan tambahan apabila karyawan sedang dalam presensi yang belum selesai saat shift-nya diganti.
        if ($fotoTanpaWajah) {
            Toast::warning('Data karyawan diperbarui, tetapi wajah pada foto baru tidak terbaca sehingga Face Recognition belum aktif untuk karyawan ini. Unggah foto wajah yang lebih jelas.');
        } elseif ($sedangBerlangsung) {
            Toast::success('Data karyawan berhasil diperbarui. Perhatian: karyawan ini sedang dalam presensi yang belum selesai (belum presensi pulang) pada shift lamanya - periksa Riwayat Presensi setelah shift tsb berakhir, karena jadwal presensi-pulangnya kini mengikuti shift yang baru.');
        } else {
            Toast::success('Data karyawan berhasil diperbarui.');
        }

        return redirect()->route('karyawan.index');
    }

    // Menghapus permanen data Karyawan beserta akun login-nya, hanya diizinkan apabila belum memiliki riwayat presensi/izin; jika sudah ada riwayat, disarankan menonaktifkan akun lewat halaman Edit.
    public function destroy(Karyawan $karyawan): RedirectResponse
    {
        $karyawan->load('user');

        // Memastikan karyawan belum memiliki riwayat presensi maupun izin sebelum data dihapus permanen.
        if ($karyawan->presensi()->exists() || $karyawan->izin()->exists()) {
            Toast::error('Karyawan tidak dapat dihapus karena sudah memiliki riwayat presensi/izin. Nonaktifkan akunnya lewat halaman Edit (Status Akun) sebagai gantinya.');

            return back();
        }

        // Menghapus file foto referensi dari storage agar tidak menjadi file yatim setelah data karyawan dihapus.
        $this->hapusFileFoto($karyawan->foto_wajah);

        $nama = $karyawan->user->nama;
        $username = $karyawan->user->username;
        $idKaryawan = $karyawan->id_karyawan;
        $idUser = $karyawan->id_user;
        $adminPelaku = session('auth_user');

        // Menghapus akun User (data Karyawan ikut terhapus otomatis melalui relasi foreign key ON DELETE CASCADE), dengan menangani kegagalan akibat masih terhubung dengan data lain.
        try {
            $karyawan->user->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            Toast::error('Karyawan tidak dapat dihapus karena masih terhubung dengan data lain.');

            return back();
        }

        // Mencatat log audit penghapusan permanen (siapa menghapus siapa dan kapan), sebagai jejak yang dapat ditelusuri karena penghapusan ini bersifat permanen tanpa mekanisme pemulihan.
        Log::info('Karyawan dihapus permanen', [
            'dihapus_oleh_id_user' => $adminPelaku['id_user'] ?? null,
            'dihapus_oleh_username' => $adminPelaku['username'] ?? null,
            'karyawan_id_karyawan' => $idKaryawan,
            'karyawan_id_user' => $idUser,
            'karyawan_nama' => $nama,
            'karyawan_username' => $username,
            'waktu' => now()->toDateTimeString(),
        ]);

        // Menampilkan pesan sukses setelah data berhasil dihapus.
        Toast::success('Data karyawan berhasil dihapus.');

        return redirect()->route('karyawan.index');
    }

    // Menentukan apakah karyawan sedang memiliki presensi "Sedang Berlangsung" (sudah presensi masuk, belum presensi pulang, dan shift belum berakhir), dipakai untuk memperingatkan admin sebelum shift diganti.
    private function karyawanSedangPresensiBerlangsung(Karyawan $karyawan): bool
    {
        $karyawan->loadMissing('shift');
        $presensi = $this->presensiService->presensiHariIni($karyawan);

        // Memastikan baris presensi hari ini tersedia sebelum status "sedang berlangsung" dapat ditentukan.
        if (! $presensi) {
            return false;
        }

        return $this->presensiService->statusTampilan($presensi)['sedang_berlangsung'];
    }

    // Mengambil id_user milik akun yang sedang login dari data sesi.
    // Menyimpan/mengganti/menghapus foto referensi Face Recognition seorang karyawan. Mengembalikan true bila foto baru
    // tersimpan tetapi sidik wajahnya tidak valid (wajah tidak terbaca di browser), sehingga verifikasi wajah belum aktif.
    private function simpanFotoReferensi(Request $request, Karyawan $karyawan, bool $hapus = false): bool
    {
        // Menghapus foto saat admin meminta (tanpa mengganti dengan foto baru).
        if ($hapus && ! $request->hasFile('foto')) {
            $this->hapusFileFoto($karyawan->foto_wajah);
            $karyawan->update(['foto_wajah' => null, 'face_descriptor' => null]);

            return false;
        }

        if (! $request->hasFile('foto')) {
            return false;
        }

        $pathBaru = $request->file('foto')->store('karyawan/foto', 'presensi_private');
        $descriptor = FaceRecognition::susunDescriptor($request->input('face_descriptor'));
        $pathLama = $karyawan->foto_wajah;

        try {
            $karyawan->update(['foto_wajah' => $pathBaru, 'face_descriptor' => $descriptor]);
        } catch (\Throwable $e) {
            $this->hapusFileFoto($pathBaru);

            throw $e;
        }

        // Foto lama baru dihapus setelah foto baru berhasil tersimpan.
        $this->hapusFileFoto($pathLama);

        return $descriptor === null;
    }

    // Memeriksa apakah kolom foto referensi Face Recognition (foto_wajah & face_descriptor) sudah ada di tabel karyawan.
    private function kolomFotoTersedia(): bool
    {
        return Skema::punya('karyawan', ['foto_wajah', 'face_descriptor']);
    }

    // Menghapus satu file foto referensi dari disk privat (abaikan bila path kosong).
    private function hapusFileFoto(?string $path): void
    {
        if ($path) {
            Storage::disk('presensi_private')->delete($path);
        }
    }

    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}