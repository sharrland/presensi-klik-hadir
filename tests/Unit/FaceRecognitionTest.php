<?php

namespace Tests\Unit;

use App\Support\FaceRecognition;
use Tests\TestCase;

// Digunakan untuk menguji penentuan status verifikasi wajah pada FaceRecognition berdasarkan jarak antara descriptor referensi dan descriptor foto presensi.
class FaceRecognitionTest extends TestCase
{
    // Menyediakan vektor descriptor wajah 128 dimensi dalam format JSON, dengan nilai elemen pertama dapat digeser untuk mensimulasikan perbedaan wajah.
    private function vektor(float $tambah = 0.0): string
    {
        $v = array_map(fn (int $i) => $i * 0.01, range(0, 127));
        $v[0] += $tambah;

        return json_encode($v);
    }

    // Memastikan tidak ada status maupun jarak (null) ketika presensi dilakukan tanpa foto.
    public function test_tanpa_foto_tidak_ada_hasil(): void
    {
        $this->assertSame([null, null], FaceRecognition::tentukan($this->vektor(), $this->vektor(0.3), false));
    }

    // Memastikan wajah yang mirip (jarak 0.3) berstatus terverifikasi dan jarak yang dihitung sesuai.
    public function test_wajah_mirip_terverifikasi(): void
    {
        [$status, $jarak] = FaceRecognition::tentukan($this->vektor(), $this->vektor(0.3), true);
        $this->assertSame(FaceRecognition::TERVERIFIKASI, $status);
        $this->assertEqualsWithDelta(0.3, $jarak, 0.001);
    }

    // Memastikan wajah yang berbeda jauh (jarak 0.9) berstatus tidak terverifikasi.
    public function test_wajah_berbeda_tidak_terverifikasi(): void
    {
        [$status] = FaceRecognition::tentukan($this->vektor(), $this->vektor(0.9), true);
        $this->assertSame(FaceRecognition::TIDAK_TERVERIFIKASI, $status);
    }

    // Memastikan descriptor yang identik persis dengan referensi ditandai tidak terverifikasi (jarak 0) karena terindikasi memakai foto yang sama.
    public function test_descriptor_identik_dengan_referensi_ditandai_tidak_terverifikasi(): void
    {
        [$status, $jarak] = FaceRecognition::tentukan($this->vektor(), $this->vektor(), true);
        $this->assertSame(FaceRecognition::TIDAK_TERVERIFIKASI, $status);
        $this->assertSame(0.0, $jarak);
    }

    // Memastikan pemeriksaan descriptor identik dapat dimatikan melalui konfigurasi sehingga hasilnya terverifikasi.
    public function test_pemeriksaan_identik_dapat_dimatikan_lewat_konfigurasi(): void
    {
        config(['face.ambang_identik' => 0]);
        [$status] = FaceRecognition::tentukan($this->vektor(), $this->vektor(), true);
        $this->assertSame(FaceRecognition::TERVERIFIKASI, $status);
    }

    // Memastikan data wajah yang tidak valid atau kosong menghasilkan status tidak dapat diverifikasi tanpa jarak.
    public function test_data_wajah_tidak_valid_tidak_dapat_diverifikasi(): void
    {
        $this->assertSame([FaceRecognition::TIDAK_DAPAT_DIVERIFIKASI, null], FaceRecognition::tentukan($this->vektor(), 'ngawur', true));
        $this->assertSame([FaceRecognition::TIDAK_DAPAT_DIVERIFIKASI, null], FaceRecognition::tentukan(null, $this->vektor(), true));
    }
}