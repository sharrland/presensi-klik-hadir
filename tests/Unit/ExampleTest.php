<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     *
     * Rute '/' mengarahkan (redirect) ke halaman login untuk pengguna yang belum terautentikasi - lihat
     * routes/web.php - sehingga test ini SEBELUMNYA selalu gagal (mengharapkan 200, padahal aplikasi
     * mengembalikan 302). Diperbaiki agar memeriksa perilaku yang sebenarnya: redirect ke rute 'login'
     * (perbaikan bug, konsisten dengan temuan pengujian mengenai test bawaan yang tidak pernah diperbarui).
     */
    public function test_the_application_redirects_guests_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('login'));
    }
}