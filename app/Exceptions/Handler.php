<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

// Digunakan untuk menangani pengecualian (exception) pada aplikasi, termasuk pelaporan kesalahan dan tampilan khusus ketika data yang dikirim melebihi batas ukuran server.
class Handler extends ExceptionHandler
{
    // Menentukan input sensitif (password) yang tidak disimpan kembali ke sesi ketika validasi gagal.
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    // Mendaftarkan penanganan pelaporan dan tampilan exception.
    public function register(): void
    {
        // Menyediakan callback pelaporan exception; tidak ada pelaporan tambahan yang dikonfigurasi sehingga memakai pelaporan bawaan Laravel.
        $this->reportable(function (Throwable $e) {
        });

        // Menangani kondisi ketika data yang dikirim melebihi batas ukuran POST server (misalnya unggahan bukti terlalu besar).
        $this->renderable(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, $request) {
            // Mengembalikan pesan kesalahan berformat JSON dengan status 413 apabila permintaan berasal dari AJAX.
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Ukuran data yang dikirim terlalu besar untuk server ini.'], 413);
            }

            // Menentukan halaman sebelumnya tanpa parameter gagal_unggah lama agar penanda tidak bertumpuk.
            $sebelumnya = preg_replace('/([?&])gagal_unggah=1&?/', '$1', url()->previous());
            $sebelumnya = rtrim($sebelumnya, '?&');

            // Mengarahkan pengguna kembali ke halaman sebelumnya dengan parameter gagal_unggah=1 agar halaman menampilkan pesan unggahan gagal.
            return redirect()->to($sebelumnya . (str_contains($sebelumnya, '?') ? '&' : '?') . 'gagal_unggah=1');
        });
    }
}