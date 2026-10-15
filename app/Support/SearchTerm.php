<?php

namespace App\Support;

// Digunakan untuk menyiapkan kata kunci pencarian pengguna ("q") agar aman dipakai pada klausa SQL LIKE.
// Query builder Laravel sudah mencegah SQL injection melalui binding parameter, tetapi karakter wildcard LIKE ('%' dan '_') tetap perlu di-escape agar diperlakukan sebagai karakter biasa saat diketik pengguna (misalnya mencari "50%" atau "a_b"), bukan sebagai wildcard yang mencocokkan hampir semua baris.
class SearchTerm
{
    // Meng-escape karakter spesial LIKE (backslash, %, _) lalu membungkus hasilnya dengan wildcard '%...%', sehingga siap dipakai sebagai nilai parameter where(..., 'like', ...) maupun placeholder ? pada whereRaw(...LIKE ?...).
    public static function like(mixed $term): string
    {
        return '%' . self::escape($term) . '%';
    }

    // Meng-escape karakter spesial LIKE pada nilai mentah tanpa membungkusnya dengan wildcard.
    // Backslash di-escape lebih dulu karena merupakan karakter escape LIKE itu sendiri, baru kemudian '%' dan '_'; urutan ini penting agar backslash hasil escape tidak ikut di-escape ulang.
    public static function escape(mixed $term): string
    {
        // Menangani kondisi ketika parameter query berbentuk array (misalnya ?q[]=x): dianggap tidak valid sebagai kata kunci dan diperlakukan sebagai kosong, bukan menimbulkan error 500.
        $term = is_scalar($term) ? (string) $term : '';

        return str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $term
        );
    }
}