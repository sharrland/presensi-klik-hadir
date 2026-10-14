<?php

namespace App\Support;

/**
 * Membantu menyiapkan kata kunci pencarian pengguna ("q") agar aman dipakai di dalam
 * klausa SQL LIKE. Query builder Laravel sudah membuang risiko SQL injection lewat
 * binding parameter, tapi karakter wildcard bawaan LIKE ('%' dan '_') tetap perlu
 * di-escape secara manual agar diperlakukan sebagai karakter literal ketika pengguna
 * mengetiknya sebagai bagian dari kata kunci biasa (mis. mencari "50%" atau "a_b"),
 * bukan sebagai wildcard SQL yang mencocokkan hampir semua baris
 * (lihat Temuan #4 pada laporan pengujian).
 */
class SearchTerm
{
    // Meng-escape karakter spesial LIKE (backslash, %, _) lalu membungkus hasilnya dengan
    // wildcard '%...%', sehingga siap dipakai langsung sebagai nilai parameter klausa
    // `where(..., 'like', ...)` maupun placeholder `?` pada whereRaw(...LIKE ?...).
    public static function like(mixed $term): string
    {
        return '%' . self::escape($term) . '%';
    }

    // Meng-escape karakter spesial LIKE pada nilai mentah tanpa membungkusnya dengan wildcard.
    // Backslash di-escape lebih dulu (karena backslash adalah karakter escape LIKE itu sendiri),
    // baru kemudian '%' dan '_' — urutan ini penting agar backslash hasil escape '%'/'_' tidak ikut di-escape ulang.
    public static function escape(mixed $term): string
    {
        // Parameter query berbentuk array (mis. ?q[]=x) tidak valid sebagai kata kunci: diperlakukan sebagai kosong, bukan error 500.
        $term = is_scalar($term) ? (string) $term : '';

        return str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $term
        );
    }
}