<?php

namespace App\Support;

// Digunakan untuk menghitung "sidik jari visual" (perceptual hash gaya difference-hash atau dHash) dari sebuah gambar, untuk mendeteksi foto presensi yang mirip atau identik dengan foto sebelumnya milik karyawan yang sama (terutama pada opsi "Pilih dari Galeri").
// Hash hanya menangkap pola terang-gelap gambar secara kasar, sehingga dua foto yang kebetulan mirip komposisinya (misalnya selfie di tempat dan pose yang sama setiap hari) dapat dianggap mirip walau foto baru; hasil deteksi menandai foto agar ditinjau admin dan menolak presensi yang memakai foto galeri lama (lihat PresensiController::fotoGaleriPernahDipakai()), sedangkan foto kamera hanya ditandai.
// dHash tahan terhadap kompresi ulang atau resize ringan, tetapi dapat tertipu oleh perubahan gambar yang signifikan (crop drastis, filter warna kuat, watermark besar).
// Dihitung memakai PHP murni dengan ekstensi GD (bawaan PHP, tanpa composer require) karena lingkungan deployment (cPanel shared hosting) tidak selalu dapat menambah dependensi composer.
class ImageHash
{
    // Menentukan ukuran grid piksel untuk menghitung hash: 9x8 menghasilkan hash 64 bit (8x8 perbandingan horizontal), yaitu nilai standar algoritma dHash.
    private const LEBAR = 9;
    private const TINGGI = 8;

    // Menghitung dHash dari sebuah file gambar dan mengembalikannya sebagai string biner 64 karakter ('0' dan '1'), atau null apabila file tidak dapat dibaca sebagai gambar (misalnya format tidak didukung GD).
    // Pemanggil wajib menangani nilai null: cukup lewati pengecekan kemiripan untuk foto ini, jangan dianggap selalu mirip atau selalu tidak mirip.
    public static function hitung(string $pathAbsolut): ?string
    {
        if (! extension_loaded('gd') || ! is_readable($pathAbsolut)) {
            return null;
        }

        $info = @getimagesize($pathAbsolut);
        if ($info === false) {
            return null;
        }

        $gambar = match ($info['mime']) {
            'image/jpeg' => @imagecreatefromjpeg($pathAbsolut),
            'image/png' => @imagecreatefrompng($pathAbsolut),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($pathAbsolut) : false,
            default => false,
        };

        if ($gambar === false) {
            return null;
        }

        // Mengecilkan gambar ke grid kecil (9x8) sekaligus mengonversinya ke grayscale, agar detail warna dan resolusi tinggi yang membuat hash terlalu sensitif terhadap kompresi ulang diabaikan.
        $kecil = imagecreatetruecolor(self::LEBAR, self::TINGGI);
        imagecopyresampled($kecil, $gambar, 0, 0, 0, 0, self::LEBAR, self::TINGGI, imagesx($gambar), imagesy($gambar));
        imagefilter($kecil, IMG_FILTER_GRAYSCALE);

        $abuAbu = [];
        for ($y = 0; $y < self::TINGGI; $y++) {
            for ($x = 0; $x < self::LEBAR; $x++) {
                $rgb = imagecolorat($kecil, $x, $y);
                // Mengambil salah satu kanal saja karena gambar sudah grayscale (R=G=B).
                $abuAbu[$y][$x] = $rgb & 0xFF;
            }
        }

        imagedestroy($gambar);
        imagedestroy($kecil);

        // Membandingkan setiap piksel dengan piksel di sebelah kanannya: '1' apabila makin terang, '0' apabila makin gelap atau sama; inilah inti dari difference hash.
        $bit = '';
        for ($y = 0; $y < self::TINGGI; $y++) {
            for ($x = 0; $x < self::LEBAR - 1; $x++) {
                $bit .= $abuAbu[$y][$x] < $abuAbu[$y][$x + 1] ? '1' : '0';
            }
        }

        // Mengembalikan hash 64 karakter ('0' dan '1').
        return $bit; // 64 karakter ('0'/'1').
    }

    // Menghitung jarak Hamming antara dua hash (jumlah posisi bit yang berbeda); makin kecil angkanya makin mirip kedua gambar.
    // Mengembalikan null apabila salah satu hash null atau panjangnya tidak sama, agar tidak salah dianggap sangat mirip (0) padahal tidak dapat dibandingkan.
    public static function jarak(?string $hashA, ?string $hashB): ?int
    {
        if ($hashA === null || $hashB === null || strlen($hashA) !== strlen($hashB)) {
            return null;
        }

        $beda = 0;
        for ($i = 0, $panjang = strlen($hashA); $i < $panjang; $i++) {
            if ($hashA[$i] !== $hashB[$i]) {
                $beda++;
            }
        }

        return $beda;
    }

    // Menentukan ambang jarak Hamming untuk menandai dua foto sebagai "kemungkinan sama": dari 64 bit, jarak 6 atau kurang (sekitar 9%) dipakai sebagai titik awal yang cukup ketat untuk menghindari terlalu banyak alarm palsu.
    // Nilai ini sebaiknya disesuaikan berdasarkan pengamatan nyata setelah berjalan beberapa minggu, misalnya dinaikkan atau diturunkan apabila admin melaporkan terlalu banyak atau terlalu sedikit foto yang tertandai.
    public const AMBANG_MIRIP = 6;

    // Menentukan apakah dua hash dianggap "mirip" berdasarkan AMBANG_MIRIP.
    public static function mirip(?string $hashA, ?string $hashB): bool
    {
        $jarak = self::jarak($hashA, $hashB);

        return $jarak !== null && $jarak <= self::AMBANG_MIRIP;
    }
}