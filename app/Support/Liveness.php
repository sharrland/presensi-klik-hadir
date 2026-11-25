<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

// Digunakan untuk menentukan status Liveness Detection foto presensi, yaitu memastikan foto berasal dari wajah yang sedang berada di depan kamera dan bukan foto cetak atau gambar dari layar.
// Cara kerjanya: server menerbitkan satu tantangan acak sekali pakai (kedip 1 kali, kedip 2 kali, atau menoleh) saat halaman Presensi dibuka; browser (public/assets/js/liveness-verifier.js) mendeteksi gerakan itu pada video kamera memakai face-api yang sudah dipakai Face Recognition
// lalu mengirim angka hasil pengukuran, dan server menilai sendiri angka tersebut dengan ambang pada config/liveness.php serta mencocokkan wajah saat tantangan dengan wajah pada foto presensi.
// Hasilnya digabung dengan Face Recognition oleh VerifikasiPresensi: presensi dengan foto selfie diterima selama hasil keduanya dapat diverifikasi dan ditolak bila Tidak Dapat Diverifikasi (kecuali VERIFIKASI_WAJIB dimatikan); seluruh proses berjalan di PHP dan JavaScript biasa sehingga cocok untuk hosting cPanel.
class Liveness
{
    // Menentukan kode status liveness: lolos, tidak lolos, dan tidak dapat diverifikasi.
    public const LOLOS = 'lolos';
    public const TIDAK_LOLOS = 'tidak_lolos';
    public const TIDAK_DAPAT_DIVERIFIKASI = 'tidak_dapat_diverifikasi';

    // Menentukan kunci sesi tempat tantangan yang sedang berlaku disimpan.
    private const KUNCI_SESI = 'liveness_tantangan';

    // Menentukan daftar tantangan yang dapat diterbitkan beserta jumlah kedipan yang diminta (0 untuk tantangan menoleh).
    private const TANTANGAN = ['kedip1' => 1, 'kedip2' => 2, 'toleh' => 0];

    // Memeriksa apakah Liveness Detection diaktifkan pada config/liveness.php.
    public static function aktif(): bool
    {
        return (bool) config('liveness.aktif', true);
    }

    // Menerjemahkan kode status liveness menjadi label yang tampil di antarmuka; bernilai null apabila tidak ada status.
    public static function label(?string $status): ?string
    {
        return match ($status) {
            self::LOLOS => 'Liveness Lolos',
            self::TIDAK_LOLOS => 'Liveness Tidak Lolos',
            self::TIDAK_DAPAT_DIVERIFIKASI => 'Liveness Tidak Dapat Diverifikasi',
            default => null,
        };
    }

    // Menerjemahkan kode tantangan menjadi teks yang tampil di antarmuka; bernilai null apabila tantangan tidak diketahui.
    public static function labelTantangan(?string $kode): ?string
    {
        return match ($kode) {
            'kedip1' => 'Kedip 1 kali',
            'kedip2' => 'Kedip 2 kali',
            'toleh' => 'Menoleh',
            default => null,
        };
    }

    // Menyediakan warna latar dan teks (hex) berdasarkan status untuk tampilan cetak atau PDF yang memakai gaya inline.
    public static function warnaCetak(?string $status): array
    {
        return match ($status) {
            self::LOLOS => ['bg' => '#e8f5e9', 'text' => '#2e7d32'],
            self::TIDAK_LOLOS => ['bg' => '#ffebee', 'text' => '#c62828'],
            default => ['bg' => '#eceff1', 'text' => '#546e7a'],
        };
    }

    // Menerbitkan tantangan acak sekali pakai untuk halaman Presensi yang sedang dibuka dan menyimpannya di sesi; mengembalikan data yang dikirim ke browser, atau null bila fitur dimatikan.
    // Setiap halaman Presensi dibuka, tantangan lama diganti sehingga hasil tantangan dari halaman lain atau rekaman lama tidak dapat dipakai ulang.
    public static function terbitkan(): ?array
    {
        if (! self::aktif()) {
            return null;
        }

        $kode = array_keys(self::TANTANGAN)[random_int(0, count(self::TANTANGAN) - 1)];
        $token = bin2hex(random_bytes(16));

        session()->put(self::KUNCI_SESI, ['token' => $token, 'tantangan' => $kode, 'terbit' => time()]);

        return [
            'token' => $token,
            'tantangan' => $kode,
            'jumlah_kedip' => self::TANTANGAN[$kode],
            'rasio_kedip' => (float) config('liveness.rasio_kedip', 0.72),
            'rasio_buka' => (float) config('liveness.rasio_buka', 0.88),
            'ambang_toleh' => (float) config('liveness.ambang_toleh', 0.15),
        ];
    }

    // Mengambil satu angka dari data kiriman browser; bernilai null apabila tidak ada atau bukan angka berhingga.
    private static function angka(array $data, string $kunci): ?float
    {
        $nilai = $data[$kunci] ?? null;

        return (is_int($nilai) || is_float($nilai)) && is_finite((float) $nilai) ? (float) $nilai : null;
    }

    // Menentukan status liveness suatu presensi dan mengembalikan [status, tantangan] dengan ketentuan berikut:
    // - tanpa foto presensi atau fitur dimatikan: [null, null].
    // - foto dari galeri, browser tidak dapat menjalankan pemeriksaan, data tidak lengkap, atau tantangan tidak berlaku (halaman kedaluwarsa/dibuka di tab lain): [Tidak Dapat Diverifikasi, ...].
    // - gerakan tidak memenuhi ambang, durasi atau jumlah frame tidak wajar, atau wajah saat tantangan berbeda dengan wajah pada foto: [Tidak Lolos, tantangan].
    // - gerakan sesuai tantangan dan wajah cocok dengan foto: [Lolos, tantangan].
    // Tantangan di sesi dihapus saat diperiksa sehingga hasil yang sama tidak dapat dipakai pada presensi lain; pemeriksaan awal sebelum foto dikirim (parameter konsumsi bernilai false) membiarkan tantangan tetap ada agar pengiriman presensi dapat diperiksa ulang oleh server.
    public static function tentukan(mixed $payload, mixed $descriptorFoto, bool $adaFoto, ?string $sumberFoto, bool $konsumsi = true): array
    {
        if (! self::aktif() || ! $adaFoto) {
            return [null, null];
        }

        // Mengambil tantangan yang berlaku dari sesi dan menghapusnya, kecuali pada pemeriksaan awal yang tidak mengonsumsi tantangan.
        $sesi = $konsumsi ? session()->pull(self::KUNCI_SESI) : session()->get(self::KUNCI_SESI);

        // Foto dari galeri tidak mungkin diperiksa karena tidak berasal dari video kamera langsung; asal foto sudah tercatat tersendiri untuk ditinjau admin.
        if ($sumberFoto === 'galeri') {
            return [self::TIDAK_DAPAT_DIVERIFIKASI, null];
        }

        // Mengurai data kiriman browser (JSON) dengan batas ukuran agar tidak membebani server.
        $data = is_array($payload)
            ? $payload
            : (is_string($payload) && $payload !== '' && strlen($payload) <= 12000 ? json_decode($payload, true) : null);

        if (! is_array($data) || ($data['status'] ?? null) !== 'ok') {
            return [self::TIDAK_DAPAT_DIVERIFIKASI, is_array($sesi) ? ($sesi['tantangan'] ?? null) : null];
        }

        // Memastikan tantangan masih berlaku: ada di sesi, tokennya sama, dan belum melewati masa berlaku.
        $umur = max(1, (int) config('liveness.umur_tantangan_menit', 30)) * 60;
        if (! is_array($sesi)
            || ! hash_equals((string) ($sesi['token'] ?? ''), (string) ($data['token'] ?? ''))
            || (time() - (int) ($sesi['terbit'] ?? 0)) > $umur
        ) {
            Log::info('Liveness: tantangan tidak berlaku atau token tidak cocok.', ['id_user' => session('auth_user.id_user')]);

            return [self::TIDAK_DAPAT_DIVERIFIKASI, null];
        }

        $tantangan = (string) $sesi['tantangan'];

        // Menolak hasil yang melaporkan tantangan berbeda dari yang diterbitkan server.
        if (($data['tantangan'] ?? null) !== $tantangan || ! array_key_exists($tantangan, self::TANTANGAN)) {
            return [self::TIDAK_LOLOS, $tantangan];
        }

        $durasi = self::angka($data, 'durasi_ms');
        $frame = self::angka($data, 'frame');
        if ($durasi === null || $frame === null) {
            return [self::TIDAK_DAPAT_DIVERIFIKASI, $tantangan];
        }

        // Memeriksa kewajaran durasi dan jumlah frame berisi wajah selama tantangan.
        if ($durasi < (int) config('liveness.durasi_min_ms', 1000)
            || $durasi > (int) config('liveness.durasi_maks_ms', 300000)
            || $frame < (int) config('liveness.min_frame', 8)
        ) {
            return [self::TIDAK_LOLOS, $tantangan];
        }

        // Menilai gerakan memakai ambang milik server (bukan keputusan "lolos" dari browser).
        if (self::TANTANGAN[$tantangan] > 0) {
            $kedip = self::angka($data, 'kedip');
            $rasioMin = self::angka($data, 'rasio_min');
            $gerakanSesuai = $kedip !== null
                && $rasioMin !== null
                && $kedip >= self::TANTANGAN[$tantangan]
                && $kedip <= 8
                && $rasioMin >= 0
                && $rasioMin <= (float) config('liveness.rasio_kedip', 0.72);
        } else {
            $deviasi = self::angka($data, 'deviasi_maks');
            $gerakanSesuai = $deviasi !== null
                && $deviasi >= (float) config('liveness.ambang_toleh', 0.15)
                && $deviasi <= 1.0
                && ($data['kembali_depan'] ?? false) === true;
        }

        if (! $gerakanSesuai) {
            return [self::TIDAK_LOLOS, $tantangan];
        }

        // Mencocokkan wajah saat tantangan dengan wajah pada foto presensi; tanpa sidik wajah salah satunya, keduanya tidak dapat dibandingkan.
        $wajahTantangan = FaceRecognition::uraiDescriptor($data['descriptor_awal'] ?? null);
        $wajahFoto = FaceRecognition::uraiDescriptor($descriptorFoto);
        if ($wajahTantangan === null || $wajahFoto === null) {
            return [self::TIDAK_DAPAT_DIVERIFIKASI, $tantangan];
        }

        $cocok = FaceRecognition::jarak($wajahTantangan, $wajahFoto) <= (float) config('liveness.ambang_cocok', 0.60);

        return [$cocok ? self::LOLOS : self::TIDAK_LOLOS, $tantangan];
    }
}