<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Support\ArsipFoto;
use App\Support\FaceRecognition;
use App\Support\KompresiGambar;
use App\Support\Liveness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

// Digunakan untuk menyediakan halaman Uji Coba Presensi (sementara) bagi admin: menguji verifikasi lokasi, verifikasi wajah dan liveness, serta optimasi foto dengan aturan yang sama seperti presensi sungguhan.
// Controller ini tidak menyimpan presensi, foto, atau data apa pun ke database; berkas unggahan hanya diproses sementara lalu dihapus, dan tantangan liveness uji coba memakai kunci sesi tersendiri sehingga tidak mengganggu presensi yang sedang dibuka.
class UjiCobaController extends Controller
{
    // Memastikan halaman uji coba hanya dapat dibuka ketika UJI_COBA_AKTIF=true; selain itu halaman tampil sebagai tidak ditemukan.
    // Pemeriksaan dipanggil di awal setiap metode (bukan lewat middleware pada constructor) karena Controller dasar proyek ini tidak menyediakan metode middleware().
    private function pastikanAktif(): void
    {
        abort_unless(config('ujicoba.aktif'), 404);
    }

    // Menampilkan halaman uji coba beserta data yang dibutuhkan peramban: titik presensi, daftar karyawan yang memiliki foto referensi wajah, tantangan liveness, aturan optimasi foto, dan diagnosa server.
    public function index(): View
    {
        $this->pastikanAktif();

        $pengaturan = Pengaturan::aktif();

        // Mengambil karyawan yang sudah memiliki sidik wajah referensi karena hanya mereka yang dapat diuji Face Recognition-nya.
        $karyawan = Karyawan::with('user')
            ->whereNotNull('face_descriptor')
            ->get()
            ->map(fn (Karyawan $k) => ['id' => $k->id_karyawan, 'nama' => $k->user->nama ?? ('Karyawan #' . $k->id_karyawan)])
            ->sortBy('nama')
            ->values()
            ->all();

        $data = [
            'token' => csrf_token(),
            'url' => [
                'lokasi' => route('uji-coba.lokasi'),
                'wajah' => route('uji-coba.wajah'),
                'wajah_gambar' => route('uji-coba.wajah-gambar'),
                'kompres' => route('uji-coba.kompres'),
            ],
            'titik' => [
                'lat' => $pengaturan->latitude,
                'lon' => $pengaturan->longitude,
                'radius' => $pengaturan->radiusMeter(),
                'radius_aktif' => (bool) $pengaturan->gunakan_radius_lokasi,
                'foto_aktif' => (bool) $pengaturan->gunakan_foto_selfie,
            ],
            'tantangan' => $this->terbitkanTantangan(),
            'ambang_wajah' => FaceRecognition::ambang(),
            'retensi' => ArsipFoto::retensi(),
            'foto' => [
                'sisi_presensi' => (int) config('foto.sisi_presensi', 800),
                'mutu_presensi' => (int) config('foto.mutu_presensi', 72),
                'sisi_bukti' => (int) config('foto.sisi_bukti', 1400),
                'mutu_bukti' => (int) config('foto.mutu_bukti', 78),
                'target_bukti_kb' => (int) config('foto.target_bukti_kb', 700),
            ],
        ];

        // Menyusun diagnosa lingkungan server yang relevan dengan kompresi foto di hosting cPanel.
        $diagnosa = [
            'PHP' => PHP_VERSION,
            'Ekstensi GD (kompresi foto)' => extension_loaded('gd') ? 'aktif' : 'TIDAK aktif',
            'Dukungan WebP pada GD' => function_exists('imagecreatefromwebp') ? 'ada' : 'tidak ada',
            'Ekstensi EXIF (orientasi foto)' => function_exists('exif_read_data') ? 'aktif' : 'tidak aktif',
            'memory_limit' => (string) ini_get('memory_limit'),
            'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
            'post_max_size' => (string) ini_get('post_max_size'),
            'Ruang disk bebas' => ($bebas = @disk_free_space(storage_path('app'))) ? round($bebas / 1073741824, 1) . ' GB' : 'tidak diketahui',
            'Pembersihan foto otomatis' => config('foto.arsip_aktif') ? 'aktif' : 'belum diaktifkan',
        ];

        return view('uji-coba.index', ['data' => $data, 'karyawan' => $karyawan, 'diagnosa' => $diagnosa]);
    }

