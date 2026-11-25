<?php

namespace App\Support;

// Digunakan untuk menggabungkan hasil Face Recognition dan Liveness Detection menjadi satu keputusan: presensi dengan foto selfie diterima selama hasilnya dapat diverifikasi, dan ditolak bila hasilnya Tidak Dapat Diverifikasi.
// Status Terverifikasi atau Tidak Terverifikasi (Face Recognition) serta Lolos atau Tidak Lolos (Liveness Detection) tetap dapat melakukan presensi dan hanya dicatat untuk ditinjau admin; hasilnya tidak diberitahukan kepada karyawan saat presensi.
// Kelas ini dipakai oleh endpoint pemeriksaan awal (agar tombol presensi tetap nonaktif sebelum hasilnya dapat diverifikasi) dan oleh proses presensi masuk dan pulang (agar server menolak sendiri permintaan yang tidak dapat diverifikasi, walaupun browser dimanipulasi).
class VerifikasiPresensi
{
    // Memeriksa apakah syarat verifikasi diaktifkan pada config/liveness.php (VERIFIKASI_WAJIB).
    public static function wajib(): bool
    {
        return (bool) config('liveness.wajib', true);
    }

    // Menilai Face Recognition dan Liveness Detection sekaligus dan mengembalikan keputusannya.
    // Hasilnya berisi: wajah dan liveness ([status, nilai pendukung]), diterima (hasil dapat diverifikasi sehingga presensi boleh dilakukan), wajib (syarat berlaku untuk presensi ini), ditolak (wajib tetapi belum diterima), pesan untuk karyawan (kosong bila diterima), dan detail untuk tampilan.
    // Foto kamera diterima bila Face Recognition dapat diverifikasi (Terverifikasi atau Tidak Terverifikasi) dan Liveness Detection dapat diverifikasi (Lolos atau Tidak Lolos); salah satunya Tidak Dapat Diverifikasi ditolak.
    // Foto galeri hanya dapat dipakai karyawan yang izin galerinya masih berlaku (parameter bolehGaleri) dan diterima bila Face Recognition dapat diverifikasi serta foto belum pernah digunakan (parameter fotoLama bernilai false): liveness tidak dipakai sehingga tidak diberi status (null).
    // Parameter konsumsi bernilai false pada pemeriksaan awal sehingga tantangan liveness tetap berlaku untuk pengiriman presensi; liveness yang dimatikan (LIVENESS_AKTIF=false) tidak disyaratkan.
    public static function periksa(?string $referensi, mixed $descriptor, mixed $liveness, bool $adaFoto, ?string $sumber, bool $konsumsi = true, bool $bolehGaleri = false, bool $fotoLama = false): array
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

        // Menentukan apakah hasil dapat diverifikasi: wajah harus Terverifikasi atau Tidak Terverifikasi, dan liveness (foto kamera) harus Lolos atau Tidak Lolos.
        $wajahDapat = in_array($statusWajah, [FaceRecognition::TERVERIFIKASI, FaceRecognition::TIDAK_TERVERIFIKASI], true);
        $livenessDapat = $galeri || ! Liveness::aktif() || in_array($statusLiveness, [Liveness::LOLOS, Liveness::TIDAK_LOLOS], true);

        // Menolak foto galeri bila izin galeri tidak berlaku atau foto sudah pernah digunakan pada presensi sebelumnya.
        $galeriDitolak = $galeri && (! $bolehGaleri || $fotoLama);
        $diterima = $wajahDapat && $livenessDapat && ! $galeriDitolak;
        $wajib = $adaFoto && self::wajib();
        $ditolak = $wajib && ! $diterima;

        return [
            'wajah' => [$statusWajah, $jarak],
            'liveness' => [$statusLiveness, $tantangan],
            'diterima' => $diterima,
            'wajib' => $wajib,
            'ditolak' => $ditolak,
            'pesan' => $ditolak ? self::pesan($wajahDapat, $livenessDapat, $adaReferensi, $galeri, $bolehGaleri, $fotoLama) : '',
            'detail' => [
                'wajah' => ['status' => $statusWajah, 'label' => FaceRecognition::label($statusWajah), 'jarak' => $jarak],
                'liveness' => ['status' => $statusLiveness, 'label' => Liveness::label($statusLiveness), 'tantangan' => $tantangan, 'aktif' => ! $galeri && Liveness::aktif()],
            ],
        ];
    }

    // Menyusun pesan peringatan untuk karyawan sesuai penyebab presensi ditolak: izin galeri tidak berlaku, foto referensi belum ada, foto galeri sudah pernah digunakan, wajah tidak dapat diverifikasi, serta liveness tidak dapat diverifikasi pada foto kamera.
    // Setiap pesan meminta karyawan mengulang pengambilan foto, kecuali foto referensi belum ada atau izin galeri tidak berlaku karena mengulang foto tidak akan memperbaikinya.
    private static function pesan(bool $wajahDapat, bool $livenessDapat, bool $adaReferensi, bool $galeri, bool $bolehGaleri, bool $fotoLama): string
    {
        if ($galeri && ! $bolehGaleri) {
            return 'Foto dari galeri tidak diizinkan untuk akun Anda. Gunakan kamera untuk mengambil foto atau hubungi admin.';
        }

        if (! $adaReferensi) {
            return 'Foto referensi wajah Anda belum tersedia sehingga wajah tidak dapat diverifikasi. Hubungi admin untuk mengunggah foto referensi Anda.';
        }

        // Menyusun pesan foto galeri yang hanya menilai Face Recognition dan pemakaian ulang foto: wajah tidak dapat diverifikasi atau foto sudah pernah digunakan, keduanya meminta karyawan mengulang.
        if ($galeri) {
            $bagian = [];

            if (! $wajahDapat) {
                $bagian[] = 'Wajah tidak terdeteksi dengan jelas pada foto.';
            }

            if ($fotoLama) {
                $bagian[] = 'Foto ini sudah pernah digunakan untuk presensi sebelumnya.';
            }

            return implode(' ', $bagian) . ' Silakan ulangi dengan foto baru yang jelas dan menghadap depan.';
        }

        $bagian = [];

        if (! $wajahDapat) {
            $bagian[] = 'Wajah tidak terdeteksi dengan jelas pada foto.';
        }

        if (! $livenessDapat) {
            $bagian[] = 'Pemeriksaan wajah hidup tidak dapat diselesaikan; tunggu arahan muncul di layar lalu ikuti sebelum mengambil foto.';
        }

        return implode(' ', $bagian) . ' Silakan ambil foto ulang sampai ' . (Liveness::aktif() ? 'Face Recognition dan Liveness Detection dapat diverifikasi.' : 'Face Recognition dapat diverifikasi.');
    }
}