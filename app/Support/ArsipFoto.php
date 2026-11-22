<?php

namespace App\Support;

use App\Models\Presensi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

// Digunakan untuk menyediakan aturan dan ringkasan pengarsipan foto: masa simpan yang berlaku, penentuan foto bertanda yang disimpan lebih lama, serta ringkasan pembersihan terakhir untuk kartu informasi di halaman Riwayat Presensi.
// Ringkasan disimpan di cache oleh perintah presensi:bersihkan-foto sehingga halaman tidak perlu memindai folder foto setiap dibuka.
class ArsipFoto
{
    // Menentukan kunci cache tempat ringkasan pembersihan terakhir disimpan.
    private const KUNCI_CACHE = 'arsip_foto_ringkasan';

    // Mengambil masa simpan (bulan) untuk foto presensi biasa, foto presensi bertanda, dan bukti izin dari config/foto.php, dengan batas bawah agar nilai salah ketik tidak menghapus foto yang masih baru.
    public static function retensi(): array
    {
        $minimal = max(1, (int) config('foto.retensi_minimal_bulan', 1));

        return [
            'normal' => max($minimal, (int) config('foto.retensi_bulan_normal', 3)),
            'bertanda' => max($minimal, (int) config('foto.retensi_bulan_bertanda', 12)),
            'bukti' => max($minimal, (int) config('foto.retensi_bulan_bukti', 12)),
        ];
    }

    // Menentukan apakah foto presensi masuk atau pulang termasuk foto bertanda yang perlu disimpan lebih lama untuk ditinjau: dari galeri, mirip foto lama, wajah tidak terverifikasi, liveness tidak lolos, atau barisnya pernah dikoreksi admin.
    public static function bertanda(Presensi $presensi, string $jenis): bool
    {
        return $presensi->{'sumber_foto_' . $jenis} === 'galeri'
            || (bool) $presensi->{'foto_' . $jenis . '_mirip_sebelumnya'}
            || $presensi->{'status_wajah_' . $jenis} === FaceRecognition::TIDAK_TERVERIFIKASI
            || $presensi->{'status_liveness_' . $jenis} === Liveness::TIDAK_LOLOS
            || $presensi->dikoreksi_pada !== null;
    }

    // Mencatat hasil satu kali pembersihan (bukan simulasi) ke cache: waktu, jumlah berkas, dan ukuran yang dibebaskan.
    public static function catat(int $berkas, int $byte): void
    {
        Cache::forever(self::KUNCI_CACHE, [
            'terakhir' => Carbon::now()->toIso8601String(),
            'berkas' => $berkas,
            'byte' => $byte,
        ]);
    }

    // Menyusun ringkasan untuk kartu informasi: status (nonaktif, belum_pernah, normal, atau terlambat), waktu pembersihan terakhir dan berikutnya, hasil pembersihan terakhir, serta masa simpan yang berlaku.
    // Status terlambat muncul bila pembersihan aktif tetapi sudah melewati batas hari tanpa berjalan, sebagai tanda bagi admin bahwa jadwal (cron) perlu diperiksa.
    public static function ringkasan(): array
    {
        $catatan = Cache::get(self::KUNCI_CACHE);
        $terakhir = is_array($catatan) && ! empty($catatan['terakhir']) ? Carbon::parse($catatan['terakhir']) : null;
        $aktif = (bool) config('foto.arsip_aktif', false);
        $berikutnya = $terakhir?->copy()->addDays(max(1, (int) config('foto.interval_hari', 7)));

        $status = match (true) {
            ! $aktif => 'nonaktif',
            $terakhir === null => 'belum_pernah',
            $terakhir->diffInDays(Carbon::now()) > max(1, (int) config('foto.peringatan_hari', 10)) => 'terlambat',
            default => 'normal',
        };

        return [
            'status' => $status,
            'terakhir' => $terakhir,
            'berikutnya' => $berikutnya,
            'berkas' => (int) ($catatan['berkas'] ?? 0),
            'mb' => round(((int) ($catatan['byte'] ?? 0)) / 1048576, 1),
            'retensi' => self::retensi(),
        ];
    }
}
