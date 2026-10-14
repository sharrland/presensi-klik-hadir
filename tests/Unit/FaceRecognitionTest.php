<?php

namespace Tests\Unit;

use App\Support\FaceRecognition;
use Tests\TestCase;

class FaceRecognitionTest extends TestCase
{
    private function vektor(float $tambah = 0.0): string
    {
        // Descriptor sungguhan bervariasi antar elemen (vektor yang seluruh nilainya sama ditolak sebagai tidak bermakna).
        $v = array_map(fn (int $i) => $i * 0.01, range(0, 127));
        $v[0] += $tambah;

        return json_encode($v);
    }

    public function test_tanpa_foto_tidak_ada_hasil(): void
    {
        $this->assertSame([null, null], FaceRecognition::tentukan($this->vektor(), $this->vektor(0.3), false));
    }

    public function test_wajah_mirip_terverifikasi(): void
    {
        [$status, $jarak] = FaceRecognition::tentukan($this->vektor(), $this->vektor(0.3), true);
        $this->assertSame(FaceRecognition::TERVERIFIKASI, $status);
        $this->assertEqualsWithDelta(0.3, $jarak, 0.001);
    }

    public function test_wajah_berbeda_tidak_terverifikasi(): void
    {
        [$status] = FaceRecognition::tentukan($this->vektor(), $this->vektor(0.9), true);
        $this->assertSame(FaceRecognition::TIDAK_TERVERIFIKASI, $status);
    }

    // MSL-12: descriptor yang identik dengan referensi (disalin lalu dikirim ulang) dicurigai.
    public function test_descriptor_identik_dengan_referensi_ditandai_tidak_terverifikasi(): void
    {
        [$status, $jarak] = FaceRecognition::tentukan($this->vektor(), $this->vektor(), true);
        $this->assertSame(FaceRecognition::TIDAK_TERVERIFIKASI, $status);
        $this->assertSame(0.0, $jarak);
    }

    public function test_pemeriksaan_identik_dapat_dimatikan_lewat_konfigurasi(): void
    {
        config(['face.ambang_identik' => 0]);
        [$status] = FaceRecognition::tentukan($this->vektor(), $this->vektor(), true);
        $this->assertSame(FaceRecognition::TERVERIFIKASI, $status);
    }

    public function test_data_wajah_tidak_valid_tidak_dapat_diverifikasi(): void
    {
        $this->assertSame([FaceRecognition::TIDAK_DAPAT_DIVERIFIKASI, null], FaceRecognition::tentukan($this->vektor(), 'ngawur', true));
        $this->assertSame([FaceRecognition::TIDAK_DAPAT_DIVERIFIKASI, null], FaceRecognition::tentukan(null, $this->vektor(), true));
    }
}