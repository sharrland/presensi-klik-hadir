<?php

namespace App\Console\Commands;

use App\Models\Izin;
use App\Models\Presensi;
use App\Support\ArsipFoto;
use App\Support\Skema;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

// Digunakan untuk mengarsipkan (menghapus berkas) foto presensi dan bukti izin yang sudah melewati masa simpan secara terjadwal, sambil mempertahankan seluruh data rekap.
// Yang dihapus hanya berkas gambar: kolom path dikosongkan dan tanggal arsip dicatat agar tampilan menunjukkan "Sudah diarsipkan"; status, jam, hasil wajah, liveness, phash, dan hash berkas tetap tersimpan.
class BersihkanFoto extends Command
{
    // Menentukan nama perintah artisan beserta opsi --simulasi (hanya melaporkan), --paksa (jalan walau FOTO_ARSIP_AKTIF=false), dan --batas (jumlah berkas maksimal per jalan).
    protected $signature = 'presensi:bersihkan-foto
        {--simulasi : Hanya melaporkan berkas yang akan diarsipkan tanpa menghapus apa pun}
        {--paksa : Tetap menghapus walaupun FOTO_ARSIP_AKTIF belum diaktifkan (untuk jalan manual pertama)}
        {--batas= : Jumlah berkas maksimal yang diarsipkan dalam satu kali jalan (bawaan dari config/foto.php)}';

    protected $description = 'Mengarsipkan foto presensi dan bukti izin yang melewati masa simpan (berkas dihapus, data rekap tetap tersimpan)';

    // Digunakan untuk menjalankan proses pengarsipan ketika perintah artisan ini dieksekusi.
    public function handle(): int
    {
        $simulasi = (bool) $this->option('simulasi');

        // Menghentikan proses bila pembersihan otomatis belum diaktifkan, kecuali mode simulasi atau opsi --paksa dipakai.
        if (! $simulasi && ! $this->option('paksa') && ! config('foto.arsip_aktif')) {
            $this->warn('Pembersihan foto belum diaktifkan (FOTO_ARSIP_AKTIF=false). Jalankan dengan --simulasi untuk melihat rencananya, atau --paksa untuk jalan manual.');

            return self::SUCCESS;
        }

        // Memastikan migrasi kolom arsip sudah dijalankan agar tidak terjadi error "Unknown column".
        if (! Skema::punya('presensi', ['foto_masuk_diarsipkan_pada', 'foto_pulang_diarsipkan_pada']) || ! Skema::punya('izin', 'bukti_diarsipkan_pada')) {
            $this->error('Kolom arsip belum ada. Jalankan "php artisan migrate" terlebih dahulu.');

            return self::FAILURE;
        }

        // Menentukan batas jumlah berkas per jalan, masa simpan, dan tanggal batas untuk setiap jenis berkas.
        $batas = max(1, (int) ($this->option('batas') ?: config('foto.maks_berkas_per_jalan', 2000)));
        $retensi = ArsipFoto::retensi();
        $hariIni = Carbon::today();
        $batasNormal = $hariIni->copy()->subMonthsNoOverflow($retensi['normal']);
        $batasBertanda = $hariIni->copy()->subMonthsNoOverflow($retensi['bertanda']);
        $batasBukti = $hariIni->copy()->subMonthsNoOverflow($retensi['bukti']);

        $jumlah = 0;
        $byte = 0;
        $penuh = false;

        $this->info(($simulasi ? '[SIMULASI] ' : '') . "Masa simpan: foto biasa {$retensi['normal']} bulan, foto bertanda {$retensi['bertanda']} bulan, bukti {$retensi['bukti']} bulan.");

        // Memproses foto presensi: memilih baris yang melewati tanggal batas terlama lalu memeriksa tiap foto masuk dan pulang terhadap batasnya sendiri (foto bertanda lebih lama).
        $presensiTerpilih = Presensi::query()
            ->where(fn ($q) => $q->whereNotNull('foto_masuk')->orWhereNotNull('foto_pulang'))
            ->whereDate('tanggal', '<', $batasNormal->toDateString());

        $presensiTerpilih->chunkById(200, function ($daftar) use (&$jumlah, &$byte, &$penuh, $batas, $simulasi, $batasNormal, $batasBertanda) {
            foreach ($daftar as $presensi) {
                foreach (['masuk', 'pulang'] as $jenis) {
                    $path = $presensi->{'foto_' . $jenis};
                    if (! $path) {
                        continue;
                    }

                    // Memastikan foto sudah melewati batas yang sesuai: foto bertanda memakai batas yang lebih lama.
                    $batasFoto = ArsipFoto::bertanda($presensi, $jenis) ? $batasBertanda : $batasNormal;
                    if (! $presensi->tanggal->lt($batasFoto)) {
                        continue;
                    }

                    if ($jumlah >= $batas) {
                        $penuh = true;

                        return false;
                    }

                    // Menghapus berkas lalu mengosongkan path dan mencatat tanggal arsip, tanpa mengubah kolom updated_at baris presensi.
                    $byte += $this->hapusBerkas($path, $simulasi);
                    $jumlah++;
                    if (! $simulasi) {
                        DB::table('presensi')->where('id_presensi', $presensi->id_presensi)->update([
                            'foto_' . $jenis => null,
                            'foto_' . $jenis . '_diarsipkan_pada' => Carbon::now(),
                        ]);
                    }
                }
            }
        }, 'id_presensi');

        // Memproses bukti izin: hanya pengajuan yang sudah diputuskan (bukan Menunggu) dan periode berakhirnya melewati masa simpan bukti; nama file asli tetap disimpan.
        if (! $penuh) {
            Izin::query()
                ->whereNotNull('bukti')
                ->where('status', '!=', 'Menunggu')
                ->whereDate('tanggal_selesai', '<', $batasBukti->toDateString())
                ->chunkById(100, function ($daftar) use (&$jumlah, &$byte, &$penuh, $batas, $simulasi) {
                    foreach ($daftar as $izin) {
                        $berkas = $izin->daftarBukti();
                        if ($berkas === []) {
                            continue;
                        }

                        if ($jumlah + count($berkas) > $batas) {
                            $penuh = true;

                            return false;
                        }

                        foreach ($berkas as $bukti) {
                            $byte += $this->hapusBerkas($bukti['path'], $simulasi);
                            $jumlah++;
                        }

                        if (! $simulasi) {
                            DB::table('izin')->where('id_izin', $izin->id_izin)->update([
                                'bukti' => null,
                                'bukti_diarsipkan_pada' => Carbon::now(),
                            ]);
                        }
                    }
                }, 'id_izin');
        }

        $mb = round($byte / 1048576, 1);
        $this->info(($simulasi ? '[SIMULASI] Akan diarsipkan: ' : 'Diarsipkan: ') . "{$jumlah} berkas ({$mb} MB)." . ($penuh ? " Batas {$batas} berkas per jalan tercapai; sisanya diproses pada jalan berikutnya." : ''));

        // Mencatat hasil ke log dan ke cache untuk kartu informasi hanya pada jalan sungguhan.
        if (! $simulasi) {
            Log::info('Pembersihan foto selesai.', ['berkas' => $jumlah, 'mb' => $mb, 'batas_tercapai' => $penuh]);
            ArsipFoto::catat($jumlah, $byte);
        }

        return self::SUCCESS;
    }

    // Menghapus satu berkas foto dari storage privat (atau storage publik untuk data lama) dan mengembalikan ukurannya dalam byte; pada mode simulasi hanya menghitung ukuran. Berkas yang sudah tidak ada dianggap berukuran 0.
    private function hapusBerkas(string $path, bool $simulasi): int
    {
        foreach (['presensi_private', 'public'] as $disk) {
            $penyimpanan = Storage::disk($disk);
            if ($penyimpanan->exists($path)) {
                $ukuran = (int) $penyimpanan->size($path);
                if (! $simulasi) {
                    $penyimpanan->delete($path);
                }

                return $ukuran;
            }
        }

        return 0;
    }
}
