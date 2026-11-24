<?php

// Memuat controller yang menangani setiap kelompok rute pada aplikasi presensi.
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


// Mengarahkan pengguna ke halaman login ketika membuka halaman utama.
Route::get('/', fn () => redirect()->route('login'));

// Membatasi halaman login hanya untuk tamu (belum login); pengguna yang sudah login otomatis diarahkan ke halaman utama sesuai role (lihat RedirectIfAuthenticated) sehingga tombol Back dari dashboard/presensi tidak menampilkan form login lagi.
Route::middleware('guest')->group(function () {
    // Menampilkan halaman login untuk pengguna yang belum masuk ke sistem.
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    // Menangani proses login dengan pembatasan percobaan (throttle login) untuk mencegah tebakan password berulang.
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.submit');
});
// Menangani proses logout dan mengakhiri sesi pengguna.
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Membatasi akses seluruh rute di bawah ini hanya untuk pengguna yang sudah login dengan sesi valid; middleware TandaiAlphaOtomatis menandai karyawan tanpa presensi sebagai Alpha secara otomatis.
Route::middleware(['auth.session', \App\Http\Middleware\TandaiAlphaOtomatis::class])->group(function () {
    // Menampilkan halaman dashboard untuk admin; karyawan akan diarahkan ke halaman presensi.
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Membatasi akses data master (karyawan, jabatan, dan shift) hanya untuk admin.
    Route::middleware('role:admin')->group(function () {
        // Menyediakan rute pengelolaan data karyawan (daftar, detail, tambah, ubah, dan hapus).
        Route::resource('karyawan', KaryawanController::class);
        // Menyediakan rute pengelolaan data jabatan tanpa halaman detail.
        Route::resource('jabatan', JabatanController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        // Menyediakan rute pengelolaan data shift tanpa halaman detail.
        Route::resource('shift', ShiftController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    });

    // Membatasi akses presensi harian hanya untuk karyawan: menampilkan halaman presensi serta menangani presensi masuk dan pulang dengan pembatasan permintaan.
    Route::middleware('role:karyawan')->group(function () {
        Route::get('/presensi', [PresensiController::class, 'index'])->name('presensi.index');
        Route::post('/presensi/masuk', [PresensiController::class, 'masuk'])->middleware('throttle:presensi')->name('presensi.masuk');
        Route::post('/presensi/pulang', [PresensiController::class, 'pulang'])->middleware('throttle:presensi')->name('presensi.pulang');
        // Memeriksa Face Recognition dan Liveness Detection foto sebelum presensi dikirim (tidak menyimpan apa pun) dengan pembatasan permintaan tersendiri.
        Route::post('/presensi/verifikasi', [PresensiController::class, 'verifikasi'])->middleware('throttle:30,1')->name('presensi.verifikasi');
    });
    // Membatasi akses pengelolaan hari libur hanya untuk admin.
    Route::middleware('role:admin')->group(function () {
        Route::resource('hari-libur', HariLiburController::class)->only(['index', 'show', 'create', 'store', 'edit', 'update', 'destroy']);
    });
    // Menampilkan halaman riwayat presensi beserta detail presensi untuk admin dan karyawan pemilik data.
    Route::get('/riwayat-presensi', [PresensiController::class, 'riwayat'])->name('presensi.riwayat');
    Route::get('/riwayat-presensi/{presensi}/detail', [PresensiController::class, 'riwayatDetail'])->name('presensi.riwayat.detail');

    // Membatasi akses koreksi presensi (halaman edit dan proses pembaruan) hanya untuk admin.
    Route::middleware('role:admin')->group(function () {
        Route::get('/riwayat-presensi/{presensi}/edit', [PresensiController::class, 'edit'])->name('presensi.riwayat.edit');
        Route::put('/riwayat-presensi/{presensi}', [PresensiController::class, 'update'])->name('presensi.riwayat.update');
    });

    // Menampilkan foto presensi masuk atau pulang untuk admin atau karyawan pemilik presensi; parameter tipe dibatasi pada masuk dan pulang.
    Route::get('/riwayat-presensi/{presensi}/foto/{tipe}', [FileController::class, 'fotoPresensi'])
        ->whereIn('tipe', ['masuk', 'pulang'])
        ->name('presensi.foto');

    // Menampilkan foto wajah karyawan khusus untuk admin atau karyawan yang bersangkutan.
    Route::get('/foto-karyawan/{karyawan}', [FileController::class, 'fotoKaryawan'])->name('karyawan.foto');

    // Menampilkan halaman daftar pengajuan izin, sakit, cuti, dan lembur untuk admin dan karyawan.
    Route::get('/izin', [IzinController::class, 'index'])->name('izin.index');
    // Membatasi pengajuan izin, sakit, atau cuti hanya untuk karyawan, dengan pembatasan jumlah pengajuan.
    Route::middleware('role:karyawan')->group(function () {
        Route::get('/izin/ajukan', [IzinController::class, 'create'])->name('izin.create');
        Route::post('/izin', [IzinController::class, 'store'])->middleware('throttle:pengajuan')->name('izin.store');
    });
    // Membatasi pengajuan lembur hanya untuk admin.
    Route::middleware('role:admin')->group(function () {
        Route::get('/izin/ajukan-lembur', [IzinController::class, 'createLembur'])->name('izin.lembur.create');
        Route::post('/izin/lembur', [IzinController::class, 'storeLembur'])->name('izin.lembur.store');
    });
    // Menangani keputusan setuju atau tolak pengajuan dengan pembatasan permintaan; hak memutuskan diperiksa pada controller berdasarkan jenis pengajuan.
    Route::post('/izin/{izin}/setujui', [IzinController::class, 'setujui'])->middleware('throttle:keputusan')->name('izin.setujui');
    Route::post('/izin/{izin}/tolak', [IzinController::class, 'tolak'])->middleware('throttle:keputusan')->name('izin.tolak');

    // Menampilkan detail pengajuan serta menyediakan rute ubah, pembaruan, dan penghapusan pengajuan.
    Route::get('/izin/{izin}', [IzinController::class, 'show'])->name('izin.show');
    Route::get('/izin/{izin}/edit', [IzinController::class, 'edit'])->name('izin.edit');
    Route::put('/izin/{izin}', [IzinController::class, 'update'])->name('izin.update');
    Route::delete('/izin/{izin}', [IzinController::class, 'destroy'])->name('izin.destroy');

    // Menyediakan rute unduhan dan tampilan bukti pengajuan berdasarkan urutan lampiran (opsional, harus berupa angka).
    Route::get('/izin/{izin}/bukti/unduh/{urutan?}', [FileController::class, 'buktiUnduh'])->whereNumber('urutan')->name('izin.bukti.unduh');
    Route::get('/izin/{izin}/bukti/{urutan?}', [FileController::class, 'bukti'])->whereNumber('urutan')->name('izin.bukti');

    // Membatasi akses laporan rekap presensi hanya untuk admin, meliputi rekap seluruh karyawan dan rekap detail per karyawan beserta tampilan cetak dan ekspor Excel.
    Route::middleware('role:admin')->controller(LaporanController::class)->prefix('laporan')->name('laporan.')->group(function () {
        // Menampilkan rekap presensi seluruh karyawan beserta cetak dan ekspor Excel.
        Route::get('/rekap-presensi', 'rekap')->name('rekap');
        Route::get('/rekap-presensi/print', 'rekapPrint')->name('rekap.print');
        Route::get('/rekap-presensi/export', 'rekapExport')->name('rekap.export');
        // Menampilkan rekap detail satu karyawan beserta cetak dan ekspor Excel.
        Route::get('/rekap-presensi/{karyawan}', 'rekapDetail')->name('rekap.detail');
        Route::get('/rekap-presensi/{karyawan}/print', 'rekapDetailPrint')->name('rekap.detail.print');
        Route::get('/rekap-presensi/{karyawan}/export', 'rekapDetailExport')->name('rekap.detail.export');
    });

    // Menampilkan halaman profil dan menyediakan rute pembaruan data profil serta penggantian password.
    Route::get('/profil', [ProfilController::class, 'show'])->name('profil.show');
    Route::put('/profil', [ProfilController::class, 'update'])->name('profil.update');
    Route::put('/profil/password', [ProfilController::class, 'updatePassword'])->name('profil.password');

    // Membatasi akses pengaturan presensi hanya untuk admin, meliputi pengaturan selfie, radius lokasi, dan izin galeri karyawan.
    Route::middleware('role:admin')->group(function () {
        Route::get('/setting', [PengaturanController::class, 'edit'])->name('setting.edit');
        Route::put('/setting', [PengaturanController::class, 'update'])->name('setting.update');
        Route::post('/setting/izin-galeri', [PengaturanController::class, 'izinGaleri'])->name('setting.izinGaleri');
    });
});

// UJI COBA SEMENTARA (hapus blok ini beserta berkas pendukungnya setelah evaluasi selesai; daftar berkas ada pada routes/uji-coba.php): memuat halaman Uji Coba Presensi khusus admin yang hanya dapat dibuka bila UJI_COBA_AKTIF=true.
Route::middleware(['auth.session', 'role:admin'])->group(base_path('routes/uji-coba.php'));