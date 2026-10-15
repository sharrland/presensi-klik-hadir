<?php

namespace App\Support;

use App\Models\Karyawan;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

// Digunakan untuk menyediakan alamat foto karyawan (foto referensi Face Recognition yang diunggah admin) untuk ditampilkan sebagai ikon profil.
class FotoProfil
{
    // Mengambil alamat foto untuk satu karyawan; bernilai null apabila belum ada foto. Parameter ?v= berubah saat foto diganti sehingga cache browser tidak menampilkan foto lama.
    public static function untuk(?Karyawan $karyawan): ?string
    {
        if (! $karyawan || ! $karyawan->foto_wajah) {
            return null;
        }

        return route('karyawan.foto', $karyawan->id_karyawan) . '?v=' . substr(md5($karyawan->foto_wajah), 0, 8);
    }

    // Mengambil alamat foto untuk pengguna yang sedang login apabila perannya karyawan dan sudah memiliki foto; selain itu bernilai null.
    public static function url(): ?string
    {
        $user = session('auth_user');
        if (($user['role'] ?? null) !== 'karyawan') {
            return null;
        }

        // Menyimpan hasil pada atribut request yang sedang berjalan (bukan variabel static) agar tidak bocor atau basi antar request.
        $atribut = request()->attributes;
        if (! $atribut->has('foto_profil_url')) {
            // Menangani kondisi ketika foto gagal dibaca (misalnya kolom foto_wajah belum ada karena migrasi database belum dijalankan): halaman tidak boleh error 500, cukup tampil tanpa foto karena ikon profil hanya hiasan pada header.
            try {
                $atribut->set('foto_profil_url', Skema::punya('karyawan', 'foto_wajah')
                    ? self::untuk(Karyawan::where('id_user', $user['id_user'])->first(['id_karyawan', 'foto_wajah']))
                    : null);
            } catch (QueryException $e) {
                Log::warning('Foto profil karyawan tidak dapat dimuat; jalankan "php artisan migrate" bila kolom foto_wajah belum ada. ' . $e->getMessage());
                $atribut->set('foto_profil_url', null);
            }
        }

        return $atribut->get('foto_profil_url');
    }
}