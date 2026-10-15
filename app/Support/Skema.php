<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Throwable;

// Digunakan untuk memeriksa apakah kolom tertentu sudah ada di database, dengan hasil di-cache selama proses berjalan.
// Dipakai agar fitur yang bergantung pada migrasi baru (Face Recognition, jejak audit) tidak menyebabkan halaman error 500 apabila "php artisan migrate" belum dijalankan; fitur terkait dilewati atau ditolak dengan pesan yang jelas, bukan crash.
class Skema
{
    // Menyimpan cache hasil pengecekan per "tabel.kolom".
    private static array $cache = [];

    // Memeriksa keberadaan kolom pada tabel; mengembalikan true hanya apabila semua kolom yang diminta ada. Kegagalan saat pengecekan dianggap sebagai kolom tidak ada.
    public static function punya(string $tabel, string|array $kolom): bool
    {
        foreach ((array) $kolom as $nama) {
            $kunci = $tabel . '.' . $nama;

            if (! array_key_exists($kunci, self::$cache)) {
                try {
                    self::$cache[$kunci] = Schema::hasColumn($tabel, $nama);
                } catch (Throwable) {
                    self::$cache[$kunci] = false;
                }
            }

            if (! self::$cache[$kunci]) {
                return false;
            }
        }

        return true;
    }

    // Mengosongkan cache hasil pengecekan, dipakai pada pengujian yang mengubah skema.
    public static function lupakan(): void
    {
        self::$cache = [];
    }
}