<?php

namespace App\Support;

use App\Models\Karyawan;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

// Menyediakan alamat foto karyawan (foto referensi Face Recognition yang diunggah admin) untuk ditampilkan sebagai ikon profil.
class FotoProfil
{
    // Mengambil alamat foto untuk satu karyawan; null bila belum ada foto. Parameter ?v= berubah saat foto diganti sehingga cache browser tidak menampilkan foto lama.
    public static function untuk(?Karyawan $karyawan): ?string
    {
        if (! $karyawan || ! $karyawan->foto_wajah) {
            return null;
        }

        return route('karyawan.foto', $karyawan->id_karyawan) . '?v=' . substr(md5($karyawan->foto_wajah), 0, 8);
    }

    // Mengambil alamat foto untuk pengguna yang sedang login bila perannya karyawan dan sudah memiliki foto; selain itu null.
    public static function url(): ?string
    {
        $user = session('auth_user');
        if (($user['role'] ?? null) !== 'karyawan') {
            return null;
        }

        static $cache = [];
        $id = $user['id_user'];
        if (! array_key_exists($id, $cache)) {
            // Ikon profil hanyalah hiasan di header: bila foto gagal dibaca (mis. kolom foto_wajah belum ada karena
            // migrasi database belum dijalankan), halaman TIDAK boleh ikut error 500 - cukup tampil tanpa foto.
            try {
                $cache[$id] = self::untuk(Karyawan::where('id_user', $id)->first(['id_karyawan', 'foto_wajah']));
            } catch (QueryException $e) {
                Log::warning('Foto profil karyawan tidak dapat dimuat; jalankan "php artisan migrate" bila kolom foto_wajah belum ada. ' . $e->getMessage());
                $cache[$id] = null;
            }
        }

        return $cache[$id];
    }
}