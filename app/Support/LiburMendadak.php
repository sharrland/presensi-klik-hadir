<?php

namespace App\Support;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// Digunakan untuk menyediakan logika bersama dalam menangani kondisi "Libur Mendadak", yaitu Hari Libur yang ditambahkan setelah pengajuan Cuti/Sakit/Izin sehari penuh sudah Disetujui, sehingga sebagian tanggal pada rentang pengajuan bertepatan dengan Hari Libur.
// Tanggal yang bertepatan tetap dihitung sebagai Hari Libur pada Rekap Presensi (bukan lagi Cuti/Sakit/Izin), sehingga jatah pengajuan tersebut berkurang sesuai jumlah tanggal yang bertepatan.
// Dipakai bersama oleh Rekap Presensi (kalender dan ringkasan jumlah), Detail Pengajuan Izin, dan Detail Riwayat Presensi agar ketiganya selalu konsisten.
// Pengajuan berdurasi "Jam" tidak termasuk aturan ini karena baris presensinya hanya berupa jaga-jaga sebagian hari, bukan pengganti hari kerja penuh.
class LiburMendadak
{
    // Menentukan apakah suatu pengajuan berpotensi terdampak Libur Mendadak, yaitu berjenis Izin/Sakit/Cuti, berdurasi "Hari", dan berstatus "Disetujui".
    // Pengajuan berdurasi "Jam" atau yang belum disetujui tidak membuat baris presensi untuk seluruh tanggalnya sehingga tidak relevan.
    public static function berpotensiTerdampak(Izin $izin): bool
    {
        return in_array($izin->jenis, ['Izin', 'Sakit', 'Cuti'], true)
            && $izin->durasi === 'Hari'
            && $izin->status === 'Disetujui';
    }

    // Mengambil daftar pengajuan Izin/Sakit/Cuti sehari penuh yang sudah Disetujui milik seorang karyawan, agar pencocokan tanggal presensi terhadap rentang pengajuan tidak memerlukan query berulang per tanggal atau per baris presensi (lihat overrideUntukTanggal()).
    public static function izinPenuhDisetujuiUntuk(Karyawan $karyawan): Collection
    {
        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
            ->where('durasi', 'Hari')
            ->where('status', 'Disetujui')
            ->get(['id_izin', 'jenis', 'tanggal_mulai', 'tanggal_selesai']);
    }

    // Mencari Hari Libur yang bertepatan dengan suatu tanggal presensi, hanya apabila tanggal tersebut termasuk dalam rentang salah satu pengajuan pada $izinPenuhDisetujui (hasil izinPenuhDisetujuiUntuk()); bernilai null apabila tanggal bukan bagian dari pengajuan sehari penuh mana pun atau bukan Hari Libur.
    public static function overrideUntukTanggal(Carbon $tanggal, Collection $izinPenuhDisetujui, Collection $daftarLibur): ?HariLibur
    {
        $termasukPengajuan = $izinPenuhDisetujui->contains(
            fn (Izin $i) => $tanggal->betweenIncluded($i->tanggal_mulai, $i->tanggal_selesai)
        );

        if (! $termasukPengajuan) {
            return null;
        }

        return HariLibur::cariCocokDenganTanggal($tanggal, $daftarLibur);
    }

    // Mengambil daftar tanggal dalam rentang satu pengajuan yang bertepatan dengan Hari Libur, masing-masing dipasangkan dengan data Hari Libur yang cocok; dipakai untuk menyusun kalimat informasi pada Detail Pengajuan Izin dan Detail Riwayat Presensi (lihat pesanUntuk()).
    public static function tanggalTerdampak(Izin $izin, Collection $daftarLibur): Collection
    {
        if (! self::berpotensiTerdampak($izin)) {
            return collect();
        }

        $tanggal = $izin->tanggal_mulai->copy();
        $selesai = $izin->tanggal_selesai->copy();
        $hasil = collect();

        while ($tanggal->lessThanOrEqualTo($selesai)) {
            $libur = HariLibur::cariCocokDenganTanggal($tanggal, $daftarLibur);
            if ($libur) {
                $hasil->push(['tanggal' => $tanggal->copy(), 'libur' => $libur]);
            }
            $tanggal->addDay();
        }

        return $hasil;
    }

    // Menyusun kalimat informasi "Libur Mendadak" untuk satu pengajuan, dikelompokkan per jenis libur (misalnya beberapa tanggal libur Nasional digabung menjadi satu kalimat, terpisah dari kalimat untuk jenis libur lain), beserta jumlah hari diajukan dan dihitung; bernilai null apabila tidak ada tanggal yang terdampak.
    // Contoh kalimat: "Tanggal 17 Agu 2026 bertepatan dengan libur Nasional, sehingga dari 3 hari pengajuan, hanya 2 hari yang dihitung sebagai Cuti."
    public static function pesanUntuk(Izin $izin, Collection $daftarLibur): ?array
    {
        $terdampak = self::tanggalTerdampak($izin, $daftarLibur);

        if ($terdampak->isEmpty()) {
            return null;
        }

        $jumlahDiajukan = $izin->tanggal_mulai->diffInDays($izin->tanggal_selesai) + 1;
        $jumlahDihitung = $jumlahDiajukan - $terdampak->count();

        $pesan = $terdampak
            ->groupBy(fn ($t) => $t['libur']->jenis_libur)
            ->map(function (Collection $grup) use ($izin, $jumlahDiajukan, $jumlahDihitung) {
                $daftarTanggal = $grup->pluck('tanggal')
                    ->map(fn (Carbon $t) => $t->translatedFormat('d M Y'))
                    ->implode(', ');
                $jenisLibur = $grup->first()['libur']->jenis_libur;

                return "Tanggal {$daftarTanggal} bertepatan dengan libur {$jenisLibur}, sehingga dari {$jumlahDiajukan} hari pengajuan, hanya {$jumlahDihitung} hari yang dihitung sebagai {$izin->jenis}.";
            })
            ->values()
            ->all();

        return [
            'pesan' => $pesan,
            'jumlah_diajukan' => $jumlahDiajukan,
            'jumlah_dihitung' => $jumlahDihitung,
        ];
    }
}