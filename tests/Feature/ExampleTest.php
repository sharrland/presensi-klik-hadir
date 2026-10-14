<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    // Halaman '/' mengalihkan pengguna ke halaman login (HTTP 302), bukan menampilkan halaman (HTTP 200) - assertion lama keliru.
    public function test_halaman_utama_mengalihkan_ke_login(): void
    {
        $this->get('/')->assertRedirect();
    }
}