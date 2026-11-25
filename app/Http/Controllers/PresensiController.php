<?php

namespace App\Http\Controllers;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Models\Presensi;
use App\Models\Shift;
use App\Services\PresensiService;
use App\Support\ArsipFoto;
use App\Support\FaceRecognition;
use App\Support\KompresiGambar;
use App\Support\Liveness;
use App\Support\VerifikasiPresensi;
use App\Support\ImageHash;
use App\Support\LiburMendadak;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

// Digunakan untuk menangani presensi karyawan, meliputi tampilan presensi hari ini, presensi masuk dan pulang dengan validasi foto, lokasi, dan wajah, serta riwayat presensi.
class PresensiController extends Controller
{
    // Menyediakan layanan presensi untuk menentukan status, jadwal, dan pencatatan presensi.
    public function __construct(private PresensiService $presensiService)
    {
    }

    // Menampilkan halaman presensi hari ini untuk karyawan yang sedang login beserta status dan kondisi tombol presensi.
    public function index(): View
    {
        // Mengambil data karyawan yang sedang login beserta presensi hari ini.
        $karyawan = $this->currentKaryawan();
        $presensi = $this->presensiService->presensiHariIni($karyawan);

        // Menampilkan data presensi, kondisi presensi masuk dan pulang, status libur/izin/lembur, pengaturan presensi, dan status tampilan hari ini.
        return view('presensi.presensi-saya', [
            'karyawan' => $karyawan,
            'presensi' => $presensi,
            'bisaMasuk' => $this->presensiService->bisaPresensiMasuk($karyawan, $presensi),
            'bisaPulang' => $this->presensiService->bisaPresensiPulang($karyawan, $presensi),
            'sudahMasuk' => $this->presensiService->sudahMasuk($presensi),
            'sudahPulang' => $this->presensiService->sudahPulang($presensi),
            'statusSudahDitentukan' => $this->presensiService->statusSudahDitentukan($presensi, $karyawan),
            'sedangLiburAtauIzin' => $this->presensiService->sedangLiburAtauIzinDisetujui($karyawan),
            'pesanLiburAtauIzin' => $this->presensiService->pesanLiburAtauIzin($karyawan),
            'sedangDalamIzinJam' => $this->presensiService->sedangDalamIzinJamDisetujui($karyawan, $presensi),
            'sedangDalamLembur' => $this->presensiService->sedangDalamLemburDisetujui($karyawan, $presensi),
            'izinJamSampaiAkhirShiftDisetujui' => $this->presensiService->izinJamSampaiAkhirShiftDisetujui($karyawan, $presensi),
            'lemburDisetujuiHariIni' => $this->presensiService->lemburDisetujui($karyawan, $presensi),
            'shiftSudahLewat' => $this->presensiService->shiftSudahLewat($karyawan),
            'shiftEfektif' => $this->presensiService->shiftEfektifUntuk($karyawan, $presensi),
            'pengaturan' => Pengaturan::aktif(),
            // Menerbitkan tantangan Liveness Detection acak sekali pakai untuk halaman ini; hanya bila foto selfie diaktifkan karena liveness memeriksa video kamera yang dipakai mengambil foto.
            'liveness' => Pengaturan::aktif()->gunakan_foto_selfie ? Liveness::terbitkan() : null,
            // Menyertakan pengaturan verifikasi wajib untuk form presensi: apakah syaratnya berlaku, apakah karyawan sudah memiliki foto referensi wajah, dan alamat pemeriksaan awal.
            'verifikasi' => [
                'wajib' => Pengaturan::aktif()->gunakan_foto_selfie && VerifikasiPresensi::wajib(),
                'adaReferensi' => FaceRecognition::uraiDescriptor($karyawan->face_descriptor) !== null,
                'bolehGaleri' => $karyawan->bolehGaleri(),
                'url' => route('presensi.verifikasi'),
            ],
            'bolehGaleri' => $karyawan->bolehGaleri(),
            'statusTampilan' => $presensi
                ? $this->presensiService->statusTampilan($presensi)['status']
                : $this->presensiService->statusLiveBelumPresensi($karyawan, $presensi),
            'izinJamHariIni' => $this->presensiService->izinJamDisetujuiUntukTanggal(
                $karyawan,
                $presensi?->tanggal ?? $this->presensiService->tanggalAcuan($karyawan->shift, Carbon::now())
            ),
        ]);
    }

