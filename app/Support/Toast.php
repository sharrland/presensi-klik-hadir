<?php

namespace App\Support;

// Digunakan untuk menyimpan pesan ke dalam sesi (flash) yang diambil oleh layout Blade bersama dan ditampilkan sebagai toast SweetAlert2 (lihat resources/views/components/toast.blade.php).
class Toast
{
    // Menyimpan pesan berjenis sukses untuk ditampilkan sebagai toast.
    public static function success(string $message): void
    {
        self::flash('success', $message);
    }

    // Menyimpan pesan berjenis kesalahan untuk ditampilkan sebagai toast.
    public static function error(string $message): void
    {
        self::flash('error', $message);
    }

    // Menyimpan pesan berjenis informasi untuk ditampilkan sebagai toast.
    public static function info(string $message): void
    {
        self::flash('info', $message);
    }

    // Menyimpan pesan berjenis peringatan untuk ditampilkan sebagai toast.
    public static function warning(string $message): void
    {
        self::flash('warning', $message);
    }

    // Menyimpan jenis dan isi pesan ke dalam sesi (flash) dengan kunci 'toast' agar tampil pada request berikutnya.
    private static function flash(string $type, string $message): void
    {
        session()->flash('toast', [
            'type' => $type,
            'message' => $message,
        ]);
    }
}