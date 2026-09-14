<?php

namespace App\Support;

use App\Models\Izin;
use App\Models\Presensi;

// Menyentralisasi aturan otorisasi kepemilikan sumber daya (Izin & Presensi) yang sebelumnya diimplementasikan
// secara terpisah (dan berpotensi menyimpang seiring waktu) di IzinController dan FileController, sehingga risiko
// human error saat menambah fitur baru berkurang (lihat temuan I11 pada laporan pengujian).
//
// Sengaja dibuat sebagai kelas PHP polos (bukan Laravel Policy/Gate) karena aplikasi ini memakai sesi ringan
// (session('auth_user')) alih-alih Auth facade bawaan Laravel (lihat App\Http\Middleware\EnsureAuthenticated).
// Policy/Gate bawaan Laravel bergantung pada Auth::user(), yang tidak diisi oleh mekanisme login aplikasi ini,
// sehingga Policy/Gate tidak akan otomatis terpanggil dengan benar tanpa perubahan arsitektur autentikasi yang
// lebih besar. Sentralisasi ini tetap memberi manfaat yang sama (satu sumber kebenaran, mudah diuji terpisah)
// tanpa mengubah cara aplikasi ini melakukan autentikasi.
class Akses
{
    // Menentukan apakah role & id_karyawan yang diberikan boleh MELIHAT suatu pengajuan Izin/Sakit/Cuti/Lembur:
    // admin boleh melihat semua, karyawan hanya boleh melihat pengajuan yang id_karyawan-nya sama dengan miliknya
    // (untuk pengajuan Lembur, id_karyawan pada baris tsb adalah karyawan yang MENJADI TUJUAN lembur).
    public static function bolehLihatIzin(string $role, ?int $idKaryawan, Izin $izin): bool
    {
        return $role === 'admin' || $izin->id_karyawan === $idKaryawan;
    }

    // Menentukan apakah role & id_karyawan yang diberikan boleh melihat foto presensi milik suatu baris Presensi:
    // admin boleh melihat semua, karyawan hanya boleh melihat baris presensi miliknya sendiri.
    public static function bolehLihatPresensi(string $role, ?int $idKaryawan, Presensi $presensi): bool
    {
        return $role === 'admin' || $presensi->id_karyawan === $idKaryawan;
    }

    // Menentukan apakah role & id_karyawan yang diberikan adalah PIHAK PENGAJU suatu pengajuan, dipakai untuk
    // membatasi hak edit/hapus: admin untuk pengajuan Lembur (karena Lembur diajukan admin atas nama karyawan),
    // atau karyawan pemilik untuk jenis pengajuan lainnya (Izin/Sakit/Cuti).
    public static function isPemilikIzin(string $role, ?int $idKaryawan, Izin $izin): bool
    {
        if ($izin->jenis === 'Lembur') {
            return $role === 'admin';
        }

        return $role === 'karyawan' && $izin->id_karyawan === $idKaryawan;
    }
}