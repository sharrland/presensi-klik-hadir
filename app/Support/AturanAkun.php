<?php

namespace App\Support;

use Illuminate\Validation\Rule;

// Aturan validasi akun yang dipakai bersama oleh Tambah/Edit Karyawan dan Profil, agar tidak berbeda-beda antar form.
class AturanAkun
{
    // Username hanya huruf, angka, titik, garis bawah, dan tanda hubung. Tanda "@" sengaja dilarang agar username TIDAK
    // PERNAH bisa sama dengan email akun lain (login menerima username ATAU email, sehingga nilai yang sama pada dua kolom
    // berbeda membuat akun saling menimpa/terkunci).
    public const POLA_USERNAME = '/^[A-Za-z0-9._-]+$/';

    // Aturan username: wajib, maksimal 50 karakter, sesuai pola, dan unik (mengecualikan akun $idUser saat edit).
    // $terapkanPola = false dipakai saat edit bila username TIDAK diubah, supaya akun lama yang username-nya tidak sesuai
    // pola (mis. mengandung spasi) tetap bisa menyimpan perubahan data lain.
    public static function username(?int $idUser = null, bool $terapkanPola = true): array
    {
        $aturan = ['required', 'string', 'max:50'];

        if ($terapkanPola) {
            $aturan[] = 'regex:' . self::POLA_USERNAME;
        }

        $aturan[] = Rule::unique('user', 'username')->ignore($idUser, 'id_user');

        return $aturan;
    }

    // Menyeragamkan penulisan nomor HP: membuang spasi, tanda hubung, titik, dan kurung (mis. "0812-3456 789" menjadi "08123456789",
    // "+62 812 3456 789" menjadi "+628123456789"). Nilai kosong dikembalikan sebagai null.
    public static function normalisasiNoHp(mixed $nilai): ?string
    {
        if (! is_string($nilai)) {
            return null;
        }

        $bersih = preg_replace('/[\s\-().]/', '', $nilai);

        return $bersih === '' ? null : $bersih;
    }

    // Pola nomor HP setelah dinormalisasi: angka 9-15 digit, boleh diawali "+".
    public const POLA_NO_HP = '/^\+?[0-9]{9,15}$/';

    // Aturan email: wajib, format email, maksimal 100 karakter, dan unik (mengecualikan akun $idUser saat edit).
    public static function email(?int $idUser = null): array
    {
        return [
            'required',
            'email',
            'max:100',
            Rule::unique('user', 'email')->ignore($idUser, 'id_user'),
        ];
    }

    // Pesan kesalahan berbahasa Indonesia untuk aturan di atas.
    public static function pesan(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung (tanpa spasi atau tanda @).',
            'no_hp.regex' => 'No. HP harus berupa angka 9-15 digit (boleh diawali +, spasi dan tanda hubung diabaikan).',
        ];
    }
}