    // Memeriksa Face Recognition dan Liveness Detection foto yang baru diambil sebelum presensi dikirim, agar tombol presensi hanya aktif ketika hasilnya dapat diverifikasi (bukan Tidak Dapat Diverifikasi) dan foto galeri belum pernah digunakan.
    // Pemeriksaan ini tidak mengonsumsi tantangan liveness sehingga pengiriman presensi tetap dinilai ulang oleh server; bila ditolak, tantangan baru diterbitkan untuk pengambilan foto berikutnya.
    // Hasil penilaian (status dan jarak wajah) tidak dikirim ke browser agar tidak diberitahukan kepada karyawan saat presensi; hanya pesan peringatan yang dikirim ketika presensi ditolak.
    public function verifikasi(Request $request): JsonResponse
    {
        $request->validate([
            'face_descriptor' => ['nullable', 'string', 'max:20000'],
            'liveness' => ['nullable', 'string', 'max:20000'],
            'sumber_foto' => ['nullable', 'in:kamera,galeri'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], $this->pesanValidasiFoto());

        $karyawan = $this->currentKaryawan();
        $galeri = $request->input('sumber_foto') !== 'kamera';
        $hasil = VerifikasiPresensi::periksa(
            $karyawan->face_descriptor,
            $request->input('face_descriptor'),
            $request->input('liveness'),
            true,
            $galeri ? 'galeri' : 'kamera',
            false,
            $karyawan->bolehGaleri(),
            $galeri && $this->fotoGaleriPernahDipakai($request, $karyawan)
        );

        return response()->json([
            'lolos' => ! $hasil['ditolak'],
            'pesan' => $hasil['pesan'],
            // Menerbitkan tantangan liveness baru hanya untuk foto kamera yang ditolak karena foto galeri tidak memakai liveness.
            'tantangan_baru' => (! $hasil['ditolak'] || $galeri) ? null : Liveness::terbitkan(),
        ]);
    }

    // Menangani proses presensi masuk karyawan setelah seluruh validasi status, jadwal, foto, lokasi, dan wajah terpenuhi.
    public function masuk(Request $request): JsonResponse|RedirectResponse
    {
        // Mengambil data karyawan yang sedang login beserta presensi hari ini.
        $karyawan = $this->currentKaryawan();
        $presensi = $this->presensiService->presensiHariIni($karyawan);

        // Menangani kondisi ketika karyawan sudah melakukan presensi masuk hari ini.
        if ($this->presensiService->sudahMasuk($presensi)) {
            return $this->balas($request, false, 'Anda sudah melakukan presensi masuk hari ini.', 'sudah_tercatat');
        }

        // Menangani kondisi ketika status hari ini sudah ditentukan (misalnya izin, sakit, atau cuti) sehingga presensi masuk tidak dapat dilakukan.
        if ($this->presensiService->statusSudahDitentukan($presensi, $karyawan)) {
            return $this->balas($request, false, "Presensi masuk tidak dapat dilakukan karena status hari ini tercatat sebagai {$presensi->status}. Hubungi admin jika tidak sesuai.");
        }

        // Menangani kondisi ketika karyawan sedang libur atau memiliki izin yang telah disetujui.
        if ($this->presensiService->sedangLiburAtauIzinDisetujui($karyawan)) {
            return $this->balas($request, false, $this->presensiService->pesanLiburAtauIzin($karyawan));
        }

        // Memastikan waktu presensi masuk sudah dibuka dan shift belum berakhir.
        if (! $this->presensiService->bisaPresensiMasuk($karyawan, $presensi)) {
            return $this->balas($request, false, $this->presensiService->shiftSudahLewat($karyawan)
                ? 'Shift telah berakhir, sehingga presensi masuk tidak dapat dilakukan. Silakan hubungi admin jika Anda sebenarnya masuk kerja.'
                : 'Belum waktunya untuk presensi masuk.');
        }

        // Memastikan foto dan lokasi sesuai pengaturan presensi sebelum data disimpan.
        ['lat' => $lat, 'lon' => $lon, 'error' => $error, 'kode' => $kodeError] = $this->validasiLokasiFoto($request, $karyawan);
        if ($error) {
            return $this->balas($request, false, $error, $kodeError);
        }

        // Menilai Face Recognition dan Liveness Detection sebelum foto disimpan; presensi tetap diterima untuk status Terverifikasi, Tidak Terverifikasi, Lolos, maupun Tidak Lolos (hasilnya hanya dicatat dan tidak diberitahukan kepada karyawan), sedangkan status Tidak Dapat Diverifikasi ditolak (kecuali VERIFIKASI_WAJIB dimatikan) dan tantangan baru dikirim agar karyawan dapat mengulangi pengambilan foto.
        // Foto galeri (khusus karyawan dengan izin galeri yang masih berlaku) hanya dinilai Face Recognition-nya dan ditolak bila foto sudah pernah digunakan, sedangkan liveness tidak dipakai dan tidak diberi status.
        $sumberAwal = $this->tentukanSumberFoto($request);
        $fotoLama = $sumberAwal === 'galeri' && $this->fotoGaleriPernahDipakai($request, $karyawan);
        $verifikasi = VerifikasiPresensi::periksa($karyawan->face_descriptor, $request->input('face_descriptor'), $request->input('liveness'), $request->hasFile('foto'), $sumberAwal, true, $karyawan->bolehGaleri(), $fotoLama);
        if ($verifikasi['ditolak']) {
            return $this->balas($request, false, $verifikasi['pesan'], 'verifikasi', ['tantangan_baru' => $sumberAwal === 'galeri' ? null : Liveness::terbitkan()]);
        }

        // Menyimpan foto presensi masuk ke storage privat apabila foto dikirim.
        $fotoPath = $request->hasFile('foto') ? $request->file('foto')->store('presensi/masuk', 'presensi_private') : null;
        // Mengecilkan dan mengompres foto yang baru disimpan (sisi terpanjang dan kualitas dari config/foto.php) agar penyimpanan hemat; bila kompresi gagal, foto asli tetap dipakai.
        if ($fotoPath) {
            $fotoPath = KompresiGambar::kompresBerkasTersimpan('presensi_private', $fotoPath, (int) config('foto.sisi_presensi', 800), (int) config('foto.mutu_presensi', 72), (int) config('foto.target_presensi_kb', 100) * 1024);
        }

        // Menentukan sumber foto (kamera atau galeri) berdasarkan data yang dikirim.
        $sumberFoto = $this->tentukanSumberFoto($request);

        // Menghitung kode hash foto dan memeriksa apakah foto mirip dengan foto presensi sebelumnya.
        ['hash' => $hashFoto, 'mirip' => $fotoMirip] = $fotoPath
            ? $this->hitungKemiripanFoto($karyawan, $fotoPath)
            : ['hash' => null, 'mirip' => false];

        // Menentukan status pengenalan wajah lalu menyimpan presensi masuk ke dalam tabel presensi.
        try {
            // Memakai hasil Face Recognition dan Liveness Detection yang sudah dinilai sebelum foto disimpan.
            [$statusWajah, $jarakWajah] = $verifikasi['wajah'];
            [$statusLiveness, $tantanganLiveness] = $verifikasi['liveness'];
            $presensi = $this->presensiService->presensiMasuk($karyawan, $fotoPath, $lat, $lon, $sumberFoto, $hashFoto, $fotoMirip, $statusWajah, $jarakWajah, $statusLiveness, $tantanganLiveness);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // Menangani kondisi ketika presensi tersimpan ganda akibat permintaan bersamaan, dengan menghapus foto yang baru diunggah.
            $this->hapusFotoPresensi($fotoPath);

            return $this->balas($request, false, 'Presensi masuk gagal disimpan karena ada permintaan lain yang terkirim bersamaan. Silakan muat ulang halaman untuk melihat status terbaru.', 'sudah_tercatat');
        } catch (\Illuminate\Database\QueryException $e) {
            // Menangani kondisi ketika penyimpanan gagal karena gangguan database, dengan menghapus foto dan mencatat log error.
            $this->hapusFotoPresensi($fotoPath);
            Log::error('Presensi masuk gagal disimpan: ' . $e->getMessage(), ['id_karyawan' => $karyawan->id_karyawan]);

            return $this->balas($request, false, 'Presensi masuk gagal disimpan karena terjadi gangguan pada server. Silakan coba lagi; bila berulang, hubungi admin.');
        }

        // Memastikan foto yang diunggah adalah foto yang benar-benar tercatat; jika tidak, foto dihapus karena presensi sudah tercatat sebelumnya.
        if (! $this->penyimpananIniYangTercatat($fotoPath, $presensi->foto_masuk)) {
            $this->hapusFotoPresensi($fotoPath);

            return $this->balas($request, false, 'Presensi masuk Anda sudah tercatat sebelumnya. Silakan muat ulang halaman untuk melihat status terbaru.', 'sudah_tercatat');
        }

        // Mengembalikan pesan sukses presensi masuk beserta informasi keterlambatan apabila terlambat.
        return $this->balas($request, true, $presensi->status === 'Terlambat'
            ? "Presensi masuk tercatat. Anda terlambat {$presensi->menit_terlambat} menit."
            : 'Presensi masuk berhasil dicatat.');
    }

    // Menangani proses presensi pulang karyawan setelah seluruh validasi status, jadwal, foto, lokasi, dan wajah terpenuhi.
    public function pulang(Request $request): JsonResponse|RedirectResponse
    {
        // Mengambil data karyawan yang sedang login beserta presensi hari ini.
        $karyawan = $this->currentKaryawan();
        $presensi = $this->presensiService->presensiHariIni($karyawan);

        // Menangani kondisi ketika karyawan sudah melakukan presensi pulang hari ini.
        if ($this->presensiService->sudahPulang($presensi)) {
            return $this->balas($request, false, 'Anda sudah melakukan presensi pulang hari ini.', 'sudah_tercatat');
        }

        // Menangani kondisi ketika status hari ini sudah ditentukan sehingga presensi pulang tidak dapat dilakukan.
        if ($this->presensiService->statusSudahDitentukan($presensi, $karyawan)) {
            return $this->balas($request, false, "Presensi pulang tidak bisa dilakukan karena status hari ini sudah tercatat sebagai {$presensi->status}. Hubungi admin jika tidak sesuai.");
        }

        // Menangani kondisi ketika karyawan sedang libur atau memiliki izin yang telah disetujui.
        if ($this->presensiService->sedangLiburAtauIzinDisetujui($karyawan)) {
            return $this->balas($request, false, $this->presensiService->pesanLiburAtauIzin($karyawan));
        }

        // Memastikan waktu presensi pulang sudah dibuka.
        if (! $this->presensiService->bisaPresensiPulang($karyawan, $presensi)) {
            return $this->balas($request, false, 'Belum waktunya untuk presensi pulang.');
        }

        // Memastikan foto dan lokasi sesuai pengaturan presensi sebelum data disimpan.
        ['lat' => $lat, 'lon' => $lon, 'error' => $error, 'kode' => $kodeError] = $this->validasiLokasiFoto($request, $karyawan);
        if ($error) {
            return $this->balas($request, false, $error, $kodeError);
        }

        // Menilai Face Recognition dan Liveness Detection sebelum foto disimpan; presensi tetap diterima untuk status Terverifikasi, Tidak Terverifikasi, Lolos, maupun Tidak Lolos (hasilnya hanya dicatat dan tidak diberitahukan kepada karyawan), sedangkan status Tidak Dapat Diverifikasi ditolak (kecuali VERIFIKASI_WAJIB dimatikan) dan tantangan baru dikirim agar karyawan dapat mengulangi pengambilan foto.
        // Foto galeri (khusus karyawan dengan izin galeri yang masih berlaku) hanya dinilai Face Recognition-nya dan ditolak bila foto sudah pernah digunakan, sedangkan liveness tidak dipakai dan tidak diberi status.
        $sumberAwal = $this->tentukanSumberFoto($request);
        $fotoLama = $sumberAwal === 'galeri' && $this->fotoGaleriPernahDipakai($request, $karyawan);
        $verifikasi = VerifikasiPresensi::periksa($karyawan->face_descriptor, $request->input('face_descriptor'), $request->input('liveness'), $request->hasFile('foto'), $sumberAwal, true, $karyawan->bolehGaleri(), $fotoLama);
        if ($verifikasi['ditolak']) {
            return $this->balas($request, false, $verifikasi['pesan'], 'verifikasi', ['tantangan_baru' => $sumberAwal === 'galeri' ? null : Liveness::terbitkan()]);
        }

        // Menyimpan foto presensi pulang ke storage privat apabila foto dikirim.
        $fotoPath = $request->hasFile('foto') ? $request->file('foto')->store('presensi/pulang', 'presensi_private') : null;
        // Mengecilkan dan mengompres foto yang baru disimpan (sisi terpanjang dan kualitas dari config/foto.php) agar penyimpanan hemat; bila kompresi gagal, foto asli tetap dipakai.
        if ($fotoPath) {
            $fotoPath = KompresiGambar::kompresBerkasTersimpan('presensi_private', $fotoPath, (int) config('foto.sisi_presensi', 800), (int) config('foto.mutu_presensi', 72), (int) config('foto.target_presensi_kb', 100) * 1024);
        }

        // Menentukan sumber foto (kamera atau galeri) berdasarkan data yang dikirim.
        $sumberFoto = $this->tentukanSumberFoto($request);

        // Menghitung kode hash foto dan memeriksa apakah foto mirip dengan foto presensi sebelumnya.
        ['hash' => $hashFoto, 'mirip' => $fotoMirip] = $fotoPath
            ? $this->hitungKemiripanFoto($karyawan, $fotoPath)
            : ['hash' => null, 'mirip' => false];

        // Menentukan status pengenalan wajah lalu menyimpan presensi pulang ke dalam tabel presensi.
        try {
            // Memakai hasil Face Recognition dan Liveness Detection yang sudah dinilai sebelum foto disimpan.
            [$statusWajah, $jarakWajah] = $verifikasi['wajah'];
            [$statusLiveness, $tantanganLiveness] = $verifikasi['liveness'];
            $presensiTerbaru = $this->presensiService->presensiPulang($karyawan, $fotoPath, $lat, $lon, $sumberFoto, $hashFoto, $fotoMirip, $statusWajah, $jarakWajah, $statusLiveness, $tantanganLiveness);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // Menangani kondisi ketika presensi tersimpan ganda akibat permintaan bersamaan, dengan menghapus foto yang baru diunggah.
            $this->hapusFotoPresensi($fotoPath);

            return $this->balas($request, false, 'Presensi pulang gagal disimpan karena ada permintaan lain yang terkirim bersamaan. Silakan muat ulang halaman untuk melihat status terbaru.', 'sudah_tercatat');
        } catch (\Illuminate\Database\QueryException $e) {
            // Menangani kondisi ketika penyimpanan gagal karena gangguan database, dengan menghapus foto dan mencatat log error.
            $this->hapusFotoPresensi($fotoPath);
            Log::error('Presensi pulang gagal disimpan: ' . $e->getMessage(), ['id_karyawan' => $karyawan->id_karyawan]);

            return $this->balas($request, false, 'Presensi pulang gagal disimpan karena terjadi gangguan pada server. Silakan coba lagi; bila berulang, hubungi admin.');
        }

        // Memastikan foto yang diunggah adalah foto yang benar-benar tercatat; jika tidak, foto dihapus karena presensi sudah tercatat sebelumnya.
        if (! $this->penyimpananIniYangTercatat($fotoPath, $presensiTerbaru->foto_pulang)) {
            $this->hapusFotoPresensi($fotoPath);

            return $this->balas($request, false, 'Presensi pulang Anda sudah tercatat sebelumnya. Silakan muat ulang halaman untuk melihat status terbaru.', 'sudah_tercatat');
        }

        // Mengembalikan pesan sukses presensi pulang beserta peringatan apabila belum ada presensi masuk.
        return $this->balas($request, true, $presensiTerbaru->jam_masuk === null
            ? 'Presensi pulang berhasil dicatat, namun Anda belum melakukan presensi masuk hari ini. Silakan hubungi admin jika diperlukan.'
            : 'Presensi pulang berhasil dicatat.');
    }

    // Memvalidasi foto selfie, sumber foto, akurasi GPS, dan radius lokasi sesuai pengaturan presensi, lalu mengembalikan koordinat atau pesan penolakan.
    private function validasiLokasiFoto(Request $request, Karyawan $karyawan): array
    {
        // Mengambil pengaturan presensi yang sedang aktif.
        $pengaturan = Pengaturan::aktif();

        // Menangani kebijakan foto selfie: foto wajib dikirim, dan foto dari galeri hanya diterima apabila karyawan memiliki izin galeri.
        if ($pengaturan->gunakan_foto_selfie) {
            $request->validate(
                ['foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']],
                $this->pesanValidasiFoto()
            );

            if ($this->tentukanSumberFoto($request) === 'galeri' && ! $karyawan->bolehGaleri()) {
                return $this->tolakPresensi(
                    $karyawan,
                    'galeri',
                    'Foto dari galeri belum diizinkan. Silakan ambil foto melalui kamera atau hubungi admin untuk mendapatkan izin.'
                );
            }
        } elseif ($request->hasFile('foto')) {
            // Memastikan foto yang dikirim secara opsional tetap berupa gambar yang valid.
            $request->validate(
                ['foto' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120']],
                $this->pesanValidasiFoto()
            );
        }

        // Menyiapkan koordinat yang akan disimpan apabila radius lokasi diaktifkan.
        $lat = null;
        $lon = null;

        // Menangani kebijakan radius lokasi: memastikan koordinat terbaca, akurasi GPS memadai, dan posisi berada dalam radius presensi.
        if ($pengaturan->gunakan_radius_lokasi) {
            $request->validate([
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                'accuracy' => ['required', 'numeric', 'min:0'],
            ], [
                'latitude.required' => 'Lokasi GPS tidak terbaca. Aktifkan izin lokasi lalu tekan "Perbarui Lokasi".',
                'longitude.required' => 'Lokasi GPS tidak terbaca. Aktifkan izin lokasi lalu tekan "Perbarui Lokasi".',
                'accuracy.required' => 'Lokasi GPS tidak terbaca. Aktifkan izin lokasi lalu tekan "Perbarui Lokasi".',
            ]);

            // Mengubah koordinat dan akurasi GPS menjadi angka desimal.
            $lat = (float) $request->latitude;
            $lon = (float) $request->longitude;
            $accuracy = (float) $request->accuracy;

            // Menolak presensi apabila akurasi GPS melebihi batas 150 meter.
            $batasAkurasiMeter = 150;
            if ($accuracy > $batasAkurasiMeter) {
                return $this->tolakPresensi(
                    $karyawan,
                    'akurasi',
                    'Akurasi GPS terlalu rendah (±'.round($accuracy).' m, batas '.$batasAkurasiMeter.' m). Pindah ke area terbuka, lalu tekan "Perbarui Lokasi".',
                    ['akurasi' => round($accuracy)]
                );
            }

            // Menghitung jarak posisi karyawan dari titik presensi dan radius yang diizinkan.
            $jarak = $pengaturan->jarakDariLokasi($lat, $lon);
            $radius = $pengaturan->radiusMeter();

            // Mencatat peringatan (maksimal sekali per jam) apabila radius aktif tetapi titik acuan belum diatur.
            if ($jarak === null && \Illuminate\Support\Facades\Cache::add('log-titik-acuan-kosong', 1, 3600)) {
                Log::warning('Radius lokasi presensi aktif tetapi titik acuan (latitude/longitude) belum diatur: presensi tidak dibatasi lokasi.');
            }

            // Menolak presensi apabila posisi berada di luar radius presensi.
            if ($jarak !== null && $jarak > $radius) {
                $jarakTampil = (int) ceil($jarak);
                $radiusTampil = (int) round($radius);
                $konteks = ['jarak' => $jarakTampil, 'radius' => $radiusTampil, 'akurasi' => round($accuracy)];

                // Menangani kondisi ketika akurasi GPS belum cukup untuk memastikan posisi berada di luar radius.
                if ($jarak - $accuracy <= $radius) {
                    return $this->tolakPresensi(
                        $karyawan,
                        'lokasi_batas',
                        "Posisi Anda sekitar {$jarakTampil} m dari titik presensi (batas {$radiusTampil} m), tetapi akurasi GPS ±".round($accuracy).' m belum cukup untuk memastikan Anda di dalam radius. Tunggu hingga akurasi membaik, lalu tekan "Perbarui Lokasi".',
                        $konteks
                    );
                }

                // Menolak presensi dengan pesan bahwa karyawan berada di luar radius presensi.
                return $this->tolakPresensi(
                    $karyawan,
                    'lokasi_luar',
                    "Anda berada di luar radius presensi, sekitar {$jarakTampil} m dari titik presensi (batas {$radiusTampil} m). Mendekatlah ke lokasi kerja, lalu tekan \"Perbarui Lokasi\".",
                    $konteks
                );
            }
        }

        // Mengembalikan koordinat hasil validasi tanpa pesan kesalahan.
        return ['lat' => $lat, 'lon' => $lon, 'error' => null, 'kode' => null];
    }

    // Memastikan foto yang diunggah sama dengan foto yang tercatat pada presensi.
    private function penyimpananIniYangTercatat(?string $fotoPath, ?string $fotoTersimpan): bool
    {
        return $fotoPath === null || $fotoPath === $fotoTersimpan;
    }

    // Menghapus file foto presensi dari storage privat apabila path tersedia.
    private function hapusFotoPresensi(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        // Menghapus foto dan mencatat peringatan apabila penghapusan file gagal.
        try {
            Storage::disk('presensi_private')->delete($path);
        } catch (\Throwable $e) {
            Log::warning('Foto presensi yatim gagal dihapus: ' . $e->getMessage());
        }
    }

    // Mencatat log penolakan presensi lalu mengembalikan pesan kesalahan beserta kodenya.
    private function tolakPresensi(Karyawan $karyawan, string $kode, string $pesan, array $konteks = []): array
    {
        Log::info('Presensi ditolak', ['id_karyawan' => $karyawan->id_karyawan, 'kode' => $kode] + $konteks);

        return ['lat' => null, 'lon' => null, 'error' => $pesan, 'kode' => $kode];
    }

    // Menyediakan pesan validasi untuk input foto presensi.
    private function pesanValidasiFoto(): array
    {
        return [
            'foto.required' => 'Foto selfie wajib diambil sebelum presensi.',
            'foto.uploaded' => 'Foto gagal diunggah karena ukurannya melebihi batas. Pilih foto yang lebih kecil atau ambil foto baru.',
            'foto.image' => 'File yang dipilih bukan gambar. Pilih foto berformat JPG, PNG, atau WEBP.',
            'foto.mimes' => 'Format foto tidak didukung. Gunakan format JPG, PNG, atau ambil foto melalui kamera.',
            'foto.max' => 'Ukuran foto terlalu besar (maksimal 5 MB). Pilih foto lain atau ambil ulang lewat kamera.',
        ];
    }

    // Menentukan sumber foto presensi (kamera atau galeri) berdasarkan klaim pengguna dan pemeriksaan data EXIF foto.
    private function tentukanSumberFoto(Request $request): ?string
    {
        if (! $request->hasFile('foto')) {
            return null;
        }

        // Menentukan klaim sumber foto dari input, dan menganggap foto sebagai galeri apabila foto kamera ternyata memiliki data EXIF.
        $klaim = $request->input('sumber_foto') === 'kamera' ? 'kamera' : 'galeri';

        if ($klaim === 'kamera' && $this->fotoMemilikiExif($request->file('foto')->getRealPath() ?: null)) {
            return 'galeri';
        }

        return $klaim;
    }

    // Memeriksa apakah foto memiliki data EXIF yang menandakan foto bukan hasil langsung dari kamera.
    private function fotoMemilikiExif(?string $path): bool
    {
        if (! $path || ! function_exists('exif_read_data')) {
            return false;
        }

        // Membaca data EXIF foto dan menangani kondisi ketika pembacaan gagal.
        try {
            $exif = @exif_read_data($path, 'IFD0', false);
        } catch (\Throwable $e) {
            return false;
        }

        // Memastikan hasil pembacaan EXIF berupa data yang valid.
        if (! is_array($exif)) {
            return false;
        }

        // Menganggap foto memiliki EXIF apabila terdapat data merek, model, atau waktu pengambilan perangkat.
        foreach (['Make', 'Model', 'DateTimeOriginal', 'DateTime'] as $kunci) {
            if (! empty($exif[$kunci])) {
                return true;
            }
        }

        return false;
    }

    // Mengembalikan hasil proses presensi dalam bentuk JSON untuk permintaan AJAX atau berupa redirect dengan pesan toast.
    private function balas(Request $request, bool $berhasil, string $pesan, ?string $kode = null, array $tambahan = []): JsonResponse|RedirectResponse
    {
        // Menangani permintaan AJAX dengan respons JSON; pesan sukses ditampilkan melalui toast sedangkan kegagalan dikembalikan dengan status 422.
        if ($request->expectsJson()) {
            if ($berhasil) {
                Toast::success($pesan);

                return response()->json(['ok' => true, 'message' => $pesan]);
            }

            return response()->json(['ok' => false, 'message' => $pesan, 'kode' => $kode] + $tambahan, 422);
        }

        // Menampilkan pesan sukses atau error melalui toast lalu mengarahkan pengguna kembali ke halaman sebelumnya.
        $berhasil ? Toast::success($pesan) : Toast::error($pesan);

        return back();
    }

    // Menghitung kode hash foto dan memeriksa kemiripannya dengan foto presensi karyawan sebelumnya untuk mendeteksi pemakaian foto yang sama.
    private function hitungKemiripanFoto(Karyawan $karyawan, string $fotoPath): array
    {

        // Mengambil lokasi file foto pada storage privat dan menghitung kode hash visualnya.
        /** @var \Illuminate\Filesystem\FilesystemAdapter $diskPresensiPrivate */
        $diskPresensiPrivate = Storage::disk('presensi_private');
        $pathAbsolut = $diskPresensiPrivate->path($fotoPath);
        $hash = ImageHash::hitung($pathAbsolut);

        // Menangani kondisi ketika hash foto tidak dapat dihitung dengan mengembalikan nilai kosong.
        if ($hash === null) {
            return ['hash' => null, 'mirip' => false];
        }

        // Menentukan apakah foto baru mirip dengan salah satu foto sebelumnya.
        return ['hash' => $hash, 'mirip' => $this->hashPernahDipakai($karyawan, $hash)];
    }

    // Memeriksa apakah foto dari galeri yang baru dipilih sudah pernah digunakan pada presensi karyawan sebelumnya (foto lama); dihitung dari berkas unggahan sebelum foto disimpan, dan bernilai false bila hash foto tidak dapat dihitung.
    private function fotoGaleriPernahDipakai(Request $request, Karyawan $karyawan): bool
    {
        // Memastikan foto dikirim sebelum hash dihitung.
        if (! $request->hasFile('foto')) {
            return false;
        }

        return $this->hashPernahDipakai($karyawan, ImageHash::hitung($request->file('foto')->getRealPath() ?: ''));
    }

    // Membandingkan hash foto dengan seluruh hash foto presensi masuk dan pulang milik karyawan sebelumnya; bernilai true bila ada yang mirip (jarak Hamming <= ImageHash::AMBANG_MIRIP).
    private function hashPernahDipakai(Karyawan $karyawan, ?string $hash): bool
    {
        // Menangani kondisi ketika hash foto tidak dapat dihitung dengan menganggap foto belum pernah dipakai.
        if ($hash === null) {
            return false;
        }

        // Mengambil seluruh hash foto presensi masuk dan pulang milik karyawan sebelumnya sebagai pembanding.
        $riwayatHash = Presensi::where('id_karyawan', $karyawan->id_karyawan)
            ->where(function ($query) {
                $query->whereNotNull('phash_foto_masuk')->orWhereNotNull('phash_foto_pulang');
            })
            ->get(['phash_foto_masuk', 'phash_foto_pulang'])
            ->flatMap(fn ($p) => [$p->phash_foto_masuk, $p->phash_foto_pulang])
            ->filter()
            ->values();

        return $riwayatHash->contains(fn ($hashLama) => ImageHash::mirip($hash, $hashLama));
    }

    // Menampilkan riwayat presensi dalam bentuk tabel dengan pencarian, filter status dan tanggal, pengurutan, serta navigasi halaman; karyawan hanya melihat data miliknya.
    public function riwayat(Request $request): View
    {
        // Mengambil role pengguna dari sesi login.
        $role = session('auth_user')['role'];

        // Menentukan kolom dan arah pengurutan berdasarkan parameter permintaan, dengan nilai bawaan tanggal terbaru; pengurutan nama hanya tersedia untuk admin karena kolom Nama hanya tampil untuk admin.
        $sortAllowed = ['tanggal', 'shift', 'jam_masuk', 'jam_pulang', 'status'];
        if ($role === 'admin') {
            $sortAllowed[] = 'nama';
        }
        $sort = in_array($request->input('sort'), $sortAllowed, true) ? $request->input('sort') : 'tanggal';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        // Menentukan filter status yang dipilih, termasuk status Libur yang dihitung dari status tampilan.
        $statusFilter = $request->filled('status') ? $request->input('status') : null;
        $filterLibur = $statusFilter === 'Libur';

        // Mengambil data presensi beserta informasi karyawan, user, dan shift.
        $query = Presensi::with(['karyawan.user', 'shift'])
            // Menyediakan filter berdasarkan rentang tanggal.
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('tanggal', '>=', $request->dari))
            ->when($request->filled('sampai'), fn ($q) => $q->whereDate('tanggal', '<=', $request->sampai));

        // Menyaring data berdasarkan status mentah yang mungkin sesuai dengan status filter terpilih.
        $statusMentahKandidat = [
            'Hadir' => ['Hadir'], 'Terlambat' => ['Terlambat'], 'Izin' => ['Izin'],
            'Sakit' => ['Sakit'], 'Cuti' => ['Cuti'], 'Libur' => ['Izin', 'Sakit', 'Cuti'],
        ];
        if (is_string($statusFilter) && isset($statusMentahKandidat[$statusFilter])) {
            $query->whereIn('status', $statusMentahKandidat[$statusFilter]);
        }

        // Mengurutkan berdasarkan nama karyawan melalui subquery pada tabel user, nama shift melalui subquery, atau berdasarkan kolom lain secara langsung.
        if ($sort === 'nama') {
            $query->orderBy(
                Karyawan::join('user', 'user.id_user', '=', 'karyawan.id_user')
                    ->select('user.nama')
                    ->whereColumn('karyawan.id_karyawan', 'presensi.id_karyawan'),
                $dir
            );
        } elseif ($sort === 'shift') {
            $query->orderBy(
                Shift::select('nama_shift')->whereColumn('shift.id_shift', 'presensi.id_shift'),
                $dir
            );
        } else {
            $query->orderBy($sort, $dir);
        }
        // Menambahkan pengurutan tanggal terbaru dan ID presensi sebagai pengurutan lanjutan agar hasil konsisten.
        if ($sort !== 'tanggal') {
            $query->orderByDesc('tanggal');
        }
        $query->orderByDesc('id_presensi');

        // Membatasi tampilan data untuk non-admin hanya pada presensi milik karyawan yang sedang login.
        if ($role !== 'admin') {
            $query->where('id_karyawan', $this->currentKaryawan()->id_karyawan);
        }

        // Menentukan label alternatif status dan kata kunci pencarian untuk proses penyaringan.
        $statusLabel = ['Alpha' => 'Tidak Presensi'];
        $term = $request->filled('q') ? trim((string) $request->q) : null;

        // Menyiapkan penyimpanan sementara data libur mendadak agar tidak diambil berulang untuk karyawan yang sama.
        $liburMendadakCache = [];

        // Menangani kondisi ketika pencarian atau filter status digunakan: data diambil lengkap lalu disaring karena status tampilan dihitung di sisi aplikasi.
        if (($term !== null && $term !== '') || $statusFilter) {
            // Mengambil seluruh presensi kandidat dan menghitung status tampilan setiap data.
            $kandidat = (clone $query)->get();

            $kandidat->each(function (Presensi $p) use (&$liburMendadakCache) {
                $p->status_tampilan = $this->statusTampilanEfektif($p, $liburMendadakCache);
            });

            // Mengambil izin atau sakit per jam yang disetujui untuk kandidat sebagai bahan pencarian keterangan.
            $izinJamMap = ($term !== null && $term !== '')
                ? Izin::whereIn('jenis', ['Izin', 'Sakit'])
                    ->where('durasi', 'Jam')
                    ->where('status', 'Disetujui')
                    ->whereIn('id_karyawan', $kandidat->pluck('id_karyawan')->unique()->values())
                    ->orderByDesc('id_izin')
                    ->get()
                    ->groupBy(fn (Izin $izin) => $izin->id_karyawan.'_'.$izin->tanggal_mulai->toDateString())
                    ->map(fn ($grup) => $grup->first())
                : collect();

            // Menyaring data berdasarkan filter status dan kata kunci pada keterangan, status, shift, nama karyawan (khusus admin), dan tanggal.
            $cocok = $kandidat->filter(function (Presensi $p) use ($term, $role, $statusLabel, $izinJamMap, $statusFilter, $filterLibur) {
                // Menerapkan filter status Libur atau status tampilan yang dipilih.
                if ($filterLibur) {
                    if (! str_starts_with((string) $p->status_tampilan, 'Libur')) {
                        return false;
                    }
                } elseif ($statusFilter && (string) $p->status_tampilan !== $statusFilter) {
                    return false;
                }

                // Menerima seluruh data yang lolos filter status apabila tidak ada kata kunci pencarian.
                if ($term === null || $term === '') {
                    return true;
                }

                // Mencocokkan kata kunci dengan keterangan, status, nama shift, dan nama karyawan.
                if (stripos((string) $p->keterangan, $term) !== false) {
                    return true;
                }
                if (stripos($p->status, $term) !== false) {
                    return true;
                }
                if (isset($statusLabel[$p->status]) && stripos($statusLabel[$p->status], $term) !== false) {
                    return true;
                }
                if (stripos((string) $p->status_tampilan, $term) !== false) {
                    return true;
                }
                if (stripos($p->shift->nama_shift ?? '', $term) !== false) {
                    return true;
                }
                if ($role === 'admin' && stripos($p->karyawan->user->nama ?? '', $term) !== false) {
                    return true;
                }

                // Mencocokkan kata kunci dengan format tanggal yang tampil pada halaman.
                if (stripos($p->tanggal->translatedFormat('d M Y'), $term) !== false) {
                    return true;
                }
                if (stripos($p->tanggal->translatedFormat('d F Y'), $term) !== false) {
                    return true;
                }

                // Mencocokkan kata kunci dengan keterangan otomatis, kecuali pada izin penuh yang keterangannya berasal dari pengajuan.
                $izinJamPrefetched = $izinJamMap->get($p->id_karyawan.'_'.$p->tanggal->toDateString());
                $isIzinPenuhUntukPencarian = in_array($p->status, ['Izin', 'Sakit', 'Cuti'], true) && ! $izinJamPrefetched;

                if (! $isIzinPenuhUntukPencarian) {
                    $keteranganTampilan = $this->keteranganOtomatisUntukPencarian($p, $izinJamPrefetched);
                    if ($keteranganTampilan && stripos($keteranganTampilan, $term) !== false) {
                        return true;
                    }
                }

                return false;
            })->values();

            // Membentuk navigasi halaman secara manual dengan 15 data per halaman untuk hasil yang telah disaring.
            $halaman = max(1, (int) $request->input('page', 1));
            $perHalaman = 15;
            $presensi = new \Illuminate\Pagination\LengthAwarePaginator(
                $cocok->forPage($halaman, $perHalaman)->values(),
                $cocok->count(),
                $perHalaman,
                $halaman,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            // Menangani kondisi tanpa pencarian dan filter status: pembagian halaman dilakukan langsung pada query database dengan 15 data per halaman.
            /** @var \Illuminate\Pagination\LengthAwarePaginator $presensi */
            $presensi = $query->paginate(15);
            $presensi = $presensi->withQueryString();
        }

        // Menghitung status tampilan, keterangan sebagian hari, izin per jam, dan keterangan pulang lebih awal untuk setiap presensi pada halaman.
        $presensi->getCollection()->each(function (Presensi $p) use (&$liburMendadakCache) {
            $p->status_tampilan = $this->statusTampilanEfektif($p, $liburMendadakCache);

            $izinJam = $this->izinJamDisetujuiUntuk($p);

            $p->status_sebagian_hari = $izinJam ? "{$izinJam->jenis} Sebagian Hari" : null;

            $p->izin_jam_tampilan = $izinJam;

            $p->pulang_awal = $this->presensiService->pulangAwal($p);

            // Mengosongkan status untuk presensi sementara (izin per jam) pada tanggal yang belum tiba.
            $isJagaJagaSebagianHari = in_array($p->status, ['Izin', 'Sakit'], true) && $p->jam_masuk === null && $izinJam;
            if ($isJagaJagaSebagianHari && $p->tanggal->isFuture()) {
                $p->status_tampilan = null;
            }
        });

        // Menampilkan halaman riwayat presensi beserta role dan kondisi pengurutan.
        // Menyertakan ringkasan pembersihan foto berkala untuk kartu informasi di atas tabel, hanya untuk admin.
        return view('presensi.riwayat', [
            'presensi' => $presensi,
            'role' => $role,
            'sort' => $sort,
            'dir' => $dir,
            'ringkasanArsip' => $role === 'admin' ? ArsipFoto::ringkasan() : null,
        ]);
    }

    // Mengambil data izin penuh dan hari libur milik karyawan dengan memanfaatkan penyimpanan sementara agar tidak diambil berulang.
    private function muatLiburMendadak(Karyawan $karyawan, array &$cache): array
    {
        if (! isset($cache[$karyawan->id_karyawan])) {
            $cache[$karyawan->id_karyawan] = [
                'izin' => LiburMendadak::izinPenuhDisetujuiUntuk($karyawan),
                'libur' => HariLibur::daftarUntuk($karyawan),
            ];
        }

        return $cache[$karyawan->id_karyawan];
    }

    // Menentukan status tampilan efektif presensi, termasuk kondisi Alpha pada izin per jam dan penggantian status oleh libur mendadak.
    private function statusTampilanEfektif(Presensi $p, array &$liburMendadakCache): string
    {
        ['status' => $statusTampilan, 'sedang_berlangsung' => $sedangBerlangsung] = $this->presensiService->statusTampilan($p);

        // Menentukan status Alpha ketika presensi izin/sakit tidak memiliki jam masuk dan tidak sedang berlangsung, padahal terdapat izin per jam.
        if (in_array($p->status, ['Izin', 'Sakit'], true) && $p->jam_masuk === null && ! $sedangBerlangsung
            && $this->presensiService->adaIzinJamDisetujuiUntukTanggal($p->karyawan, $p->tanggal)) {
            $statusTampilan = 'Alpha';
        }

        // Menentukan status libur mendadak apabila tanggal presensi bertepatan dengan hari libur atau izin penuh yang berlaku.
        if (in_array($statusTampilan, ['Izin', 'Sakit', 'Cuti'], true)) {
            $cache = $this->muatLiburMendadak($p->karyawan, $liburMendadakCache);
            $liburMendadak = LiburMendadak::overrideUntukTanggal($p->tanggal, $cache['izin'], $cache['libur']);
            if ($liburMendadak) {
                $statusTampilan = "Libur {$liburMendadak->jenis_libur}";
            }
        }

        return $statusTampilan;
    }

    // Menampilkan halaman detail satu presensi untuk admin atau karyawan pemilik presensi.
    public function riwayatDetail(Presensi $presensi): View
    {
        $role = session('auth_user')['role'];

        // Membatasi akses detail non-admin hanya untuk presensi milik karyawan yang sedang login.
        if ($role !== 'admin') {
            abort_unless($presensi->id_karyawan === $this->currentKaryawan()->id_karyawan, 403);
        }

        // Mengambil data presensi beserta informasi karyawan, user, jabatan, dan shift.
        $presensi->load(['karyawan.user', 'karyawan.jabatan', 'shift']);

        // Menampilkan halaman detail beserta data tambahan hasil perhitungan status dan keterangan presensi.
        return view('presensi.riwayat-detail', array_merge(
            ['presensi' => $presensi, 'role' => $role],
            $this->dataDetailPresensi($presensi)
        ));
    }

    // Menyusun keterangan otomatis presensi sebagai bahan pencarian, dengan memprioritaskan keterangan manual.
    private function keteranganOtomatisUntukPencarian(Presensi $presensi, ?Izin $izinJamPrefetched): ?string
    {
        $jamMasukTarget = $presensi->jadwal_masuk ?? $this->presensiService->jadwal($presensi->shift, $presensi->tanggal)['jam_masuk_target'];
        $jamPulangTarget = $presensi->jadwal_pulang ?? $this->presensiService->jadwal($presensi->shift, $presensi->tanggal)['jam_pulang_target'];
        $jamPulangTarget = $this->presensiService->jamPulangTargetEfektif($presensi, $jamPulangTarget);

        ['sedang_berlangsung' => $sedangBerlangsung] = $this->presensiService->statusTampilan($presensi);

        $keteranganOtomatis = $this->presensiService->keteranganPresensiOtomatis($presensi, $jamMasukTarget, $jamPulangTarget, $sedangBerlangsung, $izinJamPrefetched);

        return $presensi->keterangan ?: $keteranganOtomatis;
    }

    // Menyusun data tambahan halaman detail presensi, meliputi status tampilan, keterangan otomatis, keterangan lembur, dan informasi libur mendadak.
    private function dataDetailPresensi(Presensi $presensi): array
    {
        // Menentukan apakah presensi berstatus izin, sakit, atau cuti.
        $isIzinStatus = in_array($presensi->status, ['Izin', 'Sakit', 'Cuti'], true);

        // Mengambil pengajuan izin yang disetujui dan berlaku pada tanggal presensi apabila presensi berstatus izin, sakit, atau cuti.
        $izinTerkait = $isIzinStatus
            ? Izin::whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
                ->where('id_karyawan', $presensi->id_karyawan)
                ->where('status', 'Disetujui')
                ->whereDate('tanggal_mulai', '<=', $presensi->tanggal)
                ->whereDate('tanggal_selesai', '>=', $presensi->tanggal)
                ->latest('id_izin')
                ->first()
            : null;

        // Menyiapkan nilai awal status tampilan dan keterangan yang akan dihitung.
        $keteranganOtomatis = null;
        $keteranganLembur = null;
        $statusTampilan = $presensi->status;
        $sedangBerlangsung = false;
        $statusSebagianHari = null;

        // Menentukan apakah pengajuan berupa izin atau sakit per jam (sebagian hari) beserta jenis yang ditampilkan.
        $isIzinJamSebagianHari = false;
        $jenisIzinTampilan = $presensi->status;

        if ($isIzinStatus && $izinTerkait && $izinTerkait->durasi === 'Jam') {
            $isIzinJamSebagianHari = true;
            $jenisIzinTampilan = "{$izinTerkait->jenis} Sebagian Hari";
        }

        // Menentukan apakah presensi merupakan izin penuh yang tidak memerlukan perhitungan keterangan otomatis.
        $isIzinPenuh = $isIzinStatus && ! $isIzinJamSebagianHari;

        // Menghitung status tampilan, keterangan otomatis, dan keterangan lembur untuk presensi selain izin penuh.
        if (! $isIzinPenuh) {
            $jamMasukTarget = $presensi->jadwal_masuk ?? $this->presensiService->jadwal($presensi->shift, $presensi->tanggal)['jam_masuk_target'];
            $jamPulangTarget = $presensi->jadwal_pulang ?? $this->presensiService->jadwal($presensi->shift, $presensi->tanggal)['jam_pulang_target'];
            $jamPulangTarget = $this->presensiService->jamPulangTargetEfektif($presensi, $jamPulangTarget);

            ['status' => $statusTampilan, 'sedang_berlangsung' => $sedangBerlangsung] = $this->presensiService->statusTampilan($presensi);

            // Menentukan status Alpha ketika presensi izin/sakit tidak memiliki jam masuk dan tidak sedang berlangsung.
            if ($isIzinStatus && $presensi->jam_masuk === null && ! $sedangBerlangsung) {
                $statusTampilan = 'Alpha';
            }

            // Menentukan izin per jam yang berlaku beserta keterangan sebagian hari.
            $izinJam = $isIzinJamSebagianHari ? $izinTerkait : $this->izinJamDisetujuiUntuk($presensi);
            $statusSebagianHari = $izinJam ? "{$izinJam->jenis} Sebagian Hari" : null;

            // Mengosongkan status dan memakai keterangan izin per jam apabila izin sebagian hari belum tiba; selain itu keterangan disusun otomatis.
            if ($isIzinJamSebagianHari && $presensi->tanggal->isFuture()) {
                $statusTampilan = null;
                $keteranganOtomatis = $this->presensiService->kalimatIzinJam($izinJam);
            } else {
                $keteranganOtomatis = $this->presensiService->keteranganPresensiOtomatis($presensi, $jamMasukTarget, $jamPulangTarget, $sedangBerlangsung, $izinJam);
            }
            // Menyusun keterangan lembur otomatis untuk presensi tersebut.
            $keteranganLembur = $this->keteranganLemburOtomatis($presensi, $sedangBerlangsung);
        }

        // Menyiapkan informasi libur mendadak yang akan ditampilkan pada halaman detail.
        $infoLiburMendadak = null;
        // Memeriksa apakah izin penuh berpotensi terdampak libur mendadak, lalu menyusun informasi yang akan ditampilkan.
        if ($isIzinPenuh && $izinTerkait && \App\Support\LiburMendadak::berpotensiTerdampak($izinTerkait)) {
            $daftarLibur = \App\Models\HariLibur::daftarUntuk($presensi->karyawan);
            $infoLiburMendadak = \App\Support\LiburMendadak::pesanUntuk($izinTerkait, $daftarLibur);
        }

        // Mengembalikan data status tampilan, keterangan otomatis, keterangan lembur, dan informasi izin atau libur mendadak.
        return [
            'isIzin' => $isIzinPenuh,
            'izinTerkait' => $izinTerkait,
            'isIzinJamSebagianHari' => $isIzinJamSebagianHari,
            'jenisIzinTampilan' => $jenisIzinTampilan,
            'keteranganOtomatis' => $keteranganOtomatis,
            'keteranganTampilan' => $isIzinPenuh ? null : ($presensi->keterangan ?: $keteranganOtomatis),
            'keteranganLembur' => $keteranganLembur,
            'statusTampilan' => $statusTampilan,
            'sedangBerlangsung' => $sedangBerlangsung,
            'statusSebagianHari' => $statusSebagianHari,
            'infoLiburMendadak' => $infoLiburMendadak,
        ];
    }

    // Menampilkan halaman form koreksi presensi untuk admin beserta pilihan status dan kondisi data yang tidak dapat diubah.
    public function edit(Presensi $presensi): View
    {
        // Mengambil data presensi beserta informasi karyawan, user, jabatan, dan shift.
        $presensi->load(['karyawan.user', 'karyawan.jabatan', 'shift']);

        $detail = $this->dataDetailPresensi($presensi);

        // Membatasi koreksi: presensi izin, sakit, dan cuti tidak dapat dikoreksi melalui halaman ini.
        abort_if($detail['isIzin'], 403, 'Baris Izin/Sakit/Cuti tidak dikoreksi lewat halaman ini.');

        // Menampilkan halaman koreksi beserta daftar status; jam yang sudah memiliki foto presensi ditandai hanya baca.
        return view('presensi.riwayat-edit', array_merge(
            ['presensi' => $presensi],
            $detail,
            [
                'statusList' => [
                    'Hadir' => 'Hadir',
                    'Terlambat' => 'Terlambat',
                    'Alpha' => 'Tidak Presensi',
                ],
                'masukReadonly' => (bool) $presensi->foto_masuk,
                'pulangReadonly' => (bool) $presensi->foto_pulang,
            ]
        ));
    }

    // Memperbarui (mengoreksi) data presensi berdasarkan hasil validasi, termasuk status, jam masuk, jam pulang, menit terlambat, dan keterangan.
    public function update(Request $request, Presensi $presensi): RedirectResponse
    {
        // Membatasi koreksi: presensi izin, sakit, dan cuti tidak dapat dikoreksi melalui halaman ini.
        abort_if(
            $this->dataDetailPresensi($presensi)['isIzin'],
            403,
            'Baris Izin/Sakit/Cuti tidak dikoreksi lewat halaman ini.'
        );

        // Memastikan status valid serta tanggal dan jam masuk atau pulang diisi secara berpasangan dengan format yang benar.
        $data = $request->validate([
            'status' => ['required', 'in:Hadir,Terlambat,Alpha'],
            'jam_masuk_tanggal' => ['nullable', 'date', 'required_with:jam_masuk_jam'],
            'jam_masuk_jam' => ['nullable', 'date_format:H:i', 'required_with:jam_masuk_tanggal'],
            'jam_pulang_tanggal' => ['nullable', 'date', 'required_with:jam_pulang_jam'],
            'jam_pulang_jam' => ['nullable', 'date_format:H:i', 'required_with:jam_pulang_tanggal'],
            'menit_terlambat' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ], [
            'jam_masuk_tanggal.required_with' => 'Tanggal jam masuk wajib diisi kalau jamnya diisi.',
            'jam_masuk_jam.required_with' => 'Jam masuk wajib diisi kalau tanggalnya diisi.',
            'jam_masuk_jam.date_format' => 'Format jam masuk harus HH:mm (WIB), mis. 08:30.',
            'jam_pulang_tanggal.required_with' => 'Tanggal jam pulang wajib diisi kalau jamnya diisi.',
            'jam_pulang_jam.required_with' => 'Jam pulang wajib diisi kalau tanggalnya diisi.',
            'jam_pulang_jam.date_format' => 'Format jam pulang harus HH:mm (WIB), mis. 17:00.',
            'menit_terlambat.max' => 'Menit terlambat tidak boleh lebih dari 1440 menit (24 jam).',
            'keterangan.max' => 'Keterangan maksimal 1000 karakter.',
        ]);

        // Menentukan jam yang tidak boleh diubah karena sudah memiliki foto presensi, lalu menyusun jam masuk dan jam pulang yang baru.
        $masukReadonly = (bool) $presensi->foto_masuk;
        $pulangReadonly = (bool) $presensi->foto_pulang;

        $jamMasuk = $masukReadonly
            ? $presensi->jam_masuk
            : ((($data['jam_masuk_tanggal'] ?? null) && ($data['jam_masuk_jam'] ?? null))
                ? Carbon::parse("{$data['jam_masuk_tanggal']} {$data['jam_masuk_jam']}")
                : null);
        $jamPulang = $pulangReadonly
            ? $presensi->jam_pulang
            : ((($data['jam_pulang_tanggal'] ?? null) && ($data['jam_pulang_jam'] ?? null))
                ? Carbon::parse("{$data['jam_pulang_tanggal']} {$data['jam_pulang_jam']}")
                : null);

        // Memastikan jam pulang tidak lebih awal dari jam masuk.
        if ($jamMasuk && $jamPulang && $jamPulang->lessThan($jamMasuk)) {
            return back()->withInput()->withErrors([
                'jam_pulang_jam' => 'Jam pulang tidak boleh lebih awal dari jam masuk.',
            ]);
        }

        // Memvalidasi jam masuk (jika belum memiliki foto): wajib untuk status Hadir atau Terlambat, kosong untuk status Alpha, dan harus pada tanggal presensi.
        if (! $masukReadonly) {
            if (in_array($data['status'], ['Hadir', 'Terlambat'], true) && ! $jamMasuk) {
                return back()->withInput()->withErrors([
                    'jam_masuk_jam' => 'Jam masuk wajib diisi untuk status Hadir atau Terlambat.',
                ]);
            }

            if ($data['status'] === 'Alpha' && $jamMasuk) {
                return back()->withInput()->withErrors([
                    'jam_masuk_jam' => 'Status Alpha (Tidak Presensi) berarti karyawan tidak presensi masuk - kosongkan jam masuk, atau ubah statusnya.',
                ]);
            }

            // Memastikan tanggal jam masuk sama dengan tanggal presensi.
            if ($jamMasuk && ! $jamMasuk->isSameDay($presensi->tanggal)) {
                return back()->withInput()->withErrors([
                    'jam_masuk_tanggal' => 'Tanggal jam masuk harus sama dengan tanggal baris presensi ini ('.$presensi->tanggal->toDateString().').',
                ]);
            }
        }

        // Memastikan tanggal jam pulang sama dengan tanggal presensi atau hari berikutnya.
        if (! $pulangReadonly && $jamPulang) {
            $selisihHari = $presensi->tanggal->copy()->startOfDay()->diffInDays($jamPulang->copy()->startOfDay(), false);
            if ($selisihHari < 0 || $selisihHari > 1) {
                return back()->withInput()->withErrors([
                    'jam_pulang_tanggal' => 'Tanggal jam pulang harus sama dengan tanggal baris presensi ini ('.$presensi->tanggal->toDateString().') atau esoknya.',
                ]);
            }
        }

        // Memastikan menit terlambat diisi minimal 1 untuk status Terlambat, dan bernilai 0 untuk status lainnya.
        if ($data['status'] === 'Terlambat' && (int) ($data['menit_terlambat'] ?? 0) < 1) {
            return back()->withInput()->withErrors([
                'menit_terlambat' => 'Menit terlambat wajib diisi minimal 1 untuk status Terlambat.',
            ]);
        }
        $menitTerlambat = $data['status'] === 'Terlambat' ? (int) $data['menit_terlambat'] : 0;

        // Menyusun keterangan dari input pengguna, atau secara otomatis apabila keterangan tidak diisi.
        $keterangan = filled($data['keterangan'] ?? null)
            ? $data['keterangan']
            : $this->keteranganOtomatisKoreksi($presensi, $data['status'], $jamMasuk, $jamPulang, $menitTerlambat);

        // Menyusun data koreksi beserta pencatat koreksi dan waktu koreksi apabila kolom jejak audit tersedia.
        $atributKoreksi = [
            'status' => $data['status'],
            'jam_masuk' => $jamMasuk,
            'jam_pulang' => $jamPulang,
            'menit_terlambat' => $menitTerlambat,
            'keterangan' => $keterangan,
        ];
        // Menambahkan jejak audit koreksi (pelaku dan waktu) apabila kolom tersedia pada database.
        if (\App\Support\Skema::punya('presensi', ['dikoreksi_oleh', 'dikoreksi_pada'])) {
            $atributKoreksi['dikoreksi_oleh'] = $request->session()->get('auth_user.id_user');
            $atributKoreksi['dikoreksi_pada'] = Carbon::now();
        }
        $presensi->update($atributKoreksi);

        // Menampilkan pesan sukses setelah presensi berhasil dikoreksi.
        Toast::success('Data presensi berhasil dikoreksi.');

        // Mengarahkan pengguna ke halaman detail presensi setelah proses koreksi.
        return redirect()->route('presensi.riwayat.detail', $presensi);
    }

    // Menyusun keterangan otomatis hasil koreksi dengan menghitung presensi sementara berdasarkan data koreksi tanpa menyimpannya.
    private function keteranganOtomatisKoreksi(Presensi $presensi, string $status, ?Carbon $jamMasuk, ?Carbon $jamPulang, int $menitTerlambat): string
    {
        // Membuat data presensi sementara (tidak disimpan) sebagai bahan perhitungan keterangan.
        $sementara = new Presensi([
            'id_karyawan' => $presensi->id_karyawan,
            'id_shift' => $presensi->id_shift,
            'tanggal' => $presensi->tanggal,
            'jam_masuk' => $jamMasuk,
            'jam_pulang' => $jamPulang,
            'menit_terlambat' => $menitTerlambat,
            'status' => $status,
            'jadwal_masuk' => $presensi->jadwal_masuk,
            'jadwal_pulang' => $presensi->jadwal_pulang,
        ]);
        $sementara->setRelation('shift', $presensi->shift);

        // Menghitung keterangan otomatis dari data presensi sementara, atau memakai keterangan bawaan apabila belum tersedia.
        $detail = $this->dataDetailPresensi($sementara);

        return $detail['keteranganOtomatis'] ?? "Status diubah menjadi {$status} lewat Koreksi Presensi.";
    }

    // Mengambil pengajuan izin atau sakit per jam yang disetujui pada tanggal presensi.
    private function izinJamDisetujuiUntuk(Presensi $presensi): ?Izin
    {
        return Izin::whereIn('jenis', ['Izin', 'Sakit'])
            ->where('durasi', 'Jam')
            ->where('id_karyawan', $presensi->id_karyawan)
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $presensi->tanggal)
            ->latest('id_izin')
            ->first();
    }

