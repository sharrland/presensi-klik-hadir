<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Digunakan untuk menyimpan pengaturan presensi yang berlaku untuk seluruh sistem (satu baris dengan id 1), yaitu aturan foto selfie dan radius lokasi presensi.
class Pengaturan extends Model
{
    protected $table = 'pengaturan';

    // Menentukan kolom yang boleh diisi secara massal untuk data Pengaturan, meliputi aturan penggunaan foto selfie serta pengaturan lokasi acuan dan radius presensi.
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

    // Mengambil baris pengaturan aktif (id tetap 1) dan membuatnya otomatis dengan nilai default apabila belum ada.
    public static function aktif(): self
    {
        $pengaturan = static::query()->firstOrCreate(['id' => 1]);

        // Memuat ulang data apabila baris baru saja dibuat, karena nilai bawaan kolom dari database baru terisi setelah dimuat ulang.
        // Tanpa pemuatan ulang ini radius_nilai bernilai null sehingga radiusMeter() menimbulkan TypeError dan halaman Presensi mengalami error 500.
        if ($pengaturan->wasRecentlyCreated) {
            $pengaturan->refresh();
        }

        return $pengaturan;
    }

    // Menghitung nilai radius lokasi presensi dalam satuan meter, dikonversi dari Kilometer apabila satuan yang dipilih adalah Kilometer.
    public function radiusMeter(): float
    {
        $nilai = (float) ($this->radius_nilai ?? 0);

        return $this->radius_satuan === 'Kilometer' ? $nilai * 1000 : $nilai;
    }

    // Menghitung jarak lurus (dalam meter) antara lokasi acuan yang dikonfigurasi admin dan koordinat yang diberikan, menggunakan formula Haversine.
    public function jarakDariLokasi(float $lat, float $lon): ?float
    {
        // Memastikan lokasi acuan sudah dikonfigurasi sebelum jarak dihitung; bernilai null apabila belum dikonfigurasi.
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
}