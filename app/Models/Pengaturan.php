<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pengaturan extends Model
{
    protected $table = 'pengaturan';

    // Menentukan kolom yang boleh diisi secara massal untuk data Pengaturan, termasuk aturan foto selfie dan radius lokasi presensi.
    protected $fillable = [
        'gunakan_foto_selfie',
        'gunakan_radius_lokasi', 'latitude', 'longitude', 'radius_nilai', 'radius_satuan',
    ];

    // Menentukan tipe data hasil casting untuk kolom boolean dan kolom angka desimal.
    protected $casts = [
        'gunakan_foto_selfie' => 'boolean',
        'gunakan_radius_lokasi' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'radius_nilai' => 'float',
    ];

    // Mengambil baris pengaturan aktif (id tetap 1), dan membuatnya otomatis dengan nilai default apabila belum pernah ada.
    public static function aktif(): self
    {
        return static::query()->firstOrCreate(['id' => 1]);
    }

    // Menghitung nilai radius lokasi presensi dalam satuan meter, dikonversi dari satuan Kilometer apabila diperlukan.
    public function radiusMeter(): float
    {
        return $this->radius_satuan === 'Kilometer' ? $this->radius_nilai * 1000 : $this->radius_nilai;
    }

    // Menghitung jarak lurus (meter) antara lokasi yang dikonfigurasi admin dan koordinat yang diberikan, menggunakan formula Haversine.
    public function jarakDariLokasi(float $lat, float $lon): ?float
    {
        // Memastikan lokasi acuan sudah dikonfigurasi sebelum jarak dapat dihitung.
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        $bumiMeter = 6371000;
        $dLat = deg2rad($lat - $this->latitude);
        $dLon = deg2rad($lon - $this->longitude);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($this->latitude)) * cos(deg2rad($lat)) * sin($dLon / 2) ** 2;

        return $bumiMeter * (2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    // Menentukan apakah suatu koordinat berada dalam radius yang dikonfigurasi; dianggap tidak dibatasi jika fitur radius nonaktif atau lokasi belum diatur.
    public function dalamRadius(?float $lat, ?float $lon): bool
    {
        // Menangani kondisi ketika fitur radius nonaktif atau lokasi acuan belum diatur, sehingga tidak ada pembatasan.
        if (! $this->gunakan_radius_lokasi || $this->latitude === null || $this->longitude === null) {
            return true;
        }

        // Menangani kondisi ketika koordinat yang diperiksa tidak tersedia.
        if ($lat === null || $lon === null) {
            return false;
        }

        return $this->jarakDariLokasi($lat, $lon) <= $this->radiusMeter();
    }
}