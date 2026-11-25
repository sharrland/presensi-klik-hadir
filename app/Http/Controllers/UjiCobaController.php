<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\Pengaturan;
use App\Models\Presensi;
use App\Support\ArsipFoto;
use App\Support\FaceRecognition;
use App\Support\ImageHash;
use App\Support\KompresiGambar;
use App\Support\Liveness;
use App\Support\VerifikasiPresensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

// Digunakan untuk menyediakan halaman Uji Coba Presensi (sementara) bagi admin: menguji verifikasi lokasi, verifikasi foto kamera (Face Recognition dan liveness), verifikasi foto galeri (Face Recognition dan dHash), serta optimasi foto dengan aturan yang sama seperti presensi sungguhan.
// Controller ini tidak menyimpan presensi, foto, atau data apa pun ke database; berkas unggahan hanya diproses sementara lalu dihapus, tantangan liveness uji coba memakai kunci sesi tersendiri sehingga tidak mengganggu presensi yang sedang dibuka, dan dHash foto galeri uji coba hanya disimpan di sesi admin agar deteksi foto lama dapat dicoba tanpa presensi sungguhan.
class UjiCobaController extends Controller
{
    // Menentukan kunci sesi tempat dHash foto galeri uji coba disimpan per karyawan, dan jumlah maksimal dHash yang disimpan per karyawan.
    private const KUNCI_SESI_HASH = 'uji_coba_hash_galeri';
    private const MAKS_HASH_SESI = 20;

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
                'galeri' => route('uji-coba.galeri'),
                'galeri_reset' => route('uji-coba.galeri-reset'),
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
            'ambang_mirip' => ImageHash::AMBANG_MIRIP,
            'retensi' => ArsipFoto::retensi(),
            'foto' => [
                'sisi_presensi' => (int) config('foto.sisi_presensi', 800),
                'mutu_presensi' => (int) config('foto.mutu_presensi', 72),
                'target_presensi_kb' => (int) config('foto.target_presensi_kb', 100),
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

    // Menilai foto kamera terhadap sidik wajah referensi karyawan terpilih (Face Recognition) dan hasil tantangan Liveness Detection, memakai aturan penerimaan yang sama seperti presensi sungguhan (VerifikasiPresensi), lalu menerbitkan tantangan baru untuk percobaan berikutnya.
    // Presensi diterima selama Face Recognition dan Liveness Detection dapat diverifikasi (Terverifikasi atau Tidak Terverifikasi, Lolos atau Tidak Lolos), dan ditolak bila salah satunya Tidak Dapat Diverifikasi.
    public function wajah(Request $request): JsonResponse
    {
        $this->pastikanAktif();

        $request->validate([
            'id_karyawan' => ['required', 'integer', 'exists:karyawan,id_karyawan'],
            'face_descriptor' => ['nullable', 'string', 'max:20000'],
            'liveness' => ['nullable', 'string', 'max:20000'],
        ]);

        $karyawan = Karyawan::findOrFail($request->id_karyawan);

        // Menilai wajah dan liveness memakai tantangan uji coba: tantangan presensi sungguhan di sesi disimpan sementara lalu dikembalikan agar presensi yang sedang dibuka di tab lain tidak terganggu.
        // Kunci sesi liveness_tantangan harus sama dengan KUNCI_SESI pada App\Support\Liveness.
        $tantanganAsli = session()->get('liveness_tantangan');
        session()->put('liveness_tantangan', session()->pull('uji_coba_liveness'));
        $penilaian = VerifikasiPresensi::periksa($karyawan->face_descriptor, $request->input('face_descriptor'), $request->input('liveness'), true, 'kamera');
        $tantanganAsli ? session()->put('liveness_tantangan', $tantanganAsli) : session()->forget('liveness_tantangan');

        [$statusWajah, $jarakWajah] = $penilaian['wajah'];
        [$statusLiveness, $jenisTantangan] = $penilaian['liveness'];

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
            'diterima' => $penilaian['diterima'],
            'wajib' => $penilaian['wajib'],
            'pesan' => $this->pesanPenolakan($penilaian),
            'tantangan_baru' => $this->terbitkanTantangan(),
        ]);
    }

    // Menilai foto galeri terhadap sidik wajah referensi karyawan terpilih (Face Recognition) dan menghitung dHash foto untuk mendeteksi foto lama, memakai aturan penerimaan yang sama seperti presensi sungguhan (VerifikasiPresensi); liveness tidak dipakai pada foto galeri.
    // Foto dibandingkan dengan dHash seluruh foto presensi masuk dan pulang karyawan tersebut serta foto yang sudah diuji pada sesi ini; jarak Hamming kurang dari atau sama dengan ImageHash::AMBANG_MIRIP dianggap foto lama dan presensi ditolak.
    public function galeri(Request $request): JsonResponse
    {
        $this->pastikanAktif();

        $request->validate([
            'id_karyawan' => ['required', 'integer', 'exists:karyawan,id_karyawan'],
            'face_descriptor' => ['nullable', 'string', 'max:20000'],
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $karyawan = Karyawan::findOrFail($request->id_karyawan);

        // Menghitung dHash foto dari berkas unggahan sebelum dibandingkan; bernilai null bila GD tidak aktif atau format tidak terbaca.
        $hash = ImageHash::hitung($request->file('foto')->getRealPath() ?: '');

        // Mencari foto pembanding terdekat dari riwayat presensi karyawan dan dari foto yang sudah diuji pada sesi ini.
        $pembanding = $this->kumpulkanHashPembanding($karyawan);
        $terdekat = null;
        foreach ($pembanding as $item) {
            $jarak = ImageHash::jarak($hash, $item['hash']);
            if ($jarak !== null && ($terdekat === null || $jarak < $terdekat['jarak'])) {
                $terdekat = ['jarak' => $jarak, 'sumber' => $item['sumber']];
            }
        }
        $fotoLama = $terdekat !== null && $terdekat['jarak'] <= ImageHash::AMBANG_MIRIP;

        // Menilai penerimaan presensi dengan foto galeri; izin galeri dianggap berlaku agar yang diuji adalah foto, sedangkan status izin sebenarnya dikirim sebagai informasi.
        $penilaian = VerifikasiPresensi::periksa($karyawan->face_descriptor, $request->input('face_descriptor'), null, true, 'galeri', false, true, $fotoLama);
        [$statusWajah, $jarakWajah] = $penilaian['wajah'];

        // Menyimpan dHash foto ini ke sesi agar foto yang sama bila diuji lagi terdeteksi sebagai foto lama; tidak menyimpan apa pun ke database.
        if ($hash !== null) {
            $tersimpan = session()->get(self::KUNCI_SESI_HASH . '.' . $karyawan->id_karyawan, []);
            $tersimpan[] = $hash;
            session()->put(self::KUNCI_SESI_HASH . '.' . $karyawan->id_karyawan, array_slice($tersimpan, -self::MAKS_HASH_SESI));
        }

        return response()->json([
            'wajah' => [
                'status' => $statusWajah,
                'label' => FaceRecognition::label($statusWajah),
                'jarak' => $jarakWajah,
                'ambang' => FaceRecognition::ambang(),
            ],
            'dhash' => [
                'tersedia' => $hash !== null,
                'hash_hex' => $hash === null ? null : $this->hashKeHex($hash),
                'ambang' => ImageHash::AMBANG_MIRIP,
                'jumlah_pembanding' => count($pembanding),
                'jarak_terdekat' => $terdekat['jarak'] ?? null,
                'sumber_terdekat' => $terdekat['sumber'] ?? null,
                'foto_lama' => $fotoLama,
            ],
            'diterima' => $penilaian['diterima'],
            'wajib' => $penilaian['wajib'],
            'pesan' => $this->pesanPenolakan($penilaian),
            'boleh_galeri' => $karyawan->bolehGaleri(),
        ]);
    }

    // Menghapus dHash foto galeri uji coba yang tersimpan di sesi (seluruh karyawan) agar deteksi foto lama dapat dicoba dari awal.
    public function galeriReset(): JsonResponse
    {
        $this->pastikanAktif();

        $jumlah = collect(session()->get(self::KUNCI_SESI_HASH, []))->flatten()->count();
        session()->forget(self::KUNCI_SESI_HASH);

        return response()->json(['dihapus' => $jumlah]);
    }

    // Mengumpulkan dHash pembanding untuk seorang karyawan, yaitu foto presensi masuk dan pulang pada database serta foto yang sudah diuji pada sesi ini, masing-masing beserta keterangan sumbernya.
    private function kumpulkanHashPembanding(Karyawan $karyawan): array
    {
        $hasil = [];

        // Mengambil dHash foto presensi masuk dan pulang karyawan sebagai pembanding, sama seperti pemeriksaan foto lama pada presensi sungguhan.
        $riwayat = Presensi::where('id_karyawan', $karyawan->id_karyawan)
            ->where(function ($query) {
                $query->whereNotNull('phash_foto_masuk')->orWhereNotNull('phash_foto_pulang');
            })
            ->get(['tanggal', 'phash_foto_masuk', 'phash_foto_pulang']);

        foreach ($riwayat as $presensi) {
            $tanggal = Carbon::parse($presensi->tanggal)->format('d/m/Y');
            if ($presensi->phash_foto_masuk) {
                $hasil[] = ['hash' => $presensi->phash_foto_masuk, 'sumber' => 'foto presensi masuk ' . $tanggal];
            }
            if ($presensi->phash_foto_pulang) {
                $hasil[] = ['hash' => $presensi->phash_foto_pulang, 'sumber' => 'foto presensi pulang ' . $tanggal];
            }
        }

        // Menambahkan dHash foto yang sudah diuji pada sesi ini agar pemakaian foto yang sama dapat dicoba tanpa presensi sungguhan.
        foreach (session()->get(self::KUNCI_SESI_HASH . '.' . $karyawan->id_karyawan, []) as $hash) {
            $hasil[] = ['hash' => $hash, 'sumber' => 'foto uji coba sebelumnya pada sesi ini'];
        }

        return $hasil;
    }

    // Mengubah dHash 64 karakter biner ('0' dan '1') menjadi 16 karakter heksadesimal agar ringkas ditampilkan.
    private function hashKeHex(string $biner): string
    {
        return implode('', array_map(fn (string $empat) => dechex(bindec($empat)), str_split($biner, 4)));
    }

    // Menyusun pesan penolakan presensi untuk ditampilkan pada hasil uji, sama seperti pesan yang diterima karyawan; bernilai kosong bila presensi diterima.
    // Bila VERIFIKASI_WAJIB dimatikan, presensi tidak diblokir sehingga pesan penolakan tidak dibuat oleh VerifikasiPresensi dan hasil uji hanya menandai "belum dapat diverifikasi".
    private function pesanPenolakan(array $penilaian): string
    {
        if ($penilaian['diterima']) {
            return '';
        }

        return $penilaian['pesan'] !== '' ? $penilaian['pesan'] : 'Hasil belum dapat diverifikasi; presensi tidak diblokir karena VERIFIKASI_WAJIB dimatikan.';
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