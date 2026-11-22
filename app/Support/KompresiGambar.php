<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Storage;
use Throwable;

// Digunakan untuk mengecilkan dan mengompres gambar yang tersimpan di storage (foto presensi dan bukti izin) memakai ekstensi GD bawaan PHP, tanpa pustaka tambahan sehingga cocok untuk hosting cPanel.
// Hasilnya selalu JPEG tanpa data EXIF; orientasi EXIF diterapkan lebih dahulu agar foto tidak berputar. Setiap kegagalan (GD tidak ada, format tidak didukung, memori kurang) dianggap tidak ada perubahan sehingga unggahan dan presensi tidak pernah gagal karena kompresi.
class KompresiGambar
{
    // Memproses satu berkas gambar pada disk: mengecilkan sisi terpanjang, mengompres ulang ke JPEG, dan menyimpan hasilnya hanya bila lebih kecil dari aslinya; berkas PNG/WebP diubah menjadi JPEG sehingga path-nya berganti menjadi .jpg.
    // Mode simulasi hanya menghitung ukuran hasil tanpa menulis apa pun. Mengembalikan ['path' => path akhir, 'berubah' => bool, 'lama' => byte, 'baru' => byte].
    public static function proses(string $disk, string $path, int $sisiMaks, int $mutu, int $targetByte = 0, bool $simulasi = false): array
    {
        $hasil = ['path' => $path, 'berubah' => false, 'lama' => 0, 'baru' => 0];

        try {
            // Memastikan ekstensi GD tersedia dan berkas ada pada disk.
            if (! extension_loaded('gd') || ! function_exists('imagejpeg')) {
                return $hasil;
            }
            // Menegaskan bahwa disk adalah penyimpanan berkas lokal (FilesystemAdapter) yang memiliki metode path(); anotasi ini juga menghilangkan peringatan "Undefined method 'path'" pada editor.
            /** @var \Illuminate\Filesystem\FilesystemAdapter $penyimpanan */
            $penyimpanan = Storage::disk($disk);
            if (! $penyimpanan->exists($path)) {
                return $hasil;
            }

            $absolut = $penyimpanan->path($path);
            // Mengosongkan cache status berkas PHP agar ukuran yang dibaca selalu ukuran terbaru, termasuk bila berkas yang sama diproses lagi dalam satu proses.
            clearstatcache(true, $absolut);
            $lama = (int) @filesize($absolut);
            $hasil['lama'] = $hasil['baru'] = $lama;

            // Memastikan berkas berupa gambar JPEG, PNG, atau WebP berdasarkan isinya, bukan ekstensinya.
            $info = @getimagesize($absolut);
            if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                return $hasil;
            }

            // Melewati JPEG yang sudah cukup kecil agar tidak terjadi penurunan kualitas berulang akibat kompresi ulang.
            $adalahJpeg = $info[2] === IMAGETYPE_JPEG;
            if ($adalahJpeg && max($info[0], $info[1]) <= $sisiMaks && ($targetByte <= 0 || $lama <= $targetByte)) {
                return $hasil;
            }

            // Memastikan memori PHP cukup untuk membuka gambar sebelum mencobanya; gambar terlalu besar dilewati.
            if (! self::cukupMemori($info[0], $info[1])) {
                return $hasil;
            }

            $gambar = self::muat($absolut, $info[2]);
            if (! $gambar) {
                return $hasil;
            }
            $gambar = self::terapkanOrientasi($gambar, $absolut, $info[2]);

            // Menggambar ulang pada kanvas putih dengan ukuran baru, sekaligus meratakan transparansi PNG.
            $lebar = imagesx($gambar);
            $tinggi = imagesy($gambar);
            $skala = min(1, $sisiMaks / max($lebar, $tinggi));
            $lebarBaru = max(1, (int) round($lebar * $skala));
            $tinggiBaru = max(1, (int) round($tinggi * $skala));
            $kanvas = imagecreatetruecolor($lebarBaru, $tinggiBaru);
            imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255));
            imagecopyresampled($kanvas, $gambar, 0, 0, 0, 0, $lebarBaru, $tinggiBaru, $lebar, $tinggi);
            imagedestroy($gambar);

            // Mengompres ke JPEG dan menurunkan kualitas bertahap sampai di bawah ukuran target (kualitas tidak diturunkan di bawah 45).
            $kualitas = max(45, min(95, $mutu));
            do {
                ob_start();
                imagejpeg($kanvas, null, $kualitas);
                $data = (string) ob_get_clean();
                $kualitas -= 8;
            } while ($targetByte > 0 && strlen($data) > $targetByte && $kualitas >= 45);
            imagedestroy($kanvas);

            $baru = strlen($data);
            // Menolak hasil yang tidak berhasil menghemat minimal 10% untuk JPEG, atau yang justru lebih besar untuk PNG/WebP.
            if ($baru === 0 || ($adalahJpeg ? $baru >= $lama * 0.9 : $baru >= $lama)) {
                return $hasil;
            }

            // Menentukan path hasil: JPEG ditimpa di tempat, sedangkan PNG/WebP disimpan sebagai berkas .jpg baru.
            $pathBaru = $adalahJpeg ? $path : preg_replace('/\.[^.\/]+$/', '', $path) . '.jpg';
            if (! $simulasi) {
                $penyimpanan->put($pathBaru, $data);
                if ($pathBaru !== $path) {
                    $penyimpanan->delete($path);
                }
            }

            return ['path' => $pathBaru, 'berubah' => true, 'lama' => $lama, 'baru' => $baru];
        } catch (Throwable $e) {
            return $hasil;
        }
    }

    // Mengompres berkas yang baru diunggah dan mengembalikan path akhirnya (bisa berganti menjadi .jpg); dipakai saat menyimpan foto presensi dan bukti izin.
    public static function kompresBerkasTersimpan(string $disk, string $path, int $sisiMaks, int $mutu, int $targetByte = 0): string
    {
        return self::proses($disk, $path, $sisiMaks, $mutu, $targetByte)['path'];
    }

    // Memperkirakan apakah memori PHP cukup untuk membuka gambar berukuran tertentu (sekitar 5 byte per piksel) dengan menyisakan ruang untuk proses lain.
    private static function cukupMemori(int $lebar, int $tinggi): bool
    {
        $batas = self::iniKeByte(ini_get('memory_limit'));
        if ($batas <= 0) {
            return true;
        }

        return ($lebar * $tinggi * 5 * 2) < ($batas - memory_get_usage(true));
    }

    // Mengubah nilai php.ini seperti "128M" atau "1G" menjadi jumlah byte; nilai kosong atau -1 dianggap tanpa batas dan menghasilkan 0.
    private static function iniKeByte(string|false $nilai): int
    {
        $nilai = trim((string) $nilai);
        if ($nilai === '' || $nilai === '-1') {
            return 0;
        }

        $angka = (int) $nilai;

        return match (strtolower(substr($nilai, -1))) {
            'g' => $angka * 1024 ** 3,
            'm' => $angka * 1024 ** 2,
            'k' => $angka * 1024,
            default => $angka,
        };
    }

    // Membuka berkas gambar menjadi resource GD sesuai tipenya; bernilai null bila gagal.
    private static function muat(string $absolut, int $tipe): ?GdImage
    {
        $gambar = match ($tipe) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absolut),
            IMAGETYPE_PNG => @imagecreatefrompng($absolut),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolut) : false,
            default => false,
        };

        return $gambar ?: null;
    }

    // Memutar gambar JPEG sesuai orientasi EXIF karena GD mengabaikannya dan data EXIF dibuang saat disimpan ulang.
    private static function terapkanOrientasi(GdImage $gambar, string $absolut, int $tipe): GdImage
    {
        if ($tipe !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $gambar;
        }

        $exif = @exif_read_data($absolut);
        $sudut = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($sudut === 0) {
            return $gambar;
        }

        $putar = imagerotate($gambar, $sudut, 0);

        return $putar ?: $gambar;
    }
}