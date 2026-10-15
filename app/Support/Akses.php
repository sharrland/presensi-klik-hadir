<?php

namespace App\Support;

use App\Models\Izin;
use App\Models\Presensi;

// Menyentralisasi aturan otorisasi kepemilikan sumber daya (Izin dan Presensi) agar tidak diimplementasikan terpisah di IzinController dan FileController, sehingga aturan tetap konsisten dan risiko kesalahan saat menambah fitur baru berkurang.
// Dibuat sebagai kelas PHP polos (bukan Laravel Policy atau Gate) karena aplikasi memakai sesi ringan (session('auth_user')) dan bukan Auth facade bawaan Laravel (lihat App\Http\Middleware\EnsureAuthenticated); Policy atau Gate bergantung pada Auth::user() yang tidak diisi oleh mekanisme login aplikasi ini.
// Sentralisasi ini tetap memberi satu sumber kebenaran dan mudah diuji secara terpisah tanpa mengubah cara aplikasi melakukan autentikasi.
class Akses
{
    // Menentukan apakah role dan id_karyawan yang diberikan boleh melihat suatu pengajuan Izin/Sakit/Cuti/Lembur: admin boleh melihat semua, karyawan hanya boleh melihat pengajuan dengan id_karyawan yang sama dengan miliknya.
    // Untuk pengajuan Lembur, id_karyawan pada baris tersebut adalah karyawan yang menjadi tujuan lembur.
    public static function bolehLihatIzin(string $role, ?int $idKaryawan, Izin $izin): bool
    {
        return $role === 'admin' || $izin->id_karyawan === $idKaryawan;
    }

    // Menentukan apakah role dan id_karyawan yang diberikan boleh melihat foto presensi pada suatu baris Presensi: admin boleh melihat semua, karyawan hanya boleh melihat baris presensi miliknya sendiri.
    public static function bolehLihatPresensi(string $role, ?int $idKaryawan, Presensi $presensi): bool
    {
        return $role === 'admin' || $presensi->id_karyawan === $idKaryawan;
    }

    // Menentukan apakah role dan id_karyawan yang diberikan adalah pihak pengaju suatu pengajuan, dipakai untuk membatasi hak edit dan hapus: admin untuk pengajuan Lembur (karena Lembur diajukan admin atas nama karyawan), atau karyawan pemilik untuk jenis pengajuan lainnya (Izin/Sakit/Cuti).
    public static function isPemilikIzin(string $role, ?int $idKaryawan, Izin $izin): bool
    {
        if ($izin->jenis === 'Lembur') {
            return $role === 'admin';
        }

        return $role === 'karyawan' && $izin->id_karyawan === $idKaryawan;
    }
}