    // Menilai satu pembacaan GPS dengan urutan aturan yang sama seperti PresensiController::validasiLokasiFoto(): akurasi lebih dari 150 m ditolak, lalu jarak dibandingkan radius, dan akurasi yang belum cukup untuk memastikan posisi di luar radius ditandai tersendiri.
    public function lokasi(Request $request): JsonResponse
    {
        $this->pastikanAktif();

        $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0'],
        ]);

        $pengaturan = Pengaturan::aktif();
        $akurasi = (float) $request->accuracy;
        $jarak = $pengaturan->jarakDariLokasi((float) $request->latitude, (float) $request->longitude);
        $radius = $pengaturan->radiusMeter();
        $batasAkurasi = 150;

        // Menentukan hasil penilaian lokasi berdasarkan akurasi GPS, ketersediaan titik acuan, dan jarak terhadap radius.
        [$status, $pesan] = match (true) {
            $akurasi > $batasAkurasi => ['akurasi_rendah', 'Akurasi GPS terlalu rendah (±' . round($akurasi) . ' m, batas ' . $batasAkurasi . ' m); presensi akan ditolak.'],
            $jarak === null => ['titik_kosong', 'Titik acuan presensi belum diatur pada Pengaturan; presensi tidak dibatasi lokasi.'],
            $jarak <= $radius => ['dalam_radius', 'Posisi berada di dalam radius presensi.'],
            $jarak - $akurasi <= $radius => ['akurasi_belum_cukup', 'Posisi sekitar ' . (int) ceil($jarak) . ' m dari titik presensi (batas ' . (int) round($radius) . ' m), tetapi akurasi GPS belum cukup untuk memastikan berada di luar radius; presensi akan ditolak sampai akurasi membaik.'],
            default => ['luar_radius', 'Posisi berada di luar radius presensi, sekitar ' . (int) ceil($jarak) . ' m dari titik presensi (batas ' . (int) round($radius) . ' m); presensi akan ditolak.'],
        };

        return response()->json([
            'status' => $status,
            'pesan' => $pesan,
            'jarak' => $jarak === null ? null : round($jarak, 1),
            'radius' => round($radius, 1),
            'akurasi' => round($akurasi, 1),
            'batas_akurasi' => $batasAkurasi,
            'radius_aktif' => (bool) $pengaturan->gunakan_radius_lokasi,
        ]);
    }

    // Menilai foto wajah terhadap sidik wajah referensi karyawan terpilih (Face Recognition) dan hasil tantangan Liveness Detection, memakai kelas yang sama seperti presensi sungguhan, lalu menerbitkan tantangan baru untuk percobaan berikutnya.
    public function wajah(Request $request): JsonResponse
    {
        $this->pastikanAktif();

        $request->validate([
            'id_karyawan' => ['required', 'integer', 'exists:karyawan,id_karyawan'],
            'face_descriptor' => ['nullable', 'string', 'max:20000'],
            'liveness' => ['nullable', 'string', 'max:20000'],
        ]);

        $karyawan = Karyawan::findOrFail($request->id_karyawan);

        // Menilai wajah pada foto terhadap sidik wajah referensi karyawan.
        [$statusWajah, $jarakWajah] = FaceRecognition::tentukan($karyawan->face_descriptor, $request->input('face_descriptor'), true);

        // Menilai liveness memakai tantangan uji coba: tantangan presensi sungguhan di sesi disimpan sementara lalu dikembalikan agar presensi yang sedang dibuka di tab lain tidak terganggu.
        // Kunci sesi liveness_tantangan harus sama dengan KUNCI_SESI pada App\Support\Liveness.
        $tantanganAsli = session()->get('liveness_tantangan');
        session()->put('liveness_tantangan', session()->pull('uji_coba_liveness'));
        [$statusLiveness, $jenisTantangan] = Liveness::tentukan($request->input('liveness'), $request->input('face_descriptor'), true, 'kamera');
        $tantanganAsli ? session()->put('liveness_tantangan', $tantanganAsli) : session()->forget('liveness_tantangan');

        return response()->json([
            'wajah' => [
                'status' => $statusWajah,
                'label' => FaceRecognition::label($statusWajah),
                'jarak' => $jarakWajah,
                'ambang' => FaceRecognition::ambang(),
            ],
            'liveness' => [
                'aktif' => Liveness::aktif(),
                'status' => $statusLiveness,
                'label' => Liveness::label($statusLiveness),
                'tantangan' => $jenisTantangan,
                'label_tantangan' => Liveness::labelTantangan($jenisTantangan),
            ],
            'tantangan_baru' => $this->terbitkanTantangan(),
        ]);
    }

    // Menilai Face Recognition pada gambar uji optimasi: sidik wajah dari gambar asli, hasil peramban, dan hasil server (dihitung di peramban) dinilai terhadap foto referensi karyawan terpilih memakai aturan yang sama seperti presensi sungguhan, lalu jarak antar versi dihitung.
    // Tanpa karyawan pembanding, hanya terdeteksi atau tidaknya wajah dan jarak antar versi yang dinilai; jarak antar versi yang kecil menunjukkan kompresi tidak mengubah pengenalan wajah.
    public function wajahGambar(Request $request): JsonResponse
    {
        $this->pastikanAktif();

        $request->validate([
            'id_karyawan' => ['nullable', 'integer', 'exists:karyawan,id_karyawan'],
            'asli' => ['nullable', 'string', 'max:20000'],
            'peramban' => ['nullable', 'string', 'max:20000'],
            'server' => ['nullable', 'string', 'max:20000'],
        ]);

        $karyawan = $request->filled('id_karyawan') ? Karyawan::find($request->id_karyawan) : null;
        $sidik = [];
        $versi = [];

        // Menilai setiap versi gambar: apakah wajah terdeteksi, dan bila ada karyawan pembanding, hasil Face Recognition beserta jaraknya.
        foreach (['asli', 'peramban', 'server'] as $kunci) {
            $sidik[$kunci] = FaceRecognition::uraiDescriptor($request->input($kunci));
            $item = ['wajah_terdeteksi' => $sidik[$kunci] !== null, 'status' => null, 'label' => null, 'jarak' => null];

            if ($sidik[$kunci] !== null && $karyawan) {
                [$status, $jarak] = FaceRecognition::tentukan($karyawan->face_descriptor, $request->input($kunci), true);
                $item = array_merge($item, ['status' => $status, 'label' => FaceRecognition::label($status), 'jarak' => $jarak]);
            }

            $versi[$kunci] = $item;
        }

        // Menghitung jarak sidik wajah antar versi gambar; makin kecil makin sedikit pengaruh kompresi terhadap pengenalan wajah.
        $selisih = [];
        foreach ([['asli', 'peramban'], ['asli', 'server'], ['peramban', 'server']] as [$a, $b]) {
            $selisih[$a . '_' . $b] = ($sidik[$a] !== null && $sidik[$b] !== null) ? round(FaceRecognition::jarak($sidik[$a], $sidik[$b]), 4) : null;
        }

        return response()->json([
            'ada_pembanding' => $karyawan !== null,
            'ambang' => FaceRecognition::ambang(),
            'versi' => $versi,
            'selisih' => $selisih,
        ]);
    }

    // Mengompres gambar yang diunggah dengan aturan optimasi foto (foto presensi atau bukti izin) pada berkas sementara, melaporkan ukuran sebelum dan sesudah beserta waktu prosesnya, lalu menghapus semua berkas sementara.
    public function kompres(Request $request): JsonResponse
    {
        $this->pastikanAktif();

        $request->validate([
            'foto' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:' . (int) config('ujicoba.maks_unggah_kb', 10240)],
            'jenis' => ['required', 'in:presensi,bukti'],
        ]);

        // Menegaskan bahwa disk adalah penyimpanan berkas lokal (FilesystemAdapter) yang memiliki metode path().
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk('local');
        $path = $request->file('foto')->store('uji-coba-sementara', 'local');
        $hasilPath = $path;

        try {
            $lama = $disk->size($path);
            $infoLama = @getimagesize($disk->path($path));

            // Memilih aturan ukuran sesuai jenis gambar: foto presensi atau bukti izin, sama seperti pada config/foto.php.
            $bukti = $request->jenis === 'bukti';
            $awal = hrtime(true);
            $proses = KompresiGambar::proses(
                'local',
                $path,
                (int) config($bukti ? 'foto.sisi_bukti' : 'foto.sisi_presensi', $bukti ? 1400 : 800),
                (int) config($bukti ? 'foto.mutu_bukti' : 'foto.mutu_presensi', $bukti ? 78 : 72),
                (int) config($bukti ? 'foto.target_bukti_kb' : 'foto.target_presensi_kb', $bukti ? 700 : 100) * 1024
            );
            $waktuMs = (hrtime(true) - $awal) / 1e6;
            $hasilPath = $proses['path'];

            $baru = $disk->size($hasilPath);
            $infoBaru = @getimagesize($disk->path($hasilPath));

            // Menyertakan pratinjau hasil sebagai data URL (maksimal 600 KB) karena CSP hanya mengizinkan gambar dari origin sendiri dan data URL.
            $pratinjau = ($infoBaru && $baru <= 614400)
                ? 'data:' . $infoBaru['mime'] . ';base64,' . base64_encode($disk->get($hasilPath))
                : null;

            return response()->json([
                'gd_aktif' => extension_loaded('gd'),
                'diubah' => $proses['berubah'],
                'ukuran_unggah' => $lama,
                'ukuran_hasil' => $baru,
                'dimensi_unggah' => $infoLama ? $infoLama[0] . 'x' . $infoLama[1] : null,
                'dimensi_hasil' => $infoBaru ? $infoBaru[0] . 'x' . $infoBaru[1] : null,
                'format_hasil' => $infoBaru['mime'] ?? null,
                'waktu_ms' => round($waktuMs, 1),
                'pratinjau' => $pratinjau,
            ]);
        } finally {
            // Menghapus berkas sementara (asli dan hasil kompresi) apa pun hasil prosesnya.
            $disk->delete(array_unique([$path, $hasilPath]));
        }
    }

    // Menerbitkan tantangan liveness untuk uji coba memakai pembangkit yang sama dengan presensi sungguhan, lalu memindahkannya ke kunci sesi uji coba dan mengembalikan tantangan presensi asli ke tempatnya agar tidak tertimpa.
    private function terbitkanTantangan(): ?array
    {
        $asli = session()->get('liveness_tantangan');
        $tantangan = Liveness::terbitkan();

        if ($tantangan !== null) {
            session()->put('uji_coba_liveness', session()->get('liveness_tantangan'));
        }

        $asli ? session()->put('liveness_tantangan', $asli) : session()->forget('liveness_tantangan');

        return $tantangan;
    }
}