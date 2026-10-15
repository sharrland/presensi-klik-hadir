<?php

namespace App\Http\Controllers;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Models\Presensi;
use App\Models\Shift;
use App\Services\PresensiService;
use App\Support\FaceRecognition;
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

// Digunakan untuk mengelola presensi masuk/pulang karyawan, riwayat presensi, detail presensi, dan koreksi manual presensi oleh admin.
class PresensiController extends Controller
{
    // Digunakan untuk menyuntikkan PresensiService sebagai tempat seluruh aturan bisnis presensi dijalankan.
    public function __construct(private PresensiService $presensiService)
    {
    }

    // Menampilkan halaman Presensi milik karyawan yang sedang login: status hari ini beserta tombol Presensi Masuk/Pulang.
    public function index(): View
    {
        $karyawan = $this->currentKaryawan();
        $presensi = $this->presensiService->presensiHariIni($karyawan);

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
            // Dipakai pada pesan penantian tombol Presensi Pulang (saat sudah presensi masuk namun jendela buffer_akhir
            // belum tercapai), agar pesannya menyesuaikan apakah karyawan sedang menyetujui lembur atau ajuan sakit/izin
            // yang berakhir bersamaan dengan jam pulang shift, alih-alih selalu memakai jam pulang shift biasa.
            'izinJamSampaiAkhirShiftDisetujui' => $this->presensiService->izinJamSampaiAkhirShiftDisetujui($karyawan, $presensi),
            'lemburDisetujuiHariIni' => $this->presensiService->lemburDisetujui($karyawan, $presensi),
            'shiftSudahLewat' => $this->presensiService->shiftSudahLewat($karyawan),
            // Shift efektif (snapshot shift saat presensi masuk terjadi, bila sudah ada; jika belum, shift karyawan saat ini)
            // dipakai pada pesan penantian agar nilai buffer_akhir yang ditampilkan konsisten dengan jendela presensi pulang
            // yang sesungguhnya berlaku (lihat perbaikan D10 pada laporan pengujian).
            'shiftEfektif' => $this->presensiService->shiftEfektifUntuk($karyawan, $presensi),
            'pengaturan' => Pengaturan::aktif(),
            // Menentukan apakah tombol "Pilih dari Galeri" ditampilkan di form presensi - lihat
            // Karyawan::bolehGaleri() dan PengaturanController::izinGaleri(). Pengecekan SERVER (bukan
            // hanya sembunyikan tombol ini) tetap dilakukan ulang di PresensiController::validasiLokasiFoto().
            'bolehGaleri' => $karyawan->bolehGaleri(),
            // Menghitung status tampilan efektif (bukan kolom status mentah) untuk badge "Status Hari Ini", agar konsisten dengan Riwayat Presensi dan Rekap Bulanan.
            // Apabila belum ada baris presensi sama sekali, dihitung status "pratinjau" (statusLiveBelumPresensi)
            // yang menampilkan "Tidak Presensi" begitu jam masuk shift sudah terlewati, alih-alih selalu
            // menampilkan label generik "Belum Presensi" (konfirmasi kondisi presensi pada laporan pengujian).
            'statusTampilan' => $presensi
                ? $this->presensiService->statusTampilan($presensi)['status']
                : $this->presensiService->statusLiveBelumPresensi($karyawan, $presensi),
            // Dipakai untuk menampilkan badge kedua "Sebagian Hari" berdampingan dengan badge "Status Hari Ini"
            // di atas, apabila karyawan punya ajuan Izin/Sakit durasi "Jam" yang disetujui untuk hari ini -
            // konsisten dengan badge yang sama pada halaman Riwayat/Detail Presensi (lihat konfirmasi kondisi
            // presensi pada laporan pengujian).
            'izinJamHariIni' => $this->presensiService->izinJamDisetujuiUntukTanggal(
                $karyawan,
                $presensi?->tanggal ?? $this->presensiService->tanggalAcuan($karyawan->shift, Carbon::now())
            ),
        ]);
    }

    // Menangani proses presensi masuk karyawan, meliputi validasi status hari ini, jendela waktu presensi, lokasi/foto, dan penyimpanan data.
    public function masuk(Request $request): JsonResponse|RedirectResponse
    {
        $karyawan = $this->currentKaryawan();
        $presensi = $this->presensiService->presensiHariIni($karyawan);

        // Menangani kondisi ketika karyawan sudah melakukan presensi masuk hari ini.
        if ($this->presensiService->sudahMasuk($presensi)) {
            return $this->balas($request, false, 'Anda sudah melakukan presensi masuk hari ini.', 'sudah_tercatat');
        }

        // Menangani kondisi ketika status presensi hari ini sudah final (Izin/Sakit/Cuti).
        if ($this->presensiService->statusSudahDitentukan($presensi, $karyawan)) {
            return $this->balas($request, false, "Presensi masuk tidak dapat dilakukan karena status hari ini tercatat sebagai {$presensi->status}. Hubungi admin jika tidak sesuai.");
        }

        // Menangani kondisi ketika hari ini adalah hari libur atau karyawan sedang dalam masa Izin/Sakit/Cuti yang disetujui.
        if ($this->presensiService->sedangLiburAtauIzinDisetujui($karyawan)) {
            return $this->balas($request, false, $this->presensiService->pesanLiburAtauIzin($karyawan));
        }

        // Menangani kondisi ketika belum waktunya atau sudah lewat waktunya untuk presensi masuk.
        if (! $this->presensiService->bisaPresensiMasuk($karyawan, $presensi)) {
            return $this->balas($request, false, $this->presensiService->shiftSudahLewat($karyawan)
                ? 'Shift telah berakhir, sehingga presensi masuk tidak dapat dilakukan. Silakan hubungi admin jika Anda sebenarnya masuk kerja.'
                : 'Belum waktunya untuk presensi masuk.');
        }

        // Memastikan lokasi (jika radius diaktifkan) dan foto (jika foto selfie diaktifkan) memenuhi syarat sebelum presensi disimpan.
        ['lat' => $lat, 'lon' => $lon, 'error' => $error, 'kode' => $kodeError] = $this->validasiLokasiFoto($request, $karyawan);
        if ($error) {
            return $this->balas($request, false, $error, $kodeError);
        }

        // Menyimpan foto presensi masuk ke storage privat (disk 'presensi_private', BUKAN 'public') apabila
        // diunggah — disk ini tidak pernah ter-symlink ke public/storage, sehingga file tetap hanya bisa
        // diakses lewat FileController yang memeriksa otorisasi (lihat config/filesystems.php).
        $fotoPath = $request->hasFile('foto') ? $request->file('foto')->store('presensi/masuk', 'presensi_private') : null;

        // Menandai apakah foto berasal dari kamera langsung atau dipilih dari galeri - lihat
        // tentukanSumberFoto(): klaim dari presensi.js dicocokkan dulu dengan petunjuk di file fotonya
        // (EXIF), dan default-nya 'galeri' (bukan 'kamera') bila nilai kosong/tidak dikenali - fail-safe
        // ke label yang lebih mencurigakan supaya admin tidak salah percaya foto adalah hasil kamera live.
        $sumberFoto = $this->tentukanSumberFoto($request);

        // Menghitung pHash untuk SETIAP foto yang diunggah, TERLEPAS dari klaim sumber_foto yang dikirim klien
        // (kamera atau galeri) - lihat App\Support\ImageHash. SEBELUMNYA pHash hanya dihitung ketika sumber_foto
        // === 'galeri', sehingga klien yang mengirim sumber_foto=kamera (walau file sebenarnya dipilih dari
        // galeri, mis. lewat DevTools/proxy) sepenuhnya melewati deteksi foto-mirip; nilai sumber_foto berasal
        // dari klien dan tidak bisa dipercaya sebagai satu-satunya dasar keputusan (perbaikan bug, konsisten
        // dengan temuan pengujian mengenai celah sumber_foto). Penanda 'mirip' TETAP murni untuk ditinjau admin,
        // tidak pernah dipakai untuk menolak presensi.
        ['hash' => $hashFoto, 'mirip' => $fotoMirip] = $fotoPath
            ? $this->hitungKemiripanFoto($karyawan, $fotoPath)
            : ['hash' => null, 'mirip' => false];

        // Menyimpan data presensi masuk. Kegagalan dibedakan: bentrok constraint unik (dua permintaan bersamaan) dijawab dengan
        // pesan "permintaan bersamaan", sedangkan error database lain DICATAT ke log (agar penyebab nyata, mis. kolom hilang atau
        // koneksi putus, bisa dilacak) dan dijawab pesan gangguan server. Pada kedua kasus foto yang sudah terlanjur disimpan dihapus
        // agar tidak menjadi file yatim.
        try {
            [$statusWajah, $jarakWajah] = FaceRecognition::tentukan($karyawan->face_descriptor, $request->input('face_descriptor'), $fotoPath !== null);
            $presensi = $this->presensiService->presensiMasuk($karyawan, $fotoPath, $lat, $lon, $sumberFoto, $hashFoto, $fotoMirip, $statusWajah, $jarakWajah);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            $this->hapusFotoPresensi($fotoPath);

            return $this->balas($request, false, 'Presensi masuk gagal disimpan karena ada permintaan lain yang terkirim bersamaan. Silakan muat ulang halaman untuk melihat status terbaru.', 'sudah_tercatat');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->hapusFotoPresensi($fotoPath);
            Log::error('Presensi masuk gagal disimpan: ' . $e->getMessage(), ['id_karyawan' => $karyawan->id_karyawan]);

            return $this->balas($request, false, 'Presensi masuk gagal disimpan karena terjadi gangguan pada server. Silakan coba lagi; bila berulang, hubungi admin.');
        }

        // Menangani permintaan yang kalah balapan: service mengembalikan baris yang SUDAH berisi presensi masuk dari request lain,
        // sehingga foto baru tidak dipakai (dihapus) dan karyawan diberi tahu bahwa presensinya sudah tercatat sebelumnya.
        // Penentuan menang atau kalah memakai path foto yang tersimpan (lihat penyimpananIniYangTercatat()), BUKAN perbandingan jam,
        // karena jam yang dibaca dari model terpotong ke detik sehingga presensi yang sah keliru dianggap kalah dan fotonya ikut terhapus.
        if (! $this->penyimpananIniYangTercatat($fotoPath, $presensi->foto_masuk)) {
            $this->hapusFotoPresensi($fotoPath);

            return $this->balas($request, false, 'Presensi masuk Anda sudah tercatat sebelumnya. Silakan muat ulang halaman untuk melihat status terbaru.', 'sudah_tercatat');
        }

        // Menampilkan pesan sukses, disertai informasi menit keterlambatan apabila statusnya Terlambat.
        return $this->balas($request, true, $presensi->status === 'Terlambat'
            ? "Presensi masuk tercatat. Anda terlambat {$presensi->menit_terlambat} menit."
            : 'Presensi masuk berhasil dicatat.');
    }

    // Menangani proses presensi pulang karyawan, meliputi validasi status hari ini, jendela waktu presensi, lokasi/foto, dan penyimpanan data.
    public function pulang(Request $request): JsonResponse|RedirectResponse
    {
        $karyawan = $this->currentKaryawan();
        $presensi = $this->presensiService->presensiHariIni($karyawan);

        // Menangani kondisi ketika karyawan sudah melakukan presensi pulang hari ini.
        if ($this->presensiService->sudahPulang($presensi)) {
            return $this->balas($request, false, 'Anda sudah melakukan presensi pulang hari ini.', 'sudah_tercatat');
        }

        // Menangani kondisi ketika status presensi hari ini sudah final (Izin/Sakit/Cuti).
        if ($this->presensiService->statusSudahDitentukan($presensi, $karyawan)) {
            return $this->balas($request, false, "Presensi pulang tidak bisa dilakukan karena status hari ini sudah tercatat sebagai {$presensi->status}. Hubungi admin jika tidak sesuai.");
        }

        // Menangani kondisi ketika hari ini adalah hari libur atau karyawan sedang dalam masa Izin/Sakit/Cuti yang disetujui.
        if ($this->presensiService->sedangLiburAtauIzinDisetujui($karyawan)) {
            return $this->balas($request, false, $this->presensiService->pesanLiburAtauIzin($karyawan));
        }

        // Menangani kondisi ketika belum waktunya untuk presensi pulang.
        if (! $this->presensiService->bisaPresensiPulang($karyawan, $presensi)) {
            return $this->balas($request, false, 'Belum waktunya untuk presensi pulang.');
        }

        // Memastikan lokasi (jika radius diaktifkan) dan foto (jika foto selfie diaktifkan) memenuhi syarat sebelum presensi disimpan.
        ['lat' => $lat, 'lon' => $lon, 'error' => $error, 'kode' => $kodeError] = $this->validasiLokasiFoto($request, $karyawan);
        if ($error) {
            return $this->balas($request, false, $error, $kodeError);
        }

        // Menyimpan foto presensi pulang ke storage privat (disk 'presensi_private', BUKAN 'public') apabila diunggah.
        $fotoPath = $request->hasFile('foto') ? $request->file('foto')->store('presensi/pulang', 'presensi_private') : null;

        // Menandai sumber foto (kamera/galeri) — lihat penjelasan lengkap pada masuk().
        $sumberFoto = $this->tentukanSumberFoto($request);

        // Menghitung pHash untuk SETIAP foto yang diunggah, terlepas dari klaim sumber_foto — lihat penjelasan lengkap pada masuk().
        ['hash' => $hashFoto, 'mirip' => $fotoMirip] = $fotoPath
            ? $this->hitungKemiripanFoto($karyawan, $fotoPath)
            : ['hash' => null, 'mirip' => false];

        // Menyimpan data presensi pulang, dengan penanganan kegagalan yang sama seperti presensi masuk (lihat penjelasan pada masuk()).
        try {
            [$statusWajah, $jarakWajah] = FaceRecognition::tentukan($karyawan->face_descriptor, $request->input('face_descriptor'), $fotoPath !== null);
            $presensiTerbaru = $this->presensiService->presensiPulang($karyawan, $fotoPath, $lat, $lon, $sumberFoto, $hashFoto, $fotoMirip, $statusWajah, $jarakWajah);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            $this->hapusFotoPresensi($fotoPath);

            return $this->balas($request, false, 'Presensi pulang gagal disimpan karena ada permintaan lain yang terkirim bersamaan. Silakan muat ulang halaman untuk melihat status terbaru.', 'sudah_tercatat');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->hapusFotoPresensi($fotoPath);
            Log::error('Presensi pulang gagal disimpan: ' . $e->getMessage(), ['id_karyawan' => $karyawan->id_karyawan]);

            return $this->balas($request, false, 'Presensi pulang gagal disimpan karena terjadi gangguan pada server. Silakan coba lagi; bila berulang, hubungi admin.');
        }

        // Menangani permintaan yang kalah balapan: baris sudah berisi presensi pulang dari request lain, foto baru tidak dipakai.
        // Penentuan menang atau kalah memakai path foto yang tersimpan, bukan perbandingan jam (lihat penjelasan pada masuk()).
        if (! $this->penyimpananIniYangTercatat($fotoPath, $presensiTerbaru->foto_pulang)) {
            $this->hapusFotoPresensi($fotoPath);

            return $this->balas($request, false, 'Presensi pulang Anda sudah tercatat sebelumnya. Silakan muat ulang halaman untuk melihat status terbaru.', 'sudah_tercatat');
        }

        // Menampilkan pesan sukses, disertai peringatan khusus apabila karyawan presensi pulang tanpa pernah presensi masuk sebelumnya.
        return $this->balas($request, true, $presensiTerbaru->jam_masuk === null
            ? 'Presensi pulang berhasil dicatat, namun Anda belum melakukan presensi masuk hari ini. Silakan hubungi admin jika diperlukan.'
            : 'Presensi pulang berhasil dicatat.');
    }

    // Memvalidasi kelengkapan foto selfie dan lokasi GPS sesuai Pengaturan Presensi yang aktif, dipakai bersama oleh proses presensi masuk dan pulang; mengembalikan koordinat yang akan disimpan, pesan error (jika ada), dan 'kode' alasan penolakan (galeri/akurasi/lokasi_batas/lokasi_luar) yang dipakai presensi.js untuk menentukan langkah lanjutan bagi pengguna.
    private function validasiLokasiFoto(Request $request, Karyawan $karyawan): array
    {
        $pengaturan = Pengaturan::aktif();

        // Memastikan foto selfie diunggah apabila fitur foto selfie diaktifkan pada Pengaturan.
        // Dibatasi eksplisit ke jpg/jpeg/png/webp (BUKAN rule 'image' saja) - rule 'image' bawaan Laravel
        // 10 secara default juga meloloskan file SVG, yang bisa memuat <script> dan berpotensi Stored XSS
        // saat ditampilkan inline di halaman Detail Presensi lewat FileController::fotoPresensi(). Pola ini
        // konsisten dengan validasi 'bukti' pada IzinController::store() yang sudah lebih dulu benar.
        // Pesan error ditulis dalam bahasa pengguna (apa masalahnya + apa yang harus dilakukan), bukan
        // pesan generik "foto tidak boleh lebih besar dari 5120 kilobyte".
        if ($pengaturan->gunakan_foto_selfie) {
            $request->validate(
                ['foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']],
                $this->pesanValidasiFoto()
            );

            // Menolak foto dari galeri kecuali karyawan ini SEDANG diizinkan admin (mis. kamera HP rusak -
            // lihat Karyawan::bolehGaleri() dan PengaturanController::izinGaleri()). Tombol "Pilih dari
            // Galeri" di form sudah disembunyikan dari sisi tampilan untuk karyawan tanpa izin, TAPI
            // pengecekan ini WAJIB tetap ada di server - menyembunyikan tombol saja tidak mencegah
            // permintaan dikirim langsung tanpa lewat tampilan (lihat prinsip "jangan hanya percaya
            // klien" yang dipakai di seluruh laporan audit ini). Sumber foto ditentukan lewat
            // tentukanSumberFoto(), bukan langsung dari klaim klien.
            if ($this->tentukanSumberFoto($request) === 'galeri' && ! $karyawan->bolehGaleri()) {
                return $this->tolakPresensi(
                    $karyawan,
                    'galeri',
                    'Foto dari galeri belum diizinkan. Silakan ambil foto melalui kamera atau hubungi admin untuk mendapatkan izin.'
                );
            }
        } elseif ($request->hasFile('foto')) {
            // Memvalidasi file 'foto' walau fitur foto selfie SEDANG NONAKTIF, apabila request tetap
            // menyertakan file - TANPA ini, file yang dikirim langsung ke endpoint (tanpa lewat form, mis.
            // lewat DevTools/curl) tersimpan apa adanya tanpa pengecekan jenis maupun ukuran sama sekali,
            // karena masuk()/pulang() menyimpan file berdasarkan hasFile('foto') tanpa syarat (perbaikan
            // bug, konsisten dengan temuan pengujian mengenai unggahan tidak tervalidasi).
            $request->validate(
                ['foto' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120']],
                $this->pesanValidasiFoto()
            );
        }

        $lat = null;
        $lon = null;

        // Memastikan koordinat lokasi terkirim dan berada dalam radius yang dikonfigurasi apabila fitur radius lokasi diaktifkan.
        if ($pengaturan->gunakan_radius_lokasi) {
            $request->validate([
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                // Akurasi dalam meter yang dilaporkan browser (pos.coords.accuracy). Wajib diisi ketika
                // radius lokasi aktif, agar koordinat dengan akurasi terlalu buruk (mis. dari jaringan/
                // IP-based fallback, bukan GPS asli) tidak ikut divalidasi seolah presisi.
                'accuracy' => ['required', 'numeric', 'min:0'],
            ], [
                'latitude.required' => 'Lokasi GPS tidak terbaca. Aktifkan izin lokasi lalu tekan "Perbarui Lokasi".',
                'longitude.required' => 'Lokasi GPS tidak terbaca. Aktifkan izin lokasi lalu tekan "Perbarui Lokasi".',
                'accuracy.required' => 'Lokasi GPS tidak terbaca. Aktifkan izin lokasi lalu tekan "Perbarui Lokasi".',
            ]);

            $lat = (float) $request->latitude;
            $lon = (float) $request->longitude;
            $accuracy = (float) $request->accuracy;

            // Menolak koordinat dengan akurasi terlalu buruk (>150 meter): angka ini konservatif untuk GPS
            // smartphone modern di luar ruangan (biasanya <20m), tapi cukup longgar untuk kondisi indoor/
            // gedung bertingkat yang wajar. TIDAK menjamin koordinat bebas dari Fake GPS - beberapa aplikasi
            // spoofing bisa melaporkan accuracy yang meyakinkan - ini murni menaikkan biaya eksploitasi dan
            // menyaring kasus akurasi buruk yang genuinely tidak disengaja.
            $batasAkurasiMeter = 150;
            if ($accuracy > $batasAkurasiMeter) {
                return $this->tolakPresensi(
                    $karyawan,
                    'akurasi',
                    'Akurasi GPS terlalu rendah (±'.round($accuracy).' m, batas '.$batasAkurasiMeter.' m). Pindah ke area terbuka, lalu tekan "Perbarui Lokasi".',
                    ['akurasi' => round($accuracy)]
                );
            }

            // Memeriksa jarak ke titik presensi dengan MEMPERHITUNGKAN akurasi GPS, bukan hanya titik tengah
            // pembacaan. Pembacaan GPS sebenarnya adalah lingkaran ketidakpastian berjari-jari 'accuracy'
            // meter di sekitar titik yang dilaporkan. Tiga kemungkinan:
            //  - jarak <= radius                    -> diterima.
            //  - jarak > radius, tetapi (jarak - akurasi) <= radius -> BATAS: bisa jadi karyawan sebenarnya
            //    di dalam radius dan hanya pembacaan GPS-nya yang melenceng. Ditolak dengan pesan "tunggu
            //    akurasi membaik lalu coba lagi" (bukan "Anda di luar radius") agar tidak menyalahkan
            //    karyawan yang jujur.
            //  - (jarak - akurasi) > radius         -> jelas di luar radius, bahkan dengan kemungkinan
            //    terbaik dari ketidakpastian GPS.
            $jarak = $pengaturan->jarakDariLokasi($lat, $lon);
            $radius = $pengaturan->radiusMeter();

            // jarak bernilai null apabila titik lokasi acuan belum diatur admin - dalam kondisi itu pembatasan tidak dapat dijalankan
            // dan presensi tetap diterima (agar semua karyawan tidak terblokir karena salah konfigurasi), tetapi kondisinya dicatat ke
            // log (maksimal sekali per jam) supaya admin tahu radius aktif tanpa titik acuan.
            if ($jarak === null && \Illuminate\Support\Facades\Cache::add('log-titik-acuan-kosong', 1, 3600)) {
                Log::warning('Radius lokasi presensi aktif tetapi titik acuan (latitude/longitude) belum diatur: presensi tidak dibatasi lokasi.');
            }

            if ($jarak !== null && $jarak > $radius) {
                // Dibulatkan ke ATAS agar pesan tidak pernah menampilkan "500 m dari batas 500 m" untuk jarak 500,4 m yang sebenarnya ditolak.
                $jarakTampil = (int) ceil($jarak);
                $radiusTampil = (int) round($radius);
                $konteks = ['jarak' => $jarakTampil, 'radius' => $radiusTampil, 'akurasi' => round($accuracy)];

                if ($jarak - $accuracy <= $radius) {
                    return $this->tolakPresensi(
                        $karyawan,
                        'lokasi_batas',
                        "Posisi Anda sekitar {$jarakTampil} m dari titik presensi (batas {$radiusTampil} m), tetapi akurasi GPS ±".round($accuracy).' m belum cukup untuk memastikan Anda di dalam radius. Tunggu hingga akurasi membaik, lalu tekan "Perbarui Lokasi".',
                        $konteks
                    );
                }

                return $this->tolakPresensi(
                    $karyawan,
                    'lokasi_luar',
                    "Anda berada di luar radius presensi, sekitar {$jarakTampil} m dari titik presensi (batas {$radiusTampil} m). Mendekatlah ke lokasi kerja, lalu tekan \"Perbarui Lokasi\".",
                    $konteks
                );
            }
        }

        return ['lat' => $lat, 'lon' => $lon, 'error' => null, 'kode' => null];
    }

    // Menentukan apakah penyimpanan presensi milik request INI yang tercatat pada baris hasil service, atau justru data milik request lain yang terkirim bersamaan (request ini kalah balapan).
    // Pembandingan memakai path foto yang tersimpan pada baris tersebut: apabila sama dengan foto yang baru disimpan request ini, berarti data request ini yang tercatat.
    // Pembandingan jam sengaja tidak dipakai karena kolom jam hanya presisi detik, sedangkan waktu mulai request memiliki mikrodetik, sehingga presensi yang sah akan tampak lebih awal dan keliru dianggap kalah.
    // Apabila tidak ada foto yang diunggah, tidak ada file yang perlu dibersihkan sehingga request dianggap tercatat.
    private function penyimpananIniYangTercatat(?string $fotoPath, ?string $fotoTersimpan): bool
    {
        return $fotoPath === null || $fotoPath === $fotoTersimpan;
    }

    // Menghapus file foto presensi dari disk privat bila ada (dipakai saat presensi gagal/tidak jadi dipakai); kegagalan hapus diabaikan.
    private function hapusFotoPresensi(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        try {
            Storage::disk('presensi_private')->delete($path);
        } catch (\Throwable $e) {
            Log::warning('Foto presensi yatim gagal dihapus: ' . $e->getMessage());
        }
    }

    // Menyusun hasil penolakan validasi presensi sekaligus mencatatnya ke log (id karyawan, kode alasan, jarak/akurasi - TANPA koordinat), supaya keluhan "presensi ditolak" dari karyawan bisa ditelusuri alasannya oleh admin/pengembang. Sebelumnya penolakan tidak meninggalkan jejak sama sekali.
    private function tolakPresensi(Karyawan $karyawan, string $kode, string $pesan, array $konteks = []): array
    {
        Log::info('Presensi ditolak', ['id_karyawan' => $karyawan->id_karyawan, 'kode' => $kode] + $konteks);

        return ['lat' => null, 'lon' => null, 'error' => $pesan, 'kode' => $kode];
    }

    // Menyediakan pesan validasi foto presensi dalam bahasa pengguna: menyebut masalahnya dan langkah yang bisa dilakukan.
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

    // Menentukan sumber foto yang akan DICATAT dan DIPERIKSA izinnya: 'kamera', 'galeri', atau null bila tidak ada foto. Klaim sumber_foto dari klien tidak dipercaya mentah-mentah: foto yang benar-benar diambil lewat kamera di halaman ini dihasilkan dari canvas sehingga TIDAK punya metadata EXIF, sedangkan foto dari galeri HP umumnya punya (Make/Model/tanggal). Jadi klaim 'kamera' yang filenya ternyata beratribut EXIF diperlakukan sebagai 'galeri'. Ini PETUNJUK, bukan bukti (EXIF bisa dihapus penyerang) dan hanya aktif jika ekstensi PHP 'exif' tersedia; di luar itu perilaku sama seperti sebelumnya (default 'galeri' bila klaim kosong/tidak dikenali).
    private function tentukanSumberFoto(Request $request): ?string
    {
        if (! $request->hasFile('foto')) {
            return null;
        }

        $klaim = $request->input('sumber_foto') === 'kamera' ? 'kamera' : 'galeri';

        if ($klaim === 'kamera' && $this->fotoMemilikiExif($request->file('foto')->getRealPath() ?: null)) {
            return 'galeri';
        }

        return $klaim;
    }

    // Memeriksa apakah file foto memuat metadata EXIF kamera (Make/Model/DateTimeOriginal/DateTime); mengembalikan false bila ekstensi exif tidak tersedia, file bukan JPEG/TIFF, atau tidak terbaca.
    private function fotoMemilikiExif(?string $path): bool
    {
        if (! $path || ! function_exists('exif_read_data')) {
            return false;
        }

        try {
            $exif = @exif_read_data($path, 'IFD0', false);
        } catch (\Throwable $e) {
            return false;
        }

        if (! is_array($exif)) {
            return false;
        }

        foreach (['Make', 'Model', 'DateTimeOriginal', 'DateTime'] as $kunci) {
            if (! empty($exif[$kunci])) {
                return true;
            }
        }

        return false;
    }

    // Membentuk respons presensi sesuai jenis permintaan: JSON untuk pengiriman via fetch() dari presensi.js (supaya halaman TIDAK dimuat ulang saat ditolak dan foto/lokasi yang sudah siap tidak hilang), atau redirect + toast seperti semula untuk pengiriman form biasa (fallback tanpa JavaScript).
    private function balas(Request $request, bool $berhasil, string $pesan, ?string $kode = null): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            // Pada keberhasilan, pesan tetap di-flash ke sesi karena presensi.js memuat ulang halaman setelahnya untuk menampilkan status presensi terbaru, dan toast akan tampil di halaman hasil muat ulang itu.
            if ($berhasil) {
                Toast::success($pesan);

                return response()->json(['ok' => true, 'message' => $pesan]);
            }

            return response()->json(['ok' => false, 'message' => $pesan, 'kode' => $kode], 422);
        }

        $berhasil ? Toast::success($pesan) : Toast::error($pesan);

        return back();
    }

    // Menghitung pHash foto yang baru diunggah (khusus foto dari galeri - lihat pemanggil di masuk()/
    // pulang()), lalu membandingkannya dengan pHash foto masuk & pulang MILIK KARYAWAN INI SAJA dari
    // riwayat presensi sebelumnya (bukan lintas karyawan lain - membandingkan ke seluruh karyawan
    // butuh proses berkala tersendiri karena lebih berat, dan bukan tujuan utama fitur ini, yang murni
    // menangkap kasus "karyawan yang sama mengulang foto lamanya sendiri").
    // Mengembalikan ['hash' => string|null, 'mirip' => bool] - 'mirip' murni PENANDA untuk ditinjau
    // admin, TIDAK PERNAH dipakai untuk menolak presensi (lihat App\Support\ImageHash untuk alasannya).
    private function hitungKemiripanFoto(Karyawan $karyawan, string $fotoPath): array
    {
        // Storage::disk() dideklarasikan mengembalikan kontrak Illuminate\Contracts\Filesystem\Filesystem,
        // yang TIDAK mendeklarasikan method path() - method ini hanya ada pada implementasi konkretnya,
        // Illuminate\Filesystem\FilesystemAdapter (dipakai oleh driver 'local', termasuk disk
        // 'presensi_private' di config/filesystems.php). Karena itu Intelephense melaporkan "Undefined
        // method 'path'" walau kode ini valid dan berjalan normal saat runtime. Anotasi @var di bawah
        // memberi tahu static analyzer tipe konkretnya, tanpa mengubah perilaku sama sekali.
        
        /** @var \Illuminate\Filesystem\FilesystemAdapter $diskPresensiPrivate */
        $diskPresensiPrivate = Storage::disk('presensi_private');
        $pathAbsolut = $diskPresensiPrivate->path($fotoPath);
        $hash = ImageHash::hitung($pathAbsolut);

        // Foto tidak bisa dibaca GD sebagai gambar (mis. format tidak didukung) - lewati pengecekan
        // kemiripan sepenuhnya, JANGAN dianggap "tidak mirip" secara keliru (tidak ada dasarnya).
        if ($hash === null) {
            return ['hash' => null, 'mirip' => false];
        }

        // Mengambil pHash-pHash yang sudah tersimpan sebelumnya milik karyawan ini saja, dari kedua
        // kolom (foto masuk maupun pulang) - karyawan bisa saja mengulang foto masuk sebagai foto
        // pulang atau sebaliknya, jadi keduanya perlu dicek.
        $riwayatHash = Presensi::where('id_karyawan', $karyawan->id_karyawan)
            ->where(function ($query) {
                $query->whereNotNull('phash_foto_masuk')->orWhereNotNull('phash_foto_pulang');
            })
            ->get(['phash_foto_masuk', 'phash_foto_pulang'])
            ->flatMap(fn ($p) => [$p->phash_foto_masuk, $p->phash_foto_pulang])
            ->filter()
            ->values();

        $mirip = $riwayatHash->contains(fn ($hashLama) => ImageHash::mirip($hash, $hashLama));

        return ['hash' => $hash, 'mirip' => $mirip];
    }

    // Menampilkan halaman Riwayat Presensi: admin melihat seluruh karyawan (dapat difilter), karyawan hanya melihat riwayat presensinya sendiri, dengan dukungan pencarian, pengurutan, dan pagination.
    public function riwayat(Request $request): View
    {
        $role = session('auth_user')['role'];

        // Menentukan kolom dan arah pengurutan berdasarkan input pengguna, dengan nilai default tanggal menurun.
        $sortAllowed = ['tanggal', 'shift', 'jam_masuk', 'jam_pulang', 'status'];
        $sort = in_array($request->input('sort'), $sortAllowed, true) ? $request->input('sort') : 'tanggal';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        // Menentukan apakah filter dropdown Status yang dipilih adalah "Libur": nilai ini bukan status mentah
        // kolom 'status' pada tabel presensi (yang hanya mengenal Hadir/Terlambat/Izin/Sakit/Cuti/Alpha), melainkan
        // status HASIL OVERRIDE Libur Mendadak (lihat statusTampilanEfektif()) - karena itu filter ini ditangani
        // khusus di bawah, alih-alih langsung dijadikan klausa where('status', ...) seperti status lainnya.
        $statusFilter = $request->filled('status') ? $request->input('status') : null;
        $filterLibur = $statusFilter === 'Libur';

        // Mengambil data presensi beserta relasi karyawan dan shift, disaring berdasarkan rentang tanggal.
        // CATATAN: filter Status TIDAK diterapkan di sini sebagai where('status', ...) pada kolom mentah -
        // lihat penjelasan di bawah pada blok penyaringan status efektif.
        $query = Presensi::with(['karyawan.user', 'shift'])
            ->when($request->filled('dari'), fn ($q) => $q->whereDate('tanggal', '>=', $request->dari))
            ->when($request->filled('sampai'), fn ($q) => $q->whereDate('tanggal', '<=', $request->sampai));

        // Mempersempit kandidat di SQL berdasarkan status mentah yang MUNGKIN menghasilkan status tampilan yang dipilih (daftar ini
        // sengaja berupa himpunan bagian-aman: status tampilan Hadir/Terlambat/Izin/Sakit/Cuti hanya berasal dari status mentah yang
        // sama, dan Libur hanya berasal dari Izin/Sakit/Cuti - lihat statusTampilanEfektif()). Penyaringan akhir tetap dilakukan di PHP
        // terhadap status tampilan efektif; langkah ini hanya mengurangi jumlah baris yang dimuat. Status "Alpha" tidak dipersempit
        // karena bisa berasal dari beberapa status mentah.
        $statusMentahKandidat = [
            'Hadir' => ['Hadir'], 'Terlambat' => ['Terlambat'], 'Izin' => ['Izin'],
            'Sakit' => ['Sakit'], 'Cuti' => ['Cuti'], 'Libur' => ['Izin', 'Sakit', 'Cuti'],
        ];
        if (is_string($statusFilter) && isset($statusMentahKandidat[$statusFilter])) {
            $query->whereIn('status', $statusMentahKandidat[$statusFilter]);
        }

        // Menentukan cara pengurutan berdasarkan kolom yang dipilih: kolom "shift" diurutkan lewat subquery karena namanya berasal dari tabel relasi, kolom lain diurutkan langsung.
        if ($sort === 'shift') {
            $query->orderBy(
                Shift::select('nama_shift')->whereColumn('shift.id_shift', 'presensi.id_shift'),
                $dir
            );
        } else {
            $query->orderBy($sort, $dir);
        }
        // Menambahkan pengurutan tanggal menurun sebagai kriteria kedua ketika pengurutan utama bukan berdasarkan tanggal.
        if ($sort !== 'tanggal') {
            $query->orderByDesc('tanggal');
        }
        // Menambahkan pengurutan id_presensi menurun sebagai penentu akhir agar urutan selalu deterministik.
        $query->orderByDesc('id_presensi');

        // Membatasi hasil hanya untuk presensi milik karyawan yang sedang login, apabila bukan admin.
        if ($role !== 'admin') {
            $query->where('id_karyawan', $this->currentKaryawan()->id_karyawan);
        }

        // Menentukan label tampilan alternatif untuk status Alpha pada hasil pencarian.
        $statusLabel = ['Alpha' => 'Tidak Presensi'];
        $term = $request->filled('q') ? trim((string) $request->q) : null;

        // Menyiapkan cache lookup Libur Mendadak per karyawan yang muncul pada halaman/kandidat ini (bukan per baris
        // presensi), agar tidak melakukan query berulang HariLibur/Izin untuk karyawan yang sama - dipakai untuk
        // menyamakan status Izin/Sakit/Cuti sehari penuh yang kini bertepatan dengan Hari Libur mendadak sebagai
        // "Libur" pada tabel ini, agar konsisten dengan Rekap Presensi dan Detail Riwayat Presensi (lihat
        // App\Support\LiburMendadak) - baris tsb sebelumnya masih tercatat sebagai ajuan Izin/Sakit/Cuti di sini.
        $liburMendadakCache = [];

        // Menangani kondisi ketika kata kunci pencarian "q" diisi DAN/ATAU filter dropdown Status dipilih (apa pun
        // nilainya): seluruh baris kandidat dimuat penuh, dicocokkan/disaring di PHP terhadap STATUS TAMPILAN
        // EFEKTIF (bukan kolom 'status' mentah), lalu dipaginasi manual. Filter status TIDAK BOLEH memakai
        // where('status', ...) pada kolom mentah karena status yang tampil ke pengguna (status_tampilan) bisa
        // berbeda dari kolom mentahnya - mis. baris berstatus mentah Hadir/Terlambat tanpa jam_pulang yang
        // jendelanya sudah lewat tampil sebagai "Tidak Presensi" (Alpha), dan baris Izin/Sakit "jaga-jaga" yang
        // tidak pernah dihadiri tampil sebagai Alpha juga. SEBELUMNYA filter dropdown (selain "Libur") memakai
        // where('status', ...) pada kolom mentah, sehingga memilih "Hadir" masih menampilkan baris yang sebenarnya
        // tampil "Tidak Presensi", dan memilih "Alpha" tidak menampilkan baris semacam itu sama sekali
        // (perbaikan bug, konsisten dengan temuan pengujian mengenai filter Status yang tidak sinkron dengan
        // status yang ditampilkan).
        if (($term !== null && $term !== '') || $statusFilter) {
            $kandidat = (clone $query)->get();

            // Menghitung status tampilan efektif (termasuk override Alpha untuk baris "jaga-jaga" dan override Libur
            // Mendadak) lebih dulu untuk setiap kandidat, dipakai untuk menyaring filter Status di bawah maupun
            // pencocokan kata kunci pada kolom Status.
            $kandidat->each(function (Presensi $p) use (&$liburMendadakCache) {
                $p->status_tampilan = $this->statusTampilanEfektif($p, $liburMendadakCache);
            });

            // Mem-batch-fetch pengajuan Izin/Sakit durasi "Jam" yang disetujui untuk seluruh karyawan pada kandidat
            // pencarian dalam SATU query, alih-alih melakukan query Izin terpisah per baris di dalam filter() di
            // bawah (N+1 query) - hanya data ini yang benar-benar dibutuhkan untuk menyusun kalimat keterangan
            // otomatis yang dicocokkan; data lembur SENGAJA TIDAK ikut di-fetch karena tidak memengaruhi kalimat
            // keterangan sama sekali (perbaikan performa, lihat temuan H10 pada laporan pengujian). Hanya diperlukan
            // ketika kata kunci "q" diisi, karena kalimat keterangan otomatis hanya dipakai untuk pencocokan kata kunci.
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

            // Menyaring baris presensi: untuk filter Status (apa pun nilainya, termasuk "Libur"), hanya baris yang
            // status TAMPILAN efektifnya cocok yang diloloskan; kata kunci "q" (jika diisi) dicocokkan ke salah
            // satu kolom yang tampil: keterangan, status, shift, nama karyawan (khusus admin), tanggal, atau
            // kalimat keterangan otomatis.
            $cocok = $kandidat->filter(function (Presensi $p) use ($term, $role, $statusLabel, $izinJamMap, $statusFilter, $filterLibur) {
                if ($filterLibur) {
                    if (! str_starts_with((string) $p->status_tampilan, 'Libur')) {
                        return false;
                    }
                } elseif ($statusFilter && (string) $p->status_tampilan !== $statusFilter) {
                    return false;
                }

                if ($term === null || $term === '') {
                    return true;
                }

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

                // Menangani pencocokan kata kunci terhadap beberapa representasi tanggal (tanggal lengkap dan nama bulan penuh).
                if (stripos($p->tanggal->translatedFormat('d M Y'), $term) !== false) {
                    return true;
                }
                if (stripos($p->tanggal->translatedFormat('d F Y'), $term) !== false) {
                    return true;
                }

                // Menangani pencocokan kata kunci terhadap kalimat keterangan otomatis: berlaku untuk baris
                // Hadir/Terlambat/Alpha seperti biasa, MAUPUN baris Izin/Sakit yang sebenarnya durasi "Jam"
                // (Sebagian Hari, ditandai dengan ada padanannya di $izinJamMap) - hanya baris Izin/Sakit/Cuti
                // SEHARI PENUH yang dilewati di sini, konsisten dengan PresensiController::dataDetailPresensi().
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

            $halaman = max(1, (int) $request->input('page', 1));
            $perHalaman = 15;
            // Menyusun hasil pencarian menjadi objek paginator manual, karena data sudah berbentuk Collection PHP, bukan lagi query builder.
            $presensi = new \Illuminate\Pagination\LengthAwarePaginator(
                $cocok->forPage($halaman, $perHalaman)->values(),
                $cocok->count(),
                $perHalaman,
                $halaman,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            /** @var \Illuminate\Pagination\LengthAwarePaginator $presensi */
            $presensi = $query->paginate(15);
            $presensi = $presensi->withQueryString();
        }

        // Menghitung status tampilan efektif untuk setiap baris presensi pada halaman ini, agar konsisten dengan definisi Tidak Presensi Pulang pada Rekap Presensi.
        // (Untuk baris yang sudah dihitung pada blok kandidat filter "Libur"/pencarian "q" di atas, pemanggilan ulang ini idempoten dan hanya mengonfirmasi nilai yang sama.)
        $presensi->getCollection()->each(function (Presensi $p) use (&$liburMendadakCache) {
            $p->status_tampilan = $this->statusTampilanEfektif($p, $liburMendadakCache);

            // Mencari pengajuan Izin/Sakit durasi "Jam" yang disetujui untuk baris ini, baik untuk baris
            // "jaga-jaga" dari IzinController::tandaiPresensiJam() (status Izin/Sakit sebelum karyawan sempat
            // presensi masuk) MAUPUN baris presensi Hadir/Terlambat/Alpha yang ternyata juga punya ajuan
            // izin/sakit sebagian hari yang disetujui pada tanggal yang sama - keduanya perlu ditampilkan
            // BERSAMAAN (badge status utama + badge sebagian hari), bukan saling menggantikan, konsisten
            // dengan halaman Detail Presensi (lihat konfirmasi kondisi presensi pada laporan pengujian).
            $izinJam = $this->izinJamDisetujuiUntuk($p);

            // Baris berdurasi Jam (Sebagian Hari) SELALU menampilkan status utama (Hadir/Terlambat/Alpha/dst)
            // berdampingan dengan badge "Sebagian Hari", baik untuk baris "jaga-jaga" maupun baris presensi
            // nyata - perbaikan bug: sebelumnya baris jaga-jaga hanya menampilkan badge "Sebagian Hari" saja
            // tanpa status utama yang benar, tidak konsisten dengan halaman Detail Presensi.
            $p->status_sebagian_hari = $izinJam ? "{$izinJam->jenis} Sebagian Hari" : null;

            $p->izin_jam_tampilan = $izinJam;

            // Menandai Jam Pulang "(Awal)" memakai aturan terpusat PresensiService::pulangAwal(), termasuk kasus
            // pulang sebelum jam selesai lembur yang sudah Disetujui.
            $p->pulang_awal = $this->presensiService->pulangAwal($p);

            // Menyembunyikan status utama (badge Izin/Sakit mentah) untuk baris "jaga-jaga" Sebagian Hari yang
            // tanggal presensinya BELUM TIBA - konsisten dengan dataDetailPresensi(): status presensi belum
            // relevan sama sekali sebelum tanggalnya berjalan, jadi hanya badge Sebagian Hari yang tampil di
            // kolom Status, bukan berdampingan dengan status mentahnya (Izin/Sakit).
            $isJagaJagaSebagianHari = in_array($p->status, ['Izin', 'Sakit'], true) && $p->jam_masuk === null && $izinJam;
            if ($isJagaJagaSebagianHari && $p->tanggal->isFuture()) {
                $p->status_tampilan = null;
            }
        });

        return view('presensi.riwayat', ['presensi' => $presensi, 'role' => $role, 'sort' => $sort, 'dir' => $dir]);
    }

    // Mengambil (dengan cache per karyawan) data Izin/Cuti sehari penuh yang disetujui dan daftar Hari Libur yang
    // berlaku untuk karyawan tsb, dipakai oleh statusTampilanEfektif() untuk mendeteksi kondisi Libur Mendadak.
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

    // Menghitung status tampilan efektif satu baris presensi, meliputi: (1) override "Alpha" untuk baris "jaga-jaga"
    // berstatus Izin/Sakit yang jendela presensinya sudah tertutup TANPA karyawan pernah presensi masuk sama sekali,
    // dan (2) override "Libur Mendadak" untuk baris Izin/Sakit/Cuti sehari penuh yang kini bertepatan dengan Hari
    // Libur yang ditambahkan setelah pengajuan tsb disetujui, ditampilkan sebagai "Libur {jenis_libur}". Dipakai baik
    // untuk penyaringan filter dropdown Status "Libur" maupun untuk badge status akhir yang ditampilkan di tabel.
    private function statusTampilanEfektif(Presensi $p, array &$liburMendadakCache): string
    {
        ['status' => $statusTampilan, 'sedang_berlangsung' => $sedangBerlangsung] = $this->presensiService->statusTampilan($p);

        // Reklasifikasi ke 'Alpha' HANYA berlaku untuk baris "jaga-jaga" yang berasal dari pengajuan Izin/Sakit
        // berdurasi "Jam" (Sebagian Hari) yang disetujui - karyawan tetap wajib presensi masuk seperti biasa,
        // sehingga jam_masuk kosong setelah jendelanya tertutup memang berarti Tidak Presensi. Untuk Izin/Sakit
        // SEHARI PENUH (durasi "Hari"), jam_masuk kosong adalah kondisi NORMAL (karyawan memang tidak wajib
        // presensi sama sekali pada hari itu) dan TIDAK BOLEH direklasifikasi - perbaikan bug: sebelumnya
        // syarat durasi "Jam" ini tidak diperiksa sama sekali, sehingga setiap Izin/Sakit sehari penuh yang
        // sudah lewat tanggalnya salah tertampil sebagai "Tidak Presensi" di Riwayat Presensi.
        if (in_array($p->status, ['Izin', 'Sakit'], true) && $p->jam_masuk === null && ! $sedangBerlangsung
            && $this->presensiService->adaIzinJamDisetujuiUntukTanggal($p->karyawan, $p->tanggal)) {
            $statusTampilan = 'Alpha';
        }

        if (in_array($statusTampilan, ['Izin', 'Sakit', 'Cuti'], true)) {
            $cache = $this->muatLiburMendadak($p->karyawan, $liburMendadakCache);
            $liburMendadak = LiburMendadak::overrideUntukTanggal($p->tanggal, $cache['izin'], $cache['libur']);
            if ($liburMendadak) {
                $statusTampilan = "Libur {$liburMendadak->jenis_libur}";
            }
        }

        return $statusTampilan;
    }

    // Menampilkan halaman detail satu baris presensi: data jam masuk/pulang, foto, dan lokasi untuk baris Hadir/Terlambat/Alpha, atau data pengajuan izin terkait untuk baris Izin/Sakit/Cuti; admin boleh mengakses semua, karyawan hanya miliknya sendiri.
    public function riwayatDetail(Presensi $presensi): View
    {
        $role = session('auth_user')['role'];

        // Membatasi akses halaman detail hanya untuk admin atau karyawan pemilik baris presensi tsb.
        if ($role !== 'admin') {
            abort_unless($presensi->id_karyawan === $this->currentKaryawan()->id_karyawan, 403);
        }

        $presensi->load(['karyawan.user', 'karyawan.jabatan', 'shift']);

        return view('presensi.riwayat-detail', array_merge(
            ['presensi' => $presensi, 'role' => $role],
            $this->dataDetailPresensi($presensi)
        ));
    }

    // Menyusun seluruh data detail satu baris presensi (status efektif, keterangan otomatis, keterangan lembur, status izin sebagian hari, dan data pengajuan izin terkait), dipakai bersama oleh halaman Detail Presensi dan halaman Koreksi Presensi agar keduanya selalu konsisten.
    // Versi ringan dari dataDetailPresensi() khusus untuk pencocokan pencarian riwayat: hanya menghitung kalimat
    // keterangan otomatis yang benar-benar dibutuhkan untuk pencocokan kata kunci, dengan Izin durasi "Jam" yang
    // DITERUSKAN (sudah di-batch-fetch di riwayat(), bukan query per baris) dan TANPA query data lembur (yang
    // sama sekali tidak memengaruhi kalimat keterangan) - memperbaiki masalah N+1 query saat pencarian riwayat
    // presensi pada dataset besar (lihat perbaikan H10 pada laporan pengujian). Hanya dipanggil untuk baris yang
    // BUKAN Izin/Sakit/Cuti (lihat pemanggil di riwayat()), sehingga logikanya sejalan dengan cabang "! $isIzin"
    // pada dataDetailPresensi().
    // Menggeser target jam pulang ke jam selesai Lembur yang sudah Disetujui untuk tanggal presensi ini, apabila
    // lebih akhir dari jam pulang shift biasa - konsisten dengan bisaPresensiPulang()/statusTampilan() di
    // PresensiService yang sudah lebih dulu memakai jam selesai lembur sebagai acuan. TANPA penyesuaian ini,
    // kalimat "Pulang lebih awal X menit" akan salah dihitung terhadap jam pulang shift biasa untuk karyawan
    // yang lemburnya disetujui, padahal acuan yang benar adalah jam selesai lembur (tanpa buffer) - buffer_akhir
    // shift hanya memengaruhi kapan TOMBOL presensi pulang aktif, bukan acuan Normal/Lebih Awal pada kalimat
    // keterangan (perbaikan bug: konfirmasi kondisi presensi pada laporan pengujian).
    private function jamPulangTargetEfektif(Presensi $presensi, Carbon $jamPulangTarget): Carbon
    {
        $jamSelesaiLembur = $this->presensiService->jamSelesaiLemburDisetujuiUntuk($presensi);

        return ($jamSelesaiLembur && $jamSelesaiLembur->greaterThan($jamPulangTarget))
            ? $jamSelesaiLembur
            : $jamPulangTarget;
    }

    private function keteranganOtomatisUntukPencarian(Presensi $presensi, ?Izin $izinJamPrefetched): ?string
    {
        $jamMasukTarget = $presensi->jadwal_masuk ?? $this->presensiService->jadwal($presensi->shift, $presensi->tanggal)['jam_masuk_target'];
        $jamPulangTarget = $presensi->jadwal_pulang ?? $this->presensiService->jadwal($presensi->shift, $presensi->tanggal)['jam_pulang_target'];
        $jamPulangTarget = $this->jamPulangTargetEfektif($presensi, $jamPulangTarget);

        ['sedang_berlangsung' => $sedangBerlangsung] = $this->presensiService->statusTampilan($presensi);

        $keteranganOtomatis = $this->keteranganPresensiOtomatis($presensi, $jamMasukTarget, $jamPulangTarget, $sedangBerlangsung, $izinJamPrefetched);

        return $presensi->keterangan ?: $keteranganOtomatis;
    }

    private function dataDetailPresensi(Presensi $presensi): array
    {
        // Status mentah kolom 'status' pada baris ini: masih bisa berupa Izin/Sakit/Cuti untuk baris "jaga-jaga"
        // dari IzinController::tandaiPresensiJam() (karyawan belum presensi masuk sama sekali), MAUPUN untuk
        // izin/sakit/cuti sehari penuh yang sebenarnya. Kedua kasus ini perlu dibedakan lebih lanjut di bawah
        // sebelum menentukan layout yang dipakai - lihat $isIzinPenuh.
        $isIzinStatus = in_array($presensi->status, ['Izin', 'Sakit', 'Cuti'], true);

        // Mengambil data pengajuan Izin/Sakit/Cuti yang disetujui dan mencakup tanggal presensi ini, khusus untuk baris berstatus Izin/Sakit/Cuti.
        $izinTerkait = $isIzinStatus
            ? Izin::whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
                ->where('id_karyawan', $presensi->id_karyawan)
                ->where('status', 'Disetujui')
                ->whereDate('tanggal_mulai', '<=', $presensi->tanggal)
                ->whereDate('tanggal_selesai', '>=', $presensi->tanggal)
                ->latest('id_izin')
                ->first()
            : null;

        $keteranganOtomatis = null;
        $keteranganLembur = null;
        $statusTampilan = $presensi->status;
        $sedangBerlangsung = false;
        // Menentukan status kedua (badge tambahan berdampingan dengan status utama), diisi apabila ada pengajuan izin durasi "Jam" yang disetujui untuk tanggal presensi ini.
        $statusSebagianHari = null;

        // Menangani baris presensi berstatus Izin/Sakit/Cuti yang sebenarnya berasal dari pengajuan
        // berdurasi "Jam" yang disetujui sebelum karyawan sempat presensi masuk (baris "jaga-jaga" dari
        // IzinController::tandaiPresensiJam()): "Jenis Izin" ditampilkan sebagai "... Sebagian Hari" dan
        // "Tanggal Ajuan" disertai jam pengajuannya, bukan seolah-olah izin/sakit sehari penuh seperti biasa.
        $isIzinJamSebagianHari = false;
        $jenisIzinTampilan = $presensi->status;

        // Menandai kondisi tsb ketika $izinTerkait yang ditemukan berdurasi "Jam" (bukan "Hari"), yang
        // hanya mungkin terjadi untuk baris Izin/Sakit karena baris Cuti selalu berdurasi "Hari".
        if ($isIzinStatus && $izinTerkait && $izinTerkait->durasi === 'Jam') {
            $isIzinJamSebagianHari = true;
            $jenisIzinTampilan = "{$izinTerkait->jenis} Sebagian Hari";
        }

        // Menentukan apakah baris ini genuinely Izin/Sakit/Cuti SEHARI PENUH (durasi "Hari") - hanya baris
        // inilah yang memakai layout khusus izin (Jenis Izin/Tanggal Ajuan/Alasan/Bukti) tanpa rincian jam
        // masuk/pulang, karena karyawan memang tidak diwajibkan presensi sama sekali pada hari itu. Baris
        // Izin/Sakit durasi "Jam" (Sebagian Hari) TETAP memakai layout presensi biasa di bawah, SEKALIPUN
        // status baris ini masih "Izin"/"Sakit" karena karyawan belum sempat presensi masuk sama sekali -
        // perbaikan bug: sebelumnya baris seperti ini tidak pernah menampilkan rincian jam masuk/pulang atau
        // kalimat keterangan gabungan sama sekali, karena ikut tersaring ke layout izin sehari penuh.
        $isIzinPenuh = $isIzinStatus && ! $isIzinJamSebagianHari;

        // Menghitung keterangan otomatis, status tampilan, dan status izin sebagian hari, untuk baris presensi biasa maupun baris izin durasi "Jam" (Sebagian Hari).
        if (! $isIzinPenuh) {
            // Mengambil jadwal jam masuk/pulang target: mengutamakan salinan yang tersimpan saat presensi masuk terjadi, dengan fallback ke perhitungan langsung dari shift untuk baris lama yang belum memiliki salinan tsb.
            $jamMasukTarget = $presensi->jadwal_masuk ?? $this->presensiService->jadwal($presensi->shift, $presensi->tanggal)['jam_masuk_target'];
            $jamPulangTarget = $presensi->jadwal_pulang ?? $this->presensiService->jadwal($presensi->shift, $presensi->tanggal)['jam_pulang_target'];
            $jamPulangTarget = $this->jamPulangTargetEfektif($presensi, $jamPulangTarget);

            // Menghitung status tampilan efektif dan status "sedang berlangsung", menentukan apakah judul form Status pada halaman ini "Sedang Berlangsung" atau "Status Akhir".
            ['status' => $statusTampilan, 'sedang_berlangsung' => $sedangBerlangsung] = $this->presensiService->statusTampilan($presensi);

            // Menangani baris "jaga-jaga" yang jendela presensinya sudah tertutup TANPA karyawan pernah
            // presensi masuk sama sekali: status utama ditampilkan sebagai "Alpha" (Tidak Presensi), bukan
            // label mentah "Izin"/"Sakit" dari baris jaga-jaga tsb - perbaikan bug, konsisten dengan definisi
            // "Tidak Presensi Masuk" pada Rekap Presensi.
            if ($isIzinStatus && $presensi->jam_masuk === null && ! $sedangBerlangsung) {
                $statusTampilan = 'Alpha';
            }

            // Memakai $izinTerkait yang sudah ditemukan di atas untuk baris "jaga-jaga" (belum ada query
            // Izin kedua yang sia-sia), atau mencari ulang untuk baris presensi nyata (Hadir/Terlambat/Alpha)
            // yang mungkin juga punya ajuan izin/sakit sebagian hari disetujui pada tanggal yang sama.
            $izinJam = $isIzinJamSebagianHari ? $izinTerkait : $this->izinJamDisetujuiUntuk($presensi);
            $statusSebagianHari = $izinJam ? "{$izinJam->jenis} Sebagian Hari" : null;

            // Menangani baris "jaga-jaga" Izin/Sakit Sebagian Hari yang tanggal presensinya BELUM TIBA (mis.
            // hari ini 17 Sep, ajuan disetujui untuk 19 Sep): status presensi (Hadir/Terlambat/Alpha) maupun
            // keterangan presensi (kalimat "Tidak presensi masuk", dsb) belum relevan sama sekali karena hari
            // itu belum berjalan sedikit pun - baru muncul begitu tanggalnya tiba dan karyawan benar-benar
            // presensi sesuai shift. Sebelum tanggal itu tiba, HANYA status dan keterangan Sebagian Hari
            // (jam ajuan izin/sakitnya) yang ditampilkan; $statusTampilan sengaja dikosongkan (null) supaya
            // badge status utama (Izin/Sakit mentah) tidak ikut tampil berdampingan dengan badge Sebagian
            // Hari, dan $keteranganOtomatis hanya berisi kalimat ajuan izinnya saja tanpa kalimat status
            // presensi. Begitu tanggalnya sudah berjalan (hari ini atau sudah lewat), perilaku lama tetap
            // berlaku apa adanya (kalimat status presensi + kalimat izin digabung seperti biasa).
            if ($isIzinJamSebagianHari && $presensi->tanggal->isFuture()) {
                $statusTampilan = null;
                $keteranganOtomatis = $this->kalimatIzinJam($izinJam);
            } else {
                $keteranganOtomatis = $this->keteranganPresensiOtomatis($presensi, $jamMasukTarget, $jamPulangTarget, $sedangBerlangsung, $izinJam);
            }
            $keteranganLembur = $this->keteranganLemburOtomatis($presensi, $sedangBerlangsung);
        }

        // Menyusun informasi "Libur Mendadak" apabila baris ini berasal dari pengajuan Izin/Sakit/Cuti
        // sehari penuh yang sudah Disetujui dan berpotensi terdampak, yaitu sebagian tanggal dalam
        // rentang pengajuan tsb kini bertepatan dengan Hari Libur (lihat App\Support\LiburMendadak).
        $infoLiburMendadak = null;
        if ($isIzinPenuh && $izinTerkait && \App\Support\LiburMendadak::berpotensiTerdampak($izinTerkait)) {
            $daftarLibur = \App\Models\HariLibur::daftarUntuk($presensi->karyawan);
            $infoLiburMendadak = \App\Support\LiburMendadak::pesanUntuk($izinTerkait, $daftarLibur);
        }

        return [
            'isIzin' => $isIzinPenuh,
            'izinTerkait' => $izinTerkait,
            'isIzinJamSebagianHari' => $isIzinJamSebagianHari,
            'jenisIzinTampilan' => $jenisIzinTampilan,
            'keteranganOtomatis' => $keteranganOtomatis,
            // Menentukan kalimat keterangan yang sesungguhnya ditampilkan: memakai keterangan manual (hasil Koreksi Presensi) apabila pernah diisi admin, atau kalimat otomatis apabila belum pernah dikoreksi.
            'keteranganTampilan' => $isIzinPenuh ? null : ($presensi->keterangan ?: $keteranganOtomatis),
            'keteranganLembur' => $keteranganLembur,
            'statusTampilan' => $statusTampilan,
            'sedangBerlangsung' => $sedangBerlangsung,
            'statusSebagianHari' => $statusSebagianHari,
            'infoLiburMendadak' => $infoLiburMendadak,
        ];
    }

    // Menampilkan halaman form Koreksi Presensi manual oleh admin untuk satu baris presensi berstatus Hadir/Terlambat/Alpha; baris Izin/Sakit/Cuti dikoreksi lewat halaman Pengajuan Izin, bukan di sini.
    public function edit(Presensi $presensi): View
    {
        $presensi->load(['karyawan.user', 'karyawan.jabatan', 'shift']);

        $detail = $this->dataDetailPresensi($presensi);

        // Membatasi akses halaman ini hanya untuk baris presensi yang bukan Izin/Sakit/Cuti.
        abort_if($detail['isIzin'], 403, 'Baris Izin/Sakit/Cuti tidak dikoreksi lewat halaman ini.');

        return view('presensi.riwayat-edit', array_merge(
            ['presensi' => $presensi],
            $detail,
            [
                // Menentukan daftar pilihan status yang dapat dikoreksi, dengan label "Tidak Presensi" untuk nilai database 'Alpha'; Izin/Sakit/Cuti sengaja tidak disertakan karena dikoreksi lewat halaman Pengajuan Izin.
                'statusList' => [
                    'Hadir' => 'Hadir',
                    'Terlambat' => 'Terlambat',
                    'Alpha' => 'Tidak Presensi',
                ],
                // Menentukan apakah kolom jam masuk/pulang dikunci hanya-baca, berlaku untuk sisi yang sudah memiliki bukti foto (direkam langsung oleh karyawan lewat tombol Presensi Masuk/Pulang).
                'masukReadonly' => (bool) $presensi->foto_masuk,
                'pulangReadonly' => (bool) $presensi->foto_pulang,
            ]
        ));
    }

    // Menangani proses penyimpanan koreksi manual admin atas satu baris presensi, termasuk validasi jam masuk/pulang, penguncian kolom yang sudah memiliki bukti foto, dan penyusunan keterangan otomatis apabila tidak diisi manual.
    public function update(Request $request, Presensi $presensi): RedirectResponse
    {
        // Membatasi akses koreksi hanya untuk baris presensi yang bukan Izin/Sakit/Cuti SEHARI PENUH. Memakai
        // dataDetailPresensi() (bukan pengecekan status mentah) agar konsisten dengan edit() dan blade
        // riwayat-detail: baris izin/sakit durasi "Jam" (Sebagian Hari) tetap boleh dikoreksi lewat sini
        // meski status mentahnya masih "Izin"/"Sakit" (karyawan belum sempat presensi masuk sama sekali).
        abort_if(
            $this->dataDetailPresensi($presensi)['isIzin'],
            403,
            'Baris Izin/Sakit/Cuti tidak dikoreksi lewat halaman ini.'
        );

        // Memastikan data koreksi valid, termasuk status, tanggal dan jam masuk/pulang (dikirim sebagai dua input terpisah agar format 24 jam WIB konsisten), serta menit terlambat.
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

        // Menentukan apakah kolom jam masuk/pulang dikunci hanya-baca di sisi server, berlaku untuk sisi yang sudah memiliki bukti foto agar tidak dapat diubah lewat manipulasi request.
        $masukReadonly = (bool) $presensi->foto_masuk;
        $pulangReadonly = (bool) $presensi->foto_pulang;

        // Menentukan nilai jam masuk final: memakai nilai lama apabila terkunci hanya-baca, atau menggabungkan tanggal dan jam hasil input admin.
        $jamMasuk = $masukReadonly
            ? $presensi->jam_masuk
            : ((($data['jam_masuk_tanggal'] ?? null) && ($data['jam_masuk_jam'] ?? null))
                ? Carbon::parse("{$data['jam_masuk_tanggal']} {$data['jam_masuk_jam']}")
                : null);
        // Menentukan nilai jam pulang final: memakai nilai lama apabila terkunci hanya-baca, atau menggabungkan tanggal dan jam hasil input admin.
        $jamPulang = $pulangReadonly
            ? $presensi->jam_pulang
            : ((($data['jam_pulang_tanggal'] ?? null) && ($data['jam_pulang_jam'] ?? null))
                ? Carbon::parse("{$data['jam_pulang_tanggal']} {$data['jam_pulang_jam']}")
                : null);

        // Memastikan jam pulang tidak lebih awal dari jam masuk apabila keduanya terisi.
        if ($jamMasuk && $jamPulang && $jamPulang->lessThan($jamMasuk)) {
            return back()->withInput()->withErrors([
                'jam_pulang_jam' => 'Jam pulang tidak boleh lebih awal dari jam masuk.',
            ]);
        }

        // Validasi silang antarkolom (status vs jam vs menit terlambat) - SEBELUMNYA tidak ada sama sekali,
        // sehingga admin bisa menyimpan kombinasi yang saling bertentangan (mis. status Hadir tanpa jam masuk
        // sama sekali, status Alpha padahal jam masuk terisi, atau status Terlambat dengan menit_terlambat 0)
        // yang kemudian ditampilkan apa adanya di Riwayat/Rekap Presensi (perbaikan bug, konsisten dengan
        // temuan pengujian mengenai validasi koreksi manual). Hanya berlaku untuk kolom yang TIDAK terkunci
        // hanya-baca ($masukReadonly/$pulangReadonly) - nilai yang sudah direkam sistem lewat presensi
        // langsung karyawan selalu dianggap benar dan tidak divalidasi ulang di sini.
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

            // Membatasi tanggal jam masuk yang diinput manual agar tetap sama dengan tanggal baris presensi ini -
            // baris presensi lain (tanggal berbeda) harus dikoreksi lewat baris presensi miliknya sendiri.
            if ($jamMasuk && ! $jamMasuk->isSameDay($presensi->tanggal)) {
                return back()->withInput()->withErrors([
                    'jam_masuk_tanggal' => 'Tanggal jam masuk harus sama dengan tanggal baris presensi ini ('.$presensi->tanggal->toDateString().').',
                ]);
            }
        }

        if (! $pulangReadonly && $jamPulang) {
            // Jam pulang boleh berada di tanggal baris ini ATAU esoknya (mengakomodasi lembur lintas tengah
            // malam yang jam pulangnya sungguh-sungguh terjadi setelah tengah malam), tapi tidak lebih dari itu.
            $selisihHari = $presensi->tanggal->copy()->startOfDay()->diffInDays($jamPulang->copy()->startOfDay(), false);
            if ($selisihHari < 0 || $selisihHari > 1) {
                return back()->withInput()->withErrors([
                    'jam_pulang_tanggal' => 'Tanggal jam pulang harus sama dengan tanggal baris presensi ini ('.$presensi->tanggal->toDateString().') atau esoknya.',
                ]);
            }
        }

        // Menentukan menit_terlambat final: HANYA relevan untuk status Terlambat (dan wajib > 0 agar tidak
        // kontradiktif dengan keterangan otomatis - lihat perbaikan terkait pada PresensiService::presensiMasuk());
        // untuk status Hadir/Alpha nilainya SELALU dipaksa 0, mengabaikan input manual, karena menit keterlambatan
        // tidak relevan untuk kedua status tsb (perbaikan bug: sebelumnya nilai input apa pun diterima mentah-mentah
        // untuk status mana pun).
        if ($data['status'] === 'Terlambat' && (int) ($data['menit_terlambat'] ?? 0) < 1) {
            return back()->withInput()->withErrors([
                'menit_terlambat' => 'Menit terlambat wajib diisi minimal 1 untuk status Terlambat.',
            ]);
        }
        $menitTerlambat = $data['status'] === 'Terlambat' ? (int) $data['menit_terlambat'] : 0;

        // Menentukan kalimat keterangan final: memakai input manual admin apabila diisi, atau menghitung ulang kalimat otomatis berdasarkan data hasil koreksi.
        $keterangan = filled($data['keterangan'] ?? null)
            ? $data['keterangan']
            : $this->keteranganOtomatisKoreksi($presensi, $data['status'], $jamMasuk, $jamPulang, $menitTerlambat);

        // Memperbarui data presensi dengan hasil koreksi admin, beserta jejak audit (siapa dan kapan) bila kolom auditnya sudah ada.
        $atributKoreksi = [
            'status' => $data['status'],
            'jam_masuk' => $jamMasuk,
            'jam_pulang' => $jamPulang,
            'menit_terlambat' => $menitTerlambat,
            'keterangan' => $keterangan,
        ];
        if (\App\Support\Skema::punya('presensi', ['dikoreksi_oleh', 'dikoreksi_pada'])) {
            $atributKoreksi['dikoreksi_oleh'] = $request->session()->get('auth_user.id_user');
            $atributKoreksi['dikoreksi_pada'] = Carbon::now();
        }
        $presensi->update($atributKoreksi);

        // Menampilkan pesan sukses setelah data berhasil dikoreksi.
        Toast::success('Data presensi berhasil dikoreksi.');

        return redirect()->route('presensi.riwayat.detail', $presensi);
    }

    // Menyusun kalimat "Keterangan Koreksi" otomatis berdasarkan status/jam/menit terlambat hasil koreksi admin, dengan menghitungnya lewat data sementara yang dilewatkan ke dataDetailPresensi() agar rumus kalimatnya tidak diduplikasi.
    private function keteranganOtomatisKoreksi(Presensi $presensi, string $status, ?Carbon $jamMasuk, ?Carbon $jamPulang, int $menitTerlambat): string
    {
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

        $detail = $this->dataDetailPresensi($sementara);

        // Menyediakan kalimat fallback sederhana apabila status hasil koreksi adalah Izin/Sakit/Cuti, yang tidak memiliki kalimat otomatis P1-P7.
        return $detail['keteranganOtomatis'] ?? "Status diubah menjadi {$status} lewat Koreksi Presensi.";
    }

    // Menyusun kalimat otomatis untuk kolom "Keterangan" presensi harian, berdasarkan selisih jam masuk/pulang aktual terhadap jadwal shift, digabungkan dengan kalimat izin sebagian hari jika ada.
    private function keteranganPresensiOtomatis(Presensi $presensi, Carbon $jamMasukTarget, Carbon $jamPulangTarget, bool $sedangBerlangsung, ?Izin $izinJam = null): string
    {
        $bagianMasuk = $this->bagianKeteranganMasuk($presensi, $jamMasukTarget);

        // Menangani kondisi ketika presensi masih berlangsung: keterangan hanya berisi bagian masuk, apa pun
        // kondisi jam_masuk saat ini (termasuk belum presensi masuk sama sekali), karena bagian pulang belum
        // relevan sedikit pun sampai presensi ini final - perbaikan bug: pengecekan ini DIPINDAH ke urutan
        // paling awal (sebelum pengecekan "tidak presensi sama sekali" di bawah), karena sebelumnya baris yang
        // masih sedang berlangsung TAPI jam_masuk-nya juga masih kosong (karyawan belum sempat presensi masuk
        // sama sekali pada saat ini) malah salah menampilkan kalimat final generik "Tidak presensi." alih-alih
        // "Tidak presensi masuk." yang seharusnya (konfirmasi kondisi presensi pada laporan pengujian).
        if ($sedangBerlangsung) {
            return $this->tambahkanKalimatIzinJam("{$bagianMasuk}.", $izinJam);
        }

        // Menangani kondisi FINAL ketika karyawan sama sekali tidak presensi masuk maupun pulang.
        if (! $presensi->jam_masuk && ! $presensi->jam_pulang) {
            return $this->tambahkanKalimatIzinJam('Tidak presensi.', $izinJam);
        }

        // Menangani kondisi ketika karyawan tidak presensi PULANG sama sekali, TETAPI presensi masuknya sendiri
        // tergolong Normal (tepat waktu) - disederhanakan hanya menjadi "Tidak Presensi Pulang." tanpa ikut
        // menyebut sisi masuk yang memang tidak bermasalah (konfirmasi kondisi presensi pada laporan pengujian).
        if (! $presensi->jam_pulang && $this->masukNormal($presensi, $jamMasukTarget)) {
            return $this->tambahkanKalimatIzinJam('Tidak Presensi Pulang.', $izinJam);
        }

        $bagianPulang = $this->bagianKeteranganPulang($presensi, $jamPulangTarget);

        // Menangani kondisi ketika karyawan tidak presensi MASUK sama sekali, TETAPI presensi pulangnya sendiri
        // tergolong Normal (tidak lebih awal dari jadwal) - disederhanakan hanya menjadi "Tidak Presensi Masuk."
        // tanpa ikut menyebut sisi pulang yang memang tidak bermasalah.
        if (! $presensi->jam_masuk && $this->pulangNormal($presensi, $jamPulangTarget)) {
            return $this->tambahkanKalimatIzinJam('Tidak Presensi Masuk.', $izinJam);
        }

        // Menangani kondisi ketika masuk maupun pulang sama-sama tergolong normal, keterangan disederhanakan menjadi "Tepat waktu." saja.
        if ($this->masukNormal($presensi, $jamMasukTarget) && $this->pulangNormal($presensi, $jamPulangTarget)) {
            return $this->tambahkanKalimatIzinJam('Tepat waktu.', $izinJam);
        }

        // Menangani kondisi ketika presensi pulang SUDAH TERISI dan tergolong Normal (tidak lebih awal), TETAPI
        // presensi masuknya sendiri TIDAK normal (lebih awal atau terlambat): keterangan disederhanakan hanya
        // menjadi bagian masuk saja, tanpa ikut menyebut sisi pulang yang memang tidak bermasalah - simetris
        // dengan penyederhanaan "Tidak Presensi Pulang."/"Tidak Presensi Masuk." di atas untuk kasus jam kosong,
        // hanya saja di sini jam_pulang tetap terisi (bukan kosong). Sisi pulang yang bermasalah (lebih awal
        // atau tidak presensi pulang sama sekali) TETAP disebutkan lewat baris gabungan di bawah, karena hanya
        // pulang yang genuinely Normal yang boleh dilewatkan (konfirmasi kondisi presensi pada laporan pengujian).
        if ($presensi->jam_pulang && $this->pulangNormal($presensi, $jamPulangTarget)) {
            return $this->tambahkanKalimatIzinJam("{$bagianMasuk}.", $izinJam);
        }

        return $this->tambahkanKalimatIzinJam("{$bagianMasuk}, {$bagianPulang}.", $izinJam);
    }

    // Menentukan apakah presensi masuk tergolong "Normal": sudah presensi masuk, tidak lebih awal dari jadwal, dan tidak melewati batas toleransi keterlambatan.
    private function masukNormal(Presensi $presensi, Carbon $jamMasukTarget): bool
    {
        return $presensi->jam_masuk
            && ! $presensi->jam_masuk->lessThan($jamMasukTarget)
            && $presensi->menit_terlambat <= 0;
    }

    // Menentukan apakah presensi pulang tergolong "Normal": sudah presensi pulang dan tidak lebih awal dari jadwal.
    private function pulangNormal(Presensi $presensi, Carbon $jamPulangTarget): bool
    {
        return $presensi->jam_pulang && ! $presensi->jam_pulang->lessThan($jamPulangTarget);
    }

    // Mengambil pengajuan Izin/Sakit durasi "Jam" yang sudah Disetujui untuk tanggal presensi ini, langsung dari data pengajuan Izin agar tetap akurat walau kolom keterangan presensi diedit manual.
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

    // Menyusun kalimat pengajuan izin durasi "Jam" saja (mis. "Sakit mulai dari 08:00 WIB sampai 10:00 WIB"),
    // tanpa embel-embel kalimat status presensi apa pun - dipakai baik oleh tambahkanKalimatIzinJam() (digabung
    // dengan kalimat masuk/pulang untuk baris yang tanggalnya sudah berjalan) maupun langsung oleh
    // dataDetailPresensi() untuk baris "jaga-jaga" Sebagian Hari yang tanggalnya BELUM TIBA (lihat catatan di
    // dataDetailPresensi()), karena baris tsb tidak boleh ikut menyebut status presensi ("Tidak presensi
    // masuk", dst) yang belum relevan sama sekali.
    private function kalimatIzinJam(Izin $izinJam): string
    {
        $rentang = $izinJam->rentangJam();

        return $rentang
            ? "{$izinJam->jenis} mulai dari {$rentang['mulai']} WIB sampai {$rentang['selesai']} WIB"
            : "{$izinJam->jenis}: " . ($izinJam->alasan ?: 'tidak ada alasan yang dicantumkan');
    }

    // Menggabungkan kalimat keterangan dasar dengan kalimat izin sebagian hari sebagai baris kedua, apabila ada pengajuan izin durasi "Jam" yang relevan; jika tidak ada, kalimat dasar dikembalikan apa adanya.
    private function tambahkanKalimatIzinJam(string $kalimatDasar, ?Izin $izinJam): string
    {
        // Memastikan ada pengajuan izin durasi "Jam" yang relevan sebelum kalimat tambahan disusun.
        if (! $izinJam) {
            return $kalimatDasar;
        }

        return "{$kalimatDasar}\n{$this->kalimatIzinJam($izinJam)}";
    }

    // Menyusun bagian "masuk" dari kalimat keterangan otomatis, berdasarkan selisih jam masuk aktual terhadap jadwal target.
    private function bagianKeteranganMasuk(Presensi $presensi, Carbon $jamMasukTarget): string
    {
        // Menangani kondisi ketika karyawan tidak presensi masuk sama sekali.
        if (! $presensi->jam_masuk) {
            return 'Tidak presensi masuk';
        }

        $menitLebihAwal = $presensi->jam_masuk->lessThan($jamMasukTarget)
            ? $presensi->jam_masuk->diffInMinutes($jamMasukTarget) : 0;
        // Menangani kondisi ketika presensi masuk lebih awal dari jadwal.
        if ($menitLebihAwal > 0) {
            return "Masuk lebih awal {$menitLebihAwal} menit";
        }

        // Menangani kondisi ketika presensi masuk melewati batas toleransi keterlambatan.
        if ($presensi->menit_terlambat > 0) {
            return "Terlambat {$presensi->menit_terlambat} menit";
        }

        return 'Masuk tepat waktu';
    }

    // Menyusun bagian "pulang" dari kalimat keterangan otomatis, berdasarkan selisih jam pulang aktual terhadap jadwal target; hanya dipakai untuk baris yang sudah final.
    private function bagianKeteranganPulang(Presensi $presensi, Carbon $jamPulangTarget): string
    {
        // Menangani kondisi ketika karyawan tidak presensi pulang sama sekali.
        if (! $presensi->jam_pulang) {
            return 'Tidak presensi pulang';
        }

        $menitPulangLebihAwal = $presensi->jam_pulang->lessThan($jamPulangTarget)
            ? $presensi->jam_pulang->diffInMinutes($jamPulangTarget) : 0;
        // Menangani kondisi ketika presensi pulang lebih awal dari jadwal.
        if ($menitPulangLebihAwal > 0) {
            return "Pulang lebih awal {$menitPulangLebihAwal} menit";
        }

        return "Pulang pukul {$presensi->jam_pulang->format('H:i')} WIB";
    }

    // Menyusun kalimat otomatis untuk kolom "Keterangan Lembur", berdasarkan pengajuan Lembur yang sudah Disetujui pada tanggal presensi yang sama.
    // Menyusun kalimat keterangan lembur otomatis untuk baris presensi ini, berbeda kata kerja tergantung apakah
    // presensi masih berlangsung ("Akan melakukan...") atau sudah final ("Telah melakukan...") - konfirmasi
    // kondisi presensi pada laporan pengujian.
    private function keteranganLemburOtomatis(Presensi $presensi, bool $sedangBerlangsung): string
    {
        $izinLembur = Izin::where('id_karyawan', $presensi->id_karyawan)
            ->where('jenis', 'Lembur')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $presensi->tanggal)
            ->first();

        // Memastikan ada pengajuan lembur yang disetujui pada tanggal ini sebelum kalimat keterangan lembur disusun.
        if (! $izinLembur) {
            return 'Tidak ada lembur.';
        }

        $rentang = $izinLembur->rentangLembur();
        $alasan = $izinLembur->alasan ?: 'tidak ada alasan yang dicantumkan';

        // Menentukan kata kerja sesuai status presensi saat ini: "Akan melakukan" selagi presensi masih
        // berlangsung (lembur belum tentu selesai dijalankan), atau "Telah melakukan" setelah presensi final.
        $kataKerja = $sedangBerlangsung ? 'Akan melakukan' : 'Telah melakukan';

        // Menangani kondisi ketika rentang jam lembur belum ditentukan.
        if (! $rentang) {
            return "{$kataKerja} lembur (durasi belum ditentukan) karena {$alasan}.";
        }

        $mulai = Carbon::createFromFormat('H:i', $rentang['mulai']);
        $selesai = Carbon::createFromFormat('H:i', $rentang['selesai']);
        // Menangani kondisi lembur lintas tengah malam, dengan menggeser waktu selesai ke hari berikutnya.
        if ($selesai->lessThanOrEqualTo($mulai)) {
            $selesai->addDay();
        }

        $menit = $mulai->diffInMinutes($selesai);
        $jam = intdiv($menit, 60);
        $sisaMenit = $menit % 60;

        return "{$kataKerja} lembur selama {$jam} jam {$sisaMenit} menit karena {$alasan}.";
    }

    // Mengambil data karyawan milik akun user yang sedang login, beserta relasi shift dan jabatan.
    private function currentKaryawan(): Karyawan
    {
        return Karyawan::where('id_user', $this->currentUserId())->with(['shift', 'jabatan'])->firstOrFail();
    }

    // Mengambil id_user milik akun yang sedang login dari data sesi.
    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}