    // Menyusun keterangan lembur otomatis berdasarkan pengajuan lembur yang disetujui pada tanggal presensi.
    private function keteranganLemburOtomatis(Presensi $presensi, bool $sedangBerlangsung): string
    {
        // Mengambil pengajuan lembur yang disetujui pada tanggal presensi.
        $izinLembur = Izin::where('id_karyawan', $presensi->id_karyawan)
            ->where('jenis', 'Lembur')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $presensi->tanggal)
            ->first();

        // Menangani kondisi ketika tidak ada lembur dengan mengembalikan keterangan tidak ada lembur.
        if (! $izinLembur) {
            return 'Tidak ada lembur.';
        }

        // Mengambil rentang jam dan alasan lembur.
        $rentang = $izinLembur->rentangLembur();
        $alasan = $izinLembur->alasan ?: 'tidak ada alasan yang dicantumkan';

        // Menentukan kata kerja sesuai kondisi presensi: akan melakukan jika masih berlangsung, atau telah melakukan jika sudah selesai.
        $kataKerja = $sedangBerlangsung ? 'Akan melakukan' : 'Telah melakukan';

        if (! $rentang) {
            return "{$kataKerja} lembur (durasi belum ditentukan) karena {$alasan}.";
        }

        // Menghitung durasi lembur dalam jam dan menit, termasuk lembur yang melewati tengah malam.
        $mulai = Carbon::createFromFormat('H:i', $rentang['mulai']);
        $selesai = Carbon::createFromFormat('H:i', $rentang['selesai']);
        if ($selesai->lessThanOrEqualTo($mulai)) {
            $selesai->addDay();
        }

        $menit = $mulai->diffInMinutes($selesai);
        $jam = intdiv($menit, 60);
        $sisaMenit = $menit % 60;

        return "{$kataKerja} lembur selama {$jam} jam {$sisaMenit} menit karena {$alasan}.";
    }

    // Mengambil data karyawan milik pengguna yang sedang login beserta shift dan jabatan.
    private function currentKaryawan(): Karyawan
    {
        return Karyawan::where('id_user', $this->currentUserId())->with(['shift', 'jabatan'])->firstOrFail();
    }

    // Mengambil ID user yang sedang login dari data sesi.
    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}