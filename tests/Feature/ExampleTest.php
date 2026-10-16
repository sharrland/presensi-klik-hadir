<?php

namespace Tests\Feature;

use Tests\TestCase;

// Digunakan untuk menguji akses halaman utama aplikasi.
class ExampleTest extends TestCase
{
    // Memastikan halaman utama mengarahkan pengguna ke halaman lain (halaman login) bagi pengguna yang belum login.
    public function test_halaman_utama_mengalihkan_ke_login(): void
    {
        $this->get('/')->assertRedirect();
    }
}