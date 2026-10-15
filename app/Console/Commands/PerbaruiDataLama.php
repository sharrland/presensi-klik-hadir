<?php

namespace App\Console\Commands;

use App\Models\Karyawan;
use App\Models\Presensi;
use App\Support\FaceRecognition;
use App\Support\ImageHash;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

// Menyesuaikan data presensi LAMA (sebelum ada pHash & Face Recognition) dengan kondisi sistem sekarang:
// 1. Menghitung pHash foto masuk/pulang dari file yang sudah tersimpan, lalu menghitung ulang penanda
//    "mirip foto sebelumnya" secara kronologis per karyawan (sama seperti logika saat presensi baru).
// 2. Mengisi status wajah "Tidak Dapat Diverifikasi" untuk presensi lama yang punya foto tetapi belum punya status
//    (sidik wajah presensi diekstraksi di BROWSER saat presensi, jadi tidak mungkin dihitung mundur dari server).
// Aman dijalankan berulang (idempotent). Jalankan "php artisan migrate --force" lebih dulu agar kolomnya ada.
class PerbaruiDataLama extends Command
{
    protected $signature = 'presensi:perbarui-data-lama
        {--simulasi : Hanya tampilkan hasil, tidak menyimpan apa pun}
        {--ulang : Hitung ulang pHash & penanda mirip untuk SEMUA foto, termasuk yang sudah punya hash}
        {--lewati-status-wajah : Jangan isi status wajah "Tidak Dapat Diverifikasi" pada presensi lama}';

    protected $description = 'Melengkapi pHash, penanda foto mirip, dan status wajah pada data presensi lama';

    public function handle(): int
    {
        foreach (['phash_foto_masuk', 'foto_masuk_mirip_sebelumnya', 'status_wajah_masuk'] as $kolom) {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('presensi', $kolom)) {
                $this->error("Kolom presensi.{$kolom} belum ada. Jalankan dulu: php artisan migrate --force");

                return self::FAILURE;
            }
        }

        if (! extension_loaded('gd')) {
            $this->error('Ekstensi PHP GD tidak aktif; pHash tidak dapat dihitung. Aktifkan lewat cPanel > Select PHP Version > Extensions.');

            return self::FAILURE;
        }

        $simulasi = (bool) $this->option('simulasi');
        $ulang = (bool) $this->option('ulang');
        $isiStatus = ! $this->option('lewati-status-wajah');

        $ringkas = ['baris' => 0, 'hash_baru' => 0, 'hash_gagal' => 0, 'file_hilang' => 0, 'ditandai_mirip' => 0, 'status_wajah' => 0];

        foreach (Karyawan::pluck('id_karyawan') as $idKaryawan) {
            // Riwayat hash karyawan ini, dibangun berurutan waktu supaya "mirip" hanya dibandingkan dengan foto yang LEBIH DULU.
            $riwayat = [];

            $rows = Presensi::where('id_karyawan', $idKaryawan)
                ->where(fn ($q) => $q->whereNotNull('foto_masuk')->orWhereNotNull('foto_pulang'))
                ->orderBy('tanggal')->orderBy('id_presensi')
                ->get();

            foreach ($rows as $p) {
                $ubah = [];

                foreach (['masuk', 'pulang'] as $jenis) {
                    $foto = $p->{'foto_' . $jenis};
                    if (! $foto) {
                        continue;
                    }

                    $hash = $p->{'phash_foto_' . $jenis};
                    $perluHitung = $ulang || $hash === null;

                    if ($perluHitung) {
                        $path = $this->pathAbsolut($foto);
                        if ($path === null) {
                            $ringkas['file_hilang']++;
                        } else {
                            $hash = ImageHash::hitung($path);
                            $hash === null ? $ringkas['hash_gagal']++ : $ringkas['hash_baru']++;
                        }
                    }

                    if ($hash !== null) {
                        if ($perluHitung) {
                            $mirip = collect($riwayat)->contains(fn ($lama) => ImageHash::mirip($hash, $lama));
                            $mirip && $ringkas['ditandai_mirip']++;

                            if ($hash !== $p->{'phash_foto_' . $jenis}) {
                                $ubah['phash_foto_' . $jenis] = $hash;
                            }
                            if ($mirip !== (bool) $p->{'foto_' . $jenis . '_mirip_sebelumnya'}) {
                                $ubah['foto_' . $jenis . '_mirip_sebelumnya'] = $mirip;
                            }
                        }
                        $riwayat[] = $hash;
                    }

                    if ($isiStatus && $p->{'status_wajah_' . $jenis} === null) {
                        $ubah['status_wajah_' . $jenis] = FaceRecognition::TIDAK_DAPAT_DIVERIFIKASI;
                        $ringkas['status_wajah']++;
                    }
                }

                if ($ubah) {
                    $ringkas['baris']++;
                    if (! $simulasi) {
                        // Query langsung agar updated_at / jejak koreksi admin tidak berubah.
                        Presensi::where('id_presensi', $p->id_presensi)->toBase()->update($ubah);
                    }
                }
            }
        }

        $this->table(['Keterangan', 'Jumlah'], [
            ['Baris presensi diperbarui' . ($simulasi ? ' (simulasi)' : ''), $ringkas['baris']],
            ['pHash baru dihitung', $ringkas['hash_baru']],
            ['Foto ditandai mirip foto sebelumnya', $ringkas['ditandai_mirip']],
            ['Status wajah diisi "Tidak Dapat Diverifikasi"', $ringkas['status_wajah']],
            ['File foto tidak ditemukan di storage', $ringkas['file_hilang']],
            ['File ada tapi tidak terbaca GD', $ringkas['hash_gagal']],
        ]);

        return self::SUCCESS;
    }

    // Mencari file foto di disk privat, lalu di disk public (data lama); null bila tidak ada.
    private function pathAbsolut(string $path): ?string
    {
        foreach (['presensi_private', 'public'] as $disk) {
            // Storage::disk() bertipe kontrak Filesystem yang tidak mendeklarasikan path(); anotasi ini hanya
            // memberi tahu Intelephense tipe konkretnya (sama seperti di PresensiController), perilaku tidak berubah.
            /** @var \Illuminate\Filesystem\FilesystemAdapter $penyimpanan */
            $penyimpanan = Storage::disk($disk);

            if ($penyimpanan->exists($path)) {
                return $penyimpanan->path($path);
            }
        }

        return null;
    }
}