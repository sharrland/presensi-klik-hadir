<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\HariLiburController;
use App\Http\Controllers\IzinController;
use App\Http\Controllers\JabatanController;
use App\Http\Controllers\KaryawanController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PresensiController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ShiftController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Sistem Presensi Karyawan UMKM Restoran - Web Routes
|--------------------------------------------------------------------------
| Menyimpan seluruh rute web aplikasi presensi. Autentikasi memakai session
| guard ringan (lihat middleware EnsureAuthenticated), sedangkan pembatasan
| akses per peran memakai middleware EnsureRole ('role:admin' / 'role:karyawan').
*/

// Mengarahkan pengguna ke halaman login ketika mengakses root aplikasi.
Route::get('/', fn () => redirect()->route('login'));

// Menampilkan halaman login untuk pengguna yang belum masuk.
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
// Menangani proses autentikasi login, dibatasi per akun+IP (lihat RateLimiter 'login' di RouteServiceProvider) untuk mencegah brute force
// tanpa memblokir karyawan lain yang memakai jaringan yang sama.
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.submit');
// Menangani proses logout dan mengakhiri sesi pengguna yang sedang login.
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Membatasi middleware TandaiAlphaOtomatis (jalur cadangan penanda "Tidak
// Presensi" otomatis - lihat docblock kelasnya) agar hanya berjalan pada
// rute yang mensyaratkan sesi aktif di grup ini, bukan pada grup middleware
// global 'web' (app/Http/Kernel.php) yang berjalan di setiap request publik
// termasuk halaman /login yang belum login sama sekali.
Route::middleware(['auth.session', \App\Http\Middleware\TandaiAlphaOtomatis::class])->group(function () {
    // Menampilkan halaman dashboard untuk pengguna yang sudah login.
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Membatasi akses menu Master Data (Karyawan, Jabatan, Shift) hanya untuk role admin.
    Route::middleware('role:admin')->group(function () {
        Route::resource('karyawan', KaryawanController::class);
        Route::resource('jabatan', JabatanController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        Route::resource('shift', ShiftController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    });

    // Menyediakan fitur Presensi sesuai peran: admin mengelola Hari Libur dan
    // Riwayat Presensi, sedangkan karyawan melakukan Presensi Masuk/Pulang
    // serta melihat Riwayat Presensi miliknya sendiri.
    Route::middleware('role:karyawan')->group(function () {
        // Menampilkan halaman presensi untuk karyawan.
        Route::get('/presensi', [PresensiController::class, 'index'])->name('presensi.index');
        // Menangani proses pencatatan presensi masuk karyawan.
        // Throttle 10/menit PER AKUN (RateLimiter 'presensi'): menahan flood request otomatis, sekaligus cukup longgar untuk
        // penggunaan normal (klik ganda karena koneksi lambat) dan tidak saling memblokir karyawan satu jaringan.
        Route::post('/presensi/masuk', [PresensiController::class, 'masuk'])->middleware('throttle:presensi')->name('presensi.masuk');
        // Menangani proses pencatatan presensi pulang karyawan.
        Route::post('/presensi/pulang', [PresensiController::class, 'pulang'])->middleware('throttle:presensi')->name('presensi.pulang');
    });
    // Membatasi akses CRUD Hari Libur hanya untuk role admin.
    Route::middleware('role:admin')->group(function () {
        Route::resource('hari-libur', HariLiburController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update', 'destroy']);
    });
    // Menampilkan daftar riwayat presensi berdasarkan peran pengguna (admin melihat semua, karyawan melihat miliknya sendiri).
    Route::get('/riwayat-presensi', [PresensiController::class, 'riwayat'])->name('presensi.riwayat');
    // Menampilkan detail satu baris riwayat presensi.
    Route::get('/riwayat-presensi/{presensi}/detail', [PresensiController::class, 'riwayatDetail'])->name('presensi.riwayat.detail');

    // Menyediakan koreksi manual satu baris Presensi - Admin only. 
    // satu-satunya "jalan keluar" adalah lewat approve Izin (yang hanya bisa
    // mengubah status jadi Izin/Sakit/Cuti, tidak bisa memperbaiki jam_masuk/
    // jam_pulang) atau intervensi langsung ke database. Lihat
    // PresensiController::edit()/update() untuk detail otorisasi & validasi.
    Route::middleware('role:admin')->group(function () {
        // Menampilkan form koreksi manual satu baris presensi.
        Route::get('/riwayat-presensi/{presensi}/edit', [PresensiController::class, 'edit'])->name('presensi.riwayat.edit');
        // Menangani proses penyimpanan hasil koreksi manual presensi.
        Route::put('/riwayat-presensi/{presensi}', [PresensiController::class, 'update'])->name('presensi.riwayat.update');
    });

    // Menampilkan foto presensi masuk/pulang lewat controller (bukan
    // asset('storage/...')) supaya tidak bergantung pada symlink
    // public/storage. Lihat FileController untuk penjelasan lengkap.
    Route::get('/riwayat-presensi/{presensi}/foto/{tipe}', [FileController::class, 'fotoPresensi'])
        ->whereIn('tipe', ['masuk', 'pulang'])
        ->name('presensi.foto');

    // Menampilkan foto referensi karyawan lewat controller (privat): admin untuk semua karyawan, karyawan hanya untuk dirinya sendiri.
    Route::get('/foto-karyawan/{karyawan}', [FileController::class, 'fotoKaryawan'])->name('karyawan.foto');

    // Menyediakan pengajuan Izin & Lembur untuk kedua arah proses:
    // - Izin/Sakit/Cuti: karyawan mengajukan miliknya sendiri, admin menyetujui/menolak.
    // - Lembur: admin mengajukan untuk karyawan tertentu, karyawan tersebut yang menyetujui/menolak.
    // Kedua arah memakai halaman daftar yang sama; aksi setujui/tolak terbuka
    // untuk kedua role di sini dan controller yang menentukan siapa boleh
    // memutuskan jenis pengajuan yang mana.
    // Menampilkan daftar pengajuan Izin/Lembur berdasarkan peran pengguna.
    Route::get('/izin', [IzinController::class, 'index'])->name('izin.index');
    Route::middleware('role:karyawan')->group(function () {
        // Menampilkan form pengajuan Izin/Sakit/Cuti untuk karyawan.
        Route::get('/izin/ajukan', [IzinController::class, 'create'])->name('izin.create');
        // Menangani proses penyimpanan pengajuan Izin/Sakit/Cuti dari karyawan.
        Route::post('/izin', [IzinController::class, 'store'])->middleware('throttle:pengajuan')->name('izin.store');
    });
    Route::middleware('role:admin')->group(function () {
        // Menampilkan form pengajuan Lembur oleh admin untuk karyawan tertentu.
        Route::get('/izin/ajukan-lembur', [IzinController::class, 'createLembur'])->name('izin.lembur.create');
        // Menangani proses penyimpanan pengajuan Lembur dari admin.
        Route::post('/izin/lembur', [IzinController::class, 'storeLembur'])->name('izin.lembur.store');
    });
    // Menangani proses persetujuan pengajuan Izin/Lembur.
    Route::post('/izin/{izin}/setujui', [IzinController::class, 'setujui'])->middleware('throttle:keputusan')->name('izin.setujui');
    // Menangani proses penolakan pengajuan Izin/Lembur.
    Route::post('/izin/{izin}/tolak', [IzinController::class, 'tolak'])->middleware('throttle:keputusan')->name('izin.tolak');

    // Menampilkan detail serta menyediakan edit/hapus pengajuan Izin/Lembur -
    // hanya boleh selama status masih Menunggu, dan hanya oleh pihak yang
    // mengajukan (lihat authorizeEdit()).
    Route::get('/izin/{izin}', [IzinController::class, 'show'])->name('izin.show');
    Route::get('/izin/{izin}/edit', [IzinController::class, 'edit'])->name('izin.edit');
    Route::put('/izin/{izin}', [IzinController::class, 'update'])->name('izin.update');
    Route::delete('/izin/{izin}', [IzinController::class, 'destroy'])->name('izin.destroy');

    // Menampilkan lampiran bukti izin/sakit/cuti lewat controller (bukan
    // asset('storage/...')) supaya tidak bergantung pada symlink
    // public/storage. izin.bukti = preview inline (dipakai modal),
    // izin.bukti.unduh = paksa download dengan nama file asli. Lihat FileController.
    // Satu pengajuan boleh memiliki hingga 3 bukti; {urutan} (mulai 0, opsional) memilih bukti yang dibuka/diunduh.
    Route::get('/izin/{izin}/bukti/unduh/{urutan?}', [FileController::class, 'buktiUnduh'])->whereNumber('urutan')->name('izin.bukti.unduh');
    Route::get('/izin/{izin}/bukti/{urutan?}', [FileController::class, 'bukti'])->whereNumber('urutan')->name('izin.bukti');

    // Membatasi akses menu Laporan (rekap presensi, cetak, dan ekspor) hanya untuk role admin.
    Route::middleware('role:admin')->controller(LaporanController::class)->prefix('laporan')->name('laporan.')->group(function () {
        // Menampilkan rekap presensi seluruh karyawan.
        Route::get('/rekap-presensi', 'rekap')->name('rekap');
        // Menampilkan rekap presensi seluruh karyawan dalam format cetak.
        Route::get('/rekap-presensi/print', 'rekapPrint')->name('rekap.print');
        // Menyediakan ekspor data rekap presensi seluruh karyawan.
        Route::get('/rekap-presensi/export', 'rekapExport')->name('rekap.export');
        // Menampilkan rekap presensi detail untuk satu karyawan.
        Route::get('/rekap-presensi/{karyawan}', 'rekapDetail')->name('rekap.detail');
        // Menampilkan rekap presensi detail satu karyawan dalam format cetak.
        Route::get('/rekap-presensi/{karyawan}/print', 'rekapDetailPrint')->name('rekap.detail.print');
        // Menyediakan ekspor data rekap presensi detail satu karyawan.
        Route::get('/rekap-presensi/{karyawan}/export', 'rekapDetailExport')->name('rekap.detail.export');
    });

    // Menyediakan halaman Profil, berlaku untuk semua pengguna yang sudah login apa pun perannya.
    Route::get('/profil', [ProfilController::class, 'show'])->name('profil.show');
    Route::put('/profil', [ProfilController::class, 'update'])->name('profil.update');
    Route::put('/profil/password', [ProfilController::class, 'updatePassword'])->name('profil.password');

    // Membatasi akses halaman Pengaturan hanya untuk role admin.
    Route::middleware('role:admin')->group(function () {
        Route::get('/setting', [PengaturanController::class, 'edit'])->name('setting.edit');
        Route::put('/setting', [PengaturanController::class, 'update'])->name('setting.update');
        // Menangani pemberian/pencabutan izin akses "Pilih dari Galeri" saat presensi - dipindahkan
        // ke halaman Setting Presensi (sebelumnya per-karyawan di halaman Edit Karyawan) - lihat
        // PengaturanController::izinGaleri() dan Karyawan::bolehGaleri().
        Route::post('/setting/izin-galeri', [PengaturanController::class, 'izinGaleri'])->name('setting.izinGaleri');
    });
});

use App\Http\Controllers\VerifikasiWajahLamaController;
 
    Route::get('/setting/verifikasi-wajah-lama', [VerifikasiWajahLamaController::class, 'index'])->name('verifikasi-wajah-lama.index');
    Route::get('/setting/verifikasi-wajah-lama/daftar', [VerifikasiWajahLamaController::class, 'daftar'])->name('verifikasi-wajah-lama.daftar');
    Route::post('/setting/verifikasi-wajah-lama', [VerifikasiWajahLamaController::class, 'simpan'])->name('verifikasi-wajah-lama.simpan');