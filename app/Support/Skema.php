<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Throwable;

// Memeriksa apakah kolom tertentu sudah ada di database, dengan hasil di-cache selama proses berjalan. Dipakai agar fitur
// yang bergantung pada migrasi baru (Face Recognition, jejak audit) TIDAK membuat halaman error 500 bila "php artisan migrate"
// belum dijalankan - fitur terkait dilewati/ditolak dengan pesan jelas, bukan crash.
class Skema
{
    // Cache hasil pengecekan per "tabel.kolom".
    private static array $cache = [];

    // Mengembalikan true hanya bila SEMUA kolom yang diminta ada pada tabel.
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

    // Mengosongkan cache (dipakai pada pengujian yang mengubah skema).
    public static function lupakan(): void
    {
        self::$cache = [];
    }
}