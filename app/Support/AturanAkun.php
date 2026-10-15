<?php

namespace App\Support;

use Illuminate\Validation\Rule;

// Digunakan untuk menyediakan aturan validasi akun yang dipakai bersama oleh form Tambah/Edit Karyawan dan Profil, agar aturannya tidak berbeda antar form.
class AturanAkun
{
    // Menentukan pola username yang hanya membolehkan huruf, angka, titik, garis bawah, dan tanda hubung.
    // Tanda "@" sengaja dilarang agar username tidak pernah sama dengan email akun lain, karena login menerima username atau email sehingga nilai yang sama pada dua kolom berbeda dapat membuat akun saling menimpa atau terkunci.
    public const POLA_USERNAME = '/^[A-Za-z0-9._-]+$/';

    // Menyusun aturan validasi username: wajib, maksimal 50 karakter, sesuai pola, dan unik (mengecualikan akun $idUser saat edit).
    // $terapkanPola = false dipakai saat edit apabila username tidak diubah, supaya akun lama yang username-nya tidak sesuai pola (misalnya mengandung spasi) tetap dapat menyimpan perubahan data lain.
    public static function username(?int $idUser = null, bool $terapkanPola = true): array
    {
        $aturan = ['required', 'string', 'max:50'];

        if ($terapkanPola) {
            $aturan[] = 'regex:' . self::POLA_USERNAME;
        }

        $aturan[] = Rule::unique('user', 'username')->ignore($idUser, 'id_user');

        return $aturan;
    }

    // Menyeragamkan penulisan nomor HP dengan membuang spasi, tanda hubung, titik, dan kurung (misalnya "0812-3456 789" menjadi "08123456789" dan "+62 812 3456 789" menjadi "+628123456789"); nilai kosong atau bukan string dikembalikan sebagai null.
    public static function normalisasiNoHp(mixed $nilai): ?string
    {
        if (! is_string($nilai)) {
            return null;
        }

        $bersih = preg_replace('/[\s\-().]/', '', $nilai);

        return $bersih === '' ? null : $bersih;
    }

    // Menentukan pola nomor HP setelah dinormalisasi, yaitu angka 9 sampai 15 digit dan boleh diawali tanda "+".
    public const POLA_NO_HP = '/^\+?[0-9]{9,15}$/';

    // Menyusun aturan validasi email: wajib, berformat email, maksimal 100 karakter, dan unik (mengecualikan akun $idUser saat edit).
    public static function email(?int $idUser = null): array
    {
        return [
            'required',
            'email',
            'max:100',
            Rule::unique('user', 'email')->ignore($idUser, 'id_user'),
        ];
    }

    // Menyediakan pesan kesalahan berbahasa Indonesia untuk aturan username dan nomor HP di atas.
    public static function pesan(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung (tanpa spasi atau tanda @).',
            'no_hp.regex' => 'No. HP harus berupa angka 9-15 digit (boleh diawali +, spasi dan tanda hubung diabaikan).',
        ];
    }
}