<?php

namespace App\Support;

// Menghitung "sidik jari visual" (perceptual hash, gaya difference-hash/dHash) dari sebuah gambar,
// dipakai untuk mendeteksi foto presensi yang mirip/identik dengan foto sebelumnya milik karyawan
// yang sama - lihat Temuan #8 (opsi "Pilih dari Galeri") pada laporan audit keamanan Klik Hadir.
//
// CATATAN PENTING soal keterbatasan (harus dipahami sebelum dipakai sebagai dasar keputusan):
// - Hash ini hanya menangkap pola terang-gelap gambar secara kasar, jadi dua foto yang KEBETULAN mirip 
//   komposisinya (mis. selfie di tempat & pose yang sama setiap hari) bisa saja dianggap "mirip" 
//   walau sebenarnya foto BARU - lihat catatan "false positive" pada laporan pengujian. Karena itu, 
//   Karena itu, hasil deteksi ini HANYA untuk menandai/flag agar ditinjau admin, BUKAN untuk 
//   otomatis menolak presensi.
// - dHash tahan terhadap kompresi ulang/resize ringan, tapi tetap bisa "tertipu" oleh perubahan gambar
//   yang signifikan (crop drastis, filter warna kuat, watermark besar, dsb dianggap gambar berbeda).
// - Dipakai murni PHP + ekstensi GD (bawaan PHP, tidak perlu composer require) karena lingkungan
//   deployment (cPanel shared hosting) tidak selalu bisa menambah dependensi composer dengan bebas.
class ImageHash
{
    // Ukuran grid piksel yang dipakai untuk menghitung hash - 9x8 menghasilkan hash 64-bit (8x8
    // perbandingan horizontal). Ukuran ini adalah nilai standar yang umum dipakai algoritma dHash.
    private const LEBAR = 9;
    private const TINGGI = 8;

    // Menghitung dHash dari sebuah file gambar, mengembalikan representasi hash sebagai string biner
    // 64 karakter ('0'/'1'), atau null jika file tidak bisa dibaca sebagai gambar (mis. GD tidak
    // mendukung format tsb) - pemanggil WAJIB menangani kondisi null ini (jangan dianggap "selalu mirip"
    // atau "selalu tidak mirip", cukup lewati pengecekan kemiripan untuk foto ini).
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

        // Mengecilkan gambar ke grid kecil (9x8) sekaligus dikonversi ke grayscale - mengabaikan detail
        // warna/resolusi tinggi yang justru membuat hash terlalu sensitif terhadap kompresi ulang.
        $kecil = imagecreatetruecolor(self::LEBAR, self::TINGGI);
        imagecopyresampled($kecil, $gambar, 0, 0, 0, 0, self::LEBAR, self::TINGGI, imagesx($gambar), imagesy($gambar));
        imagefilter($kecil, IMG_FILTER_GRAYSCALE);

        $abuAbu = [];
        for ($y = 0; $y < self::TINGGI; $y++) {
            for ($x = 0; $x < self::LEBAR; $x++) {
                $rgb = imagecolorat($kecil, $x, $y);
                $abuAbu[$y][$x] = $rgb & 0xFF; // Cukup ambil salah satu kanal karena sudah grayscale (R=G=B).
            }
        }

        imagedestroy($gambar);
        imagedestroy($kecil);

        // Membandingkan tiap piksel dengan piksel di sebelah kanannya secara horizontal: '1' jika makin
        // terang, '0' jika makin gelap/sama - inilah inti dari "difference hash".
        $bit = '';
        for ($y = 0; $y < self::TINGGI; $y++) {
            for ($x = 0; $x < self::LEBAR - 1; $x++) {
                $bit .= $abuAbu[$y][$x] < $abuAbu[$y][$x + 1] ? '1' : '0';
            }
        }

        return $bit; // 64 karakter ('0'/'1').
    }

    // Menghitung jarak Hamming antara dua hash (jumlah posisi bit yang berbeda) - makin kecil angkanya,
    // makin mirip kedua gambar. Mengembalikan null jika salah satu hash null/panjangnya tidak cocok
    // (mis. dihasilkan dari versi algoritma yang berbeda), supaya pemanggil tidak salah menganggap
    // "sangat mirip" (0) padahal sebenarnya tidak bisa dibandingkan sama sekali.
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

    // Ambang jarak Hamming yang dipakai untuk menandai dua foto sebagai "kemungkinan sama": dari 64 bit
    // total, jarak <= 6 (± 9%) dipakai sebagai titik awal yang cukup ketat untuk menghindari terlalu
    // banyak alarm palsu (lihat catatan "false positive" pada laporan pengujian) - SEBAIKNYA disesuaikan
    // berdasarkan pengamatan nyata setelah berjalan beberapa minggu (mis. jika admin melaporkan terlalu
    // banyak/sedikit foto yang tertandai, angka ini bisa dinaikkan/diturunkan).
    public const AMBANG_MIRIP = 6;

    // Menentukan apakah dua hash dianggap "mirip" berdasarkan AMBANG_MIRIP di atas.
    public static function mirip(?string $hashA, ?string $hashB): bool
    {
        $jarak = self::jarak($hashA, $hashB);

        return $jarak !== null && $jarak <= self::AMBANG_MIRIP;
    }
}