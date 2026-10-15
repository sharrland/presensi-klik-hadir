<?php

namespace App\Support;

// Digunakan untuk menentukan status verifikasi wajah foto presensi dengan membandingkan sidik wajah (vektor 128 angka) foto presensi terhadap sidik wajah foto referensi karyawan.
// Ekstraksi sidik wajah dilakukan di browser (public/assets/js/face-verifier.js); server hanya memvalidasi bentuk data, menghitung jarak, dan menentukan status.
// Hasilnya bersifat informasi untuk ditinjau admin dan tidak memblokir presensi.
class FaceRecognition
{
    // Menentukan kode status verifikasi wajah: terverifikasi, tidak terverifikasi, dan tidak dapat diverifikasi.
    public const TERVERIFIKASI = 'terverifikasi';
    public const TIDAK_TERVERIFIKASI = 'tidak_terverifikasi';
    public const TIDAK_DAPAT_DIVERIFIKASI = 'tidak_dapat_diverifikasi';

    // Menentukan banyaknya angka pada satu sidik wajah (keluaran model pengenalan wajah yang dipakai).
    public const PANJANG_DESCRIPTOR = 128;

    // Mengambil ambang jarak verifikasi wajah dari config/face.php (nilai bawaan 0,60).
    public static function ambang(): float
    {
        return (float) config('face.ambang', 0.60);
    }

    // Menerjemahkan kode status verifikasi menjadi label yang tampil di antarmuka; bernilai null apabila tidak ada status.
    public static function label(?string $status): ?string
    {
        return match ($status) {
            self::TERVERIFIKASI => 'Terverifikasi',
            self::TIDAK_TERVERIFIKASI => 'Tidak Terverifikasi',
            self::TIDAK_DAPAT_DIVERIFIKASI => 'Tidak Dapat Diverifikasi',
            default => null,
        };
    }

    // Menyediakan warna latar dan teks (hex) berdasarkan status untuk tampilan cetak atau PDF yang memakai gaya inline.
    public static function warnaCetak(?string $status): array
    {
        return match ($status) {
            self::TERVERIFIKASI => ['bg' => '#e8f5e9', 'text' => '#2e7d32'],
            self::TIDAK_TERVERIFIKASI => ['bg' => '#ffebee', 'text' => '#c62828'],
            default => ['bg' => '#eceff1', 'text' => '#546e7a'],
        };
    }

    // Memvalidasi dan mengurai sidik wajah (JSON array berisi 128 angka berhingga) menjadi array float; bernilai null apabila tidak valid.
    public static function uraiDescriptor(mixed $nilai): ?array
    {
        if (is_array($nilai)) {
            $data = $nilai;
        } elseif (is_string($nilai) && $nilai !== '' && strlen($nilai) <= 8000) {
            $data = json_decode($nilai, true);
        } else {
            return null;
        }

        if (! is_array($data) || count($data) !== self::PANJANG_DESCRIPTOR) {
            return null;
        }

        $hasil = [];
        foreach (array_values($data) as $angka) {
            if (! is_int($angka) && ! is_float($angka)) {
                return null;
            }
            $angka = (float) $angka;
            if (! is_finite($angka) || abs($angka) > 10) {
                return null;
            }
            $hasil[] = $angka;
        }

        // Menolak vektor yang tidak bermakna (semua nilai sama, misalnya nol semua) karena bukan hasil ekstraksi wajah sungguhan.
        if (max($hasil) - min($hasil) < 1e-6) {
            return null;
        }

        return $hasil;
    }

    // Menyusun sidik wajah yang valid menjadi teks JSON siap simpan (dibulatkan 6 desimal); bernilai null apabila tidak valid.
    public static function susunDescriptor(mixed $nilai): ?string
    {
        $data = self::uraiDescriptor($nilai);

        return $data === null ? null : json_encode(array_map(fn (float $x) => round($x, 6), $data));
    }

    // Menghitung jarak Euclidean antara dua sidik wajah.
    public static function jarak(array $a, array $b): float
    {
        $jumlah = 0.0;
        foreach ($a as $i => $nilai) {
            $jumlah += ($nilai - $b[$i]) ** 2;
        }

        return sqrt($jumlah);
    }

    // Mengambil ambang jarak di bawah mana sidik wajah dianggap identik atau hasil salinan, dari config/face.php (nilai bawaan 0,02; nilai 0 berarti pemeriksaan dimatikan).
    public static function ambangIdentik(): float
    {
        return (float) config('face.ambang_identik', 0.02);
    }

    // Menentukan status verifikasi wajah suatu foto presensi dan mengembalikan [status, jarak] dengan ketentuan berikut:
    // - tanpa foto presensi: [null, null] (tidak ada yang diverifikasi).
    // - karyawan belum punya foto referensi yang terbaca: [Tidak Dapat Diverifikasi, null].
    // - wajah tidak terdeteksi, data wajah tidak valid, atau gagal diproses: [Tidak Dapat Diverifikasi, null].
    // - jarak mendekati 0 (di bawah ambangIdentik()): [Tidak Terverifikasi, jarak].
    // - jarak kurang dari atau sama dengan ambang: [Terverifikasi, jarak].
    // - jarak lebih dari ambang: [Tidak Terverifikasi, jarak].
    public static function tentukan(?string $referensi, mixed $probe, bool $adaFoto): array
    {
        if (! $adaFoto) {
            return [null, null];
        }

        $ref = self::uraiDescriptor($referensi);
        $prb = self::uraiDescriptor($probe);

        if ($ref === null || $prb === null) {
            return [self::TIDAK_DAPAT_DIVERIFIKASI, null];
        }

        $jarak = round(self::jarak($ref, $prb), 4);

        // Menandai sidik wajah yang praktis identik dengan referensi sebagai Tidak Terverifikasi agar ditinjau admin.
        // Dua foto berbeda dari orang yang sama selalu menghasilkan jarak yang berbeda tipis (umumnya lebih dari 0,1), sedangkan jarak mendekati 0 menandakan sidik wajah referensi disalin lalu dikirim ulang, bukan hasil ekstraksi foto presensi. Ambang diatur di config/face.php.
        if ($jarak < self::ambangIdentik()) {
            return [self::TIDAK_TERVERIFIKASI, $jarak];
        }

        return [$jarak <= self::ambang() ? self::TERVERIFIKASI : self::TIDAK_TERVERIFIKASI, $jarak];
    }
}