<?php

namespace App\Console\Commands;

use App\Models\Izin;
use App\Models\Presensi;
use App\Support\KompresiGambar;
use App\Support\Skema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Digunakan untuk mengompres foto presensi dan bukti izin lama yang sudah tersimpan (sekali jalan setelah penerapan), memakai aturan ukuran yang sama dengan unggahan baru pada config/foto.php.
// Berkas hanya diganti bila hasilnya lebih kecil; kolom phash tidak berubah sehingga deteksi mirip foto lama tetap berjalan, dan hash SHA-256 diperbarui untuk berkas yang diganti.
class KompresFoto extends Command
{
    // Menentukan nama perintah artisan beserta opsi --simulasi (hanya melaporkan), --jenis (presensi, bukti, atau semua), dan --batas (jumlah berkas maksimal per jalan).
    protected $signature = 'presensi:kompres-foto
        {--simulasi : Hanya melaporkan perkiraan penghematan tanpa mengubah berkas}
        {--jenis=semua : presensi, bukti, atau semua}
        {--batas=1000 : Jumlah berkas maksimal yang diperiksa dalam satu kali jalan}';

    protected $description = 'Mengompres foto presensi dan bukti izin lama agar penyimpanan lebih kecil (data rekap tidak berubah)';

    // Digunakan untuk menjalankan proses kompresi ketika perintah artisan ini dieksekusi.
    public function handle(): int
    {
        $simulasi = (bool) $this->option('simulasi');
        $jenis = (string) $this->option('jenis');
        $batas = max(1, (int) $this->option('batas'));

        // Memastikan ekstensi GD tersedia karena seluruh kompresi bergantung padanya.
        if (! extension_loaded('gd')) {
            $this->error('Ekstensi PHP GD tidak aktif di server ini; aktifkan GD melalui cPanel (Select PHP Version) terlebih dahulu.');

            return self::FAILURE;
        }

        $diperiksa = 0;
        $diubah = 0;
        $lama = 0;
        $baru = 0;

        // Memproses foto presensi masuk dan pulang pada baris yang masih memiliki berkas foto.
        if (in_array($jenis, ['semua', 'presensi'], true)) {
            $adaHash = Skema::punya('presensi', ['sha256_foto_masuk', 'sha256_foto_pulang']);
            Presensi::query()
                ->where(fn ($q) => $q->whereNotNull('foto_masuk')->orWhereNotNull('foto_pulang'))
                ->chunkById(200, function ($daftar) use (&$diperiksa, &$diubah, &$lama, &$baru, $batas, $simulasi, $adaHash) {
                    foreach ($daftar as $presensi) {
                        foreach (['masuk', 'pulang'] as $sisi) {
                            $path = $presensi->{'foto_' . $sisi};
                            if (! $path) {
                                continue;
                            }
                            if ($diperiksa >= $batas) {
                                return false;
                            }

                            $diperiksa++;
                            $hasil = KompresiGambar::proses(
                                'presensi_private',
                                $path,
                                (int) config('foto.sisi_presensi', 800),
                                (int) config('foto.mutu_presensi', 72),
                                (int) config('foto.target_presensi_kb', 100) * 1024,
                                $simulasi
                            );

                            if (! $hasil['berubah']) {
                                continue;
                            }

                            $diubah++;
                            $lama += $hasil['lama'];
                            $baru += $hasil['baru'];

                            // Memperbarui path dan hash SHA-256 baris presensi untuk berkas yang diganti, tanpa mengubah updated_at.
                            if (! $simulasi) {
                                $atribut = ['foto_' . $sisi => $hasil['path']];
                                if ($adaHash) {
                                    // Menegaskan bahwa disk adalah penyimpanan berkas lokal (FilesystemAdapter) yang memiliki metode path().
                                    /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
                                    $disk = Storage::disk('presensi_private');
                                    $atribut['sha256_foto_' . $sisi] = hash_file('sha256', $disk->path($hasil['path']));
                                }
                                DB::table('presensi')->where('id_presensi', $presensi->id_presensi)->update($atribut);
                            }
                        }
                    }
                }, 'id_presensi');
        }

        // Memproses gambar bukti izin: bukti PNG diubah menjadi JPEG sehingga path dan ekstensi nama file ikut diperbarui; nama asli lainnya tidak berubah.
        if (in_array($jenis, ['semua', 'bukti'], true) && $diperiksa < $batas) {
            Izin::query()->whereNotNull('bukti')->chunkById(100, function ($daftar) use (&$diperiksa, &$diubah, &$lama, &$baru, $batas, $simulasi) {
                foreach ($daftar as $izin) {
                    $paths = [];
                    $namas = [];
                    $berubah = false;

                    foreach ($izin->daftarBukti() as $bukti) {
                        $path = $bukti['path'];
                        $nama = $bukti['nama'];

                        // Hanya gambar yang dikompres dan hanya selama batas jalan belum tercapai; bukti selain gambar dibiarkan.
                        if ($bukti['gambar'] && $diperiksa < $batas) {
                            $diperiksa++;
                            $hasil = KompresiGambar::proses(
                                'presensi_private',
                                $path,
                                (int) config('foto.sisi_bukti', 1400),
                                (int) config('foto.mutu_bukti', 78),
                                (int) config('foto.target_bukti_kb', 700) * 1024,
                                $simulasi
                            );

                            if ($hasil['berubah']) {
                                $berubah = true;
                                $diubah++;
                                $lama += $hasil['lama'];
                                $baru += $hasil['baru'];
                                // Menyesuaikan ekstensi nama file asli bila berkas diubah menjadi JPEG.
                                if ($hasil['path'] !== $path) {
                                    $nama = preg_replace('/\.[^.]+$/', '', $nama) . '.jpg';
                                }
                                $path = $hasil['path'];
                            }
                        }

                        $paths[] = $path;
                        $namas[] = $nama;
                    }

                    // Menyimpan daftar path dan nama file bukti yang baru apabila ada berkas yang berubah.
                    if ($berubah && ! $simulasi) {
                        DB::table('izin')->where('id_izin', $izin->id_izin)->update([
                            'bukti' => Izin::susunDaftar($paths),
                            'bukti_nama_file' => Izin::susunDaftar($namas),
                        ]);
                    }

                    if ($diperiksa >= $batas) {
                        return false;
                    }
                }
            }, 'id_izin');
        }

        $hemat = round(($lama - $baru) / 1048576, 1);
        $this->info(($simulasi ? '[SIMULASI] ' : '') . "Diperiksa {$diperiksa} berkas; " . ($simulasi ? 'akan dikompres ' : 'dikompres ') . "{$diubah} berkas; penghematan sekitar {$hemat} MB (" . round($lama / 1048576, 1) . ' MB menjadi ' . round($baru / 1048576, 1) . ' MB).');
        if ($diperiksa >= $batas) {
            $this->warn("Batas {$batas} berkas per jalan tercapai; jalankan lagi untuk memproses sisanya.");
        }

        return self::SUCCESS;
    }
}