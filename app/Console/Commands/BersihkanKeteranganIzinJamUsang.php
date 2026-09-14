<?php

namespace App\Console\Commands;

use App\Models\Izin;
use App\Models\Presensi;
use Illuminate\Console\Command;

// Digunakan SEKALI SAJA (bukan terjadwal) untuk membersihkan kolom 'keterangan' pada baris presensi LAMA yang
// masih menyimpan kalimat statis peninggalan bug lama IzinController::tandaiPresensiJam() (sudah diperbaiki
// sebelumnya): dulu, kolom 'keterangan' langsung ditulis dengan kalimat izin saja (mis. "Izin mulai dari 18:30
// WIB sampai 19:15 WIB") SEBELUM karyawan presensi masuk, dan tidak pernah dibersihkan lagi begitu karyawan
// benar-benar presensi masuk/pulang - sehingga kalimat gabungan otomatis (mis. "Terlambat X menit.") tidak
// pernah tampil untuk baris-baris LAMA tsb, meski kode sekarang sudah diperbaiki untuk baris BARU.
class BersihkanKeteranganIzinJamUsang extends Command
{
    // Menyediakan opsi --dry-run untuk melihat dulu daftar baris yang akan dibersihkan, tanpa benar-benar mengubah data.
    protected $signature = 'presensi:bersihkan-keterangan-izin-jam-usang
        {--dry-run : Hanya menampilkan daftar baris yang akan dibersihkan, tanpa benar-benar mengubah data}';

    protected $description = 'Membersihkan kolom keterangan pada baris presensi lama yang masih menyimpan kalimat izin-jam statis peninggalan bug tandaiPresensiJam(), agar kalimat gabungan otomatis bisa tampil kembali';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        // Mengambil baris presensi yang SUDAH final (bukan lagi Izin/Sakit/Cuti mentah, artinya karyawan sudah
        // sempat presensi masuk/pulang) dan memiliki keterangan terisi - kandidat baris yang mungkin masih
        // menyimpan peninggalan bug lama.
        $kandidat = Presensi::whereNotIn('status', ['Izin', 'Sakit', 'Cuti'])
            ->whereNotNull('keterangan')
            ->get();

        $dibersihkan = 0;

        foreach ($kandidat as $presensi) {
            // Mencari pengajuan Izin/Sakit durasi "Jam" yang disetujui untuk tanggal presensi ini, sama seperti
            // yang dulu dipakai tandaiPresensiJam() saat menulis kalimat statis tsb.
            $izin = Izin::whereIn('jenis', ['Izin', 'Sakit'])
                ->where('durasi', 'Jam')
                ->where('id_karyawan', $presensi->id_karyawan)
                ->where('status', 'Disetujui')
                ->whereDate('tanggal_mulai', $presensi->tanggal)
                ->latest('id_izin')
                ->first();

            if (! $izin) {
                continue;
            }

            // Menyusun ulang PERSIS kalimat yang dulu ditulis tandaiPresensiJam() (lewat method keteranganIzinJam()
            // yang sudah dihapus dari kode) untuk pengajuan izin ini, dipakai sebagai "tanda tangan" bug lama.
            $rentang = $izin->rentangJam();
            $kalimatLama = $rentang
                ? "{$izin->jenis} mulai dari {$rentang['mulai']} WIB sampai {$rentang['selesai']} WIB"
                : "{$izin->jenis}: {$izin->alasan}";

            // Hanya membersihkan baris yang keterangannya PERSIS SAMA dengan tanda tangan bug lama tsb - baris
            // yang sudah pernah dikoreksi manual oleh admin (isinya pasti berbeda) TIDAK akan tersentuh sama sekali.
            if ($presensi->keterangan !== $kalimatLama) {
                continue;
            }

            $this->line("- Presensi #{$presensi->id_presensi} ({$presensi->tanggal->toDateString()}, karyawan #{$presensi->id_karyawan}, status {$presensi->status}): \"{$presensi->keterangan}\"");

            if (! $dryRun) {
                $presensi->update(['keterangan' => null]);
            }

            $dibersihkan++;
        }

        $pesanMode = $dryRun ? ' [Dry-run, tidak ada perubahan disimpan]' : '';
        $this->info("Selesai. {$dibersihkan} baris presensi ditemukan/dibersihkan.{$pesanMode}");

        return self::SUCCESS;
    }
}