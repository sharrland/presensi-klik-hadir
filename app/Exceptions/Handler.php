<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // Menangani unggahan yang melebihi post_max_size PHP/server. Tanpa penanganan ini seluruh isi form hilang di sisi server
        // sehingga pengguna hanya melihat halaman "419 Page Expired"/error tanpa petunjuk. Pengguna dikembalikan ke form
        // sebelumnya dengan penanda ?gagal_unggah=1 (BUKAN pesan flash sesi, karena pemeriksaan ukuran POST berjalan sebelum
        // sesi dimulai sehingga flash tidak akan tersimpan); form menampilkan pesan jelas berdasarkan penanda tsb.
        $this->renderable(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Ukuran data yang dikirim terlalu besar untuk server ini.'], 413);
            }

            $sebelumnya = preg_replace('/([?&])gagal_unggah=1&?/', '$1', url()->previous());
            $sebelumnya = rtrim($sebelumnya, '?&');

            return redirect()->to($sebelumnya . (str_contains($sebelumnya, '?') ? '&' : '?') . 'gagal_unggah=1');
        });
    }
}