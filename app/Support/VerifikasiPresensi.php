<?php

namespace App\Support;

// Digunakan untuk menggabungkan hasil Face Recognition dan Liveness Detection menjadi satu keputusan: presensi dengan foto selfie hanya boleh dilakukan bila keduanya berstatus Terverifikasi (wajah cocok dengan foto referensi dan Liveness Lolos).
// Kelas ini dipakai oleh endpoint pemeriksaan awal (agar tombol presensi tetap nonaktif sebelum terverifikasi) dan oleh proses presensi masuk dan pulang (agar server menolak sendiri permintaan yang tidak terverifikasi, walaupun browser dimanipulasi).
class VerifikasiPresensi
{
    // Memeriksa apakah syarat verifikasi wajib diaktifkan pada config/liveness.php (VERIFIKASI_WAJIB).
    public static function wajib(): bool
    {
        return (bool) config('liveness.wajib', true);
    }

    // Menilai Face Recognition dan Liveness Detection sekaligus dan mengembalikan keputusannya.
    // Hasilnya berisi: wajah dan liveness ([status, nilai pendukung]), lolos (syarat verifikasi terpenuhi), wajib (syarat berlaku untuk presensi ini), ditolak (wajib tetapi belum lolos), pesan untuk karyawan, dan detail untuk tampilan.
    // Foto kamera harus lolos Face Recognition dan Liveness Detection. Foto galeri hanya dapat dipakai karyawan yang izin galerinya masih berlaku (parameter bolehGaleri) dan cukup lolos Face Recognition: liveness tidak dipakai sehingga tidak diberi status (null).
    // Parameter konsumsi bernilai false pada pemeriksaan awal sehingga tantangan liveness tetap berlaku untuk pengiriman presensi; liveness yang dimatikan (LIVENESS_AKTIF=false) tidak disyaratkan.
    public static function periksa(?string $referensi, mixed $descriptor, mixed $liveness, bool $adaFoto, ?string $sumber, bool $konsumsi = true, bool $bolehGaleri = false): array
    {
        [$statusWajah, $jarak] = FaceRecognition::tentukan($referensi, $descriptor, $adaFoto);

        // Menentukan jalur foto galeri: liveness tidak dipakai sehingga tidak dinilai dan tidak diberi status, sedangkan foto kamera tetap dinilai liveness-nya.
        $galeri = $adaFoto && $sumber === 'galeri';
        if ($galeri) {
            $statusLiveness = null;
            $tantangan = null;
        } else {
            [$statusLiveness, $tantangan] = Liveness::tentukan($liveness, $descriptor, $adaFoto, $sumber, $konsumsi);
        }

        $adaReferensi = FaceRecognition::uraiDescriptor($referensi) !== null;
        $wajahOk = $statusWajah === FaceRecognition::TERVERIFIKASI;
        $livenessOk = $galeri || ! Liveness::aktif() || $statusLiveness === Liveness::LOLOS;
        $galeriDitolak = $galeri && ! $bolehGaleri;
        $lolos = $wajahOk && $livenessOk && ! $galeriDitolak;
        $wajib = $adaFoto && self::wajib();

        return [
            'wajah' => [$statusWajah, $jarak],
            'liveness' => [$statusLiveness, $tantangan],
            'lolos' => $lolos,
            'wajib' => $wajib,
            'ditolak' => $wajib && ! $lolos,
            'pesan' => $lolos
                ? ($galeri ? 'Terverifikasi: wajah pada foto cocok dengan foto referensi Anda.' : 'Wajah terverifikasi dan terdeteksi hidup.')
                : self::pesan($statusWajah, $statusLiveness, $adaReferensi, $galeri, $bolehGaleri),
            'detail' => [
                'wajah' => ['status' => $statusWajah, 'label' => FaceRecognition::label($statusWajah), 'jarak' => $jarak],
                'liveness' => ['status' => $statusLiveness, 'label' => Liveness::label($statusLiveness), 'tantangan' => $tantangan, 'aktif' => ! $galeri && Liveness::aktif()],
            ],
        ];
    }

    // Menyusun pesan untuk karyawan sesuai hasil pemeriksaan yang belum Terverifikasi: izin galeri tidak berlaku, foto referensi belum ada, wajah tidak cocok atau tidak terdeteksi (foto galeri), serta wajah dan liveness pada foto kamera.
    // Setiap pesan meminta karyawan mencoba ulang sampai Terverifikasi, kecuali foto referensi belum ada atau izin galeri tidak berlaku karena mengulang foto tidak akan memperbaikinya.
    private static function pesan(?string $statusWajah, ?string $statusLiveness, bool $adaReferensi, bool $galeri, bool $bolehGaleri): string
    {
        if ($galeri && ! $bolehGaleri) {
            return 'Foto dari galeri tidak diizinkan untuk akun Anda. Gunakan kamera untuk mengambil foto atau hubungi admin.';
        }

        if (! $adaReferensi) {
            return 'Foto referensi wajah Anda belum tersedia sehingga wajah tidak dapat diverifikasi. Hubungi admin untuk mengunggah foto referensi Anda.';
        }

        // Menyusun pesan foto galeri yang hanya menilai Face Recognition: Tidak Terverifikasi (wajah tidak cocok) atau wajah tidak terdeteksi, keduanya meminta karyawan mencoba ulang.
        if ($galeri) {
            return $statusWajah === FaceRecognition::TIDAK_TERVERIFIKASI
                ? 'Tidak Terverifikasi: wajah pada foto tidak cocok dengan foto referensi Anda. Coba ulang dengan foto wajah yang jelas dan menghadap depan.'
                : 'Tidak Terverifikasi: wajah tidak terdeteksi dengan jelas pada foto. Coba ulang dengan foto wajah yang jelas dan menghadap depan.';
        }

        $bagian = [];

        if ($statusWajah === FaceRecognition::TIDAK_TERVERIFIKASI) {
            $bagian[] = 'Wajah pada foto tidak cocok dengan foto referensi Anda.';
        } elseif ($statusWajah !== FaceRecognition::TERVERIFIKASI) {
            $bagian[] = 'Wajah tidak terdeteksi dengan jelas pada foto.';
        }

        if (Liveness::aktif() && $statusLiveness === Liveness::TIDAK_LOLOS) {
            $bagian[] = 'Pemeriksaan wajah hidup belum berhasil; ikuti arahan di layar (kedip atau menoleh) sebelum mengambil foto.';
        } elseif (Liveness::aktif() && $statusLiveness !== Liveness::LOLOS) {
            $bagian[] = 'Pemeriksaan wajah hidup tidak dapat diselesaikan; tunggu arahan muncul di layar lalu ikuti sebelum mengambil foto.';
        }

        return implode(' ', $bagian) . ' Silakan ambil foto ulang sampai Face Recognition dan Liveness Detection sama-sama Terverifikasi.';
    }
}