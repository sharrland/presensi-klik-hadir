<?php

namespace App\Support;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// Menyediakan logika bersama untuk menangani kondisi "Libur Mendadak": Hari Libur yang ditambahkan
// SETELAH pengajuan Cuti/Sakit/Izin (durasi "Hari"/sehari penuh) sudah Disetujui, sehingga sebagian
// tanggal dalam rentang pengajuan tsb kini bertepatan dengan Hari Libur. Pada kondisi ini, tanggal
// yang bertepatan TETAP dihitung sebagai Hari Libur pada Rekap Presensi (bukan lagi Cuti/Sakit/
// Izin), sehingga jatah Cuti/Sakit/Izin karyawan untuk pengajuan tsb berkurang sesuai jumlah
// tanggal yang bertepatan. Dipakai bersama oleh Rekap Presensi (kalender & ringkasan jumlah),
// Detail Pengajuan Izin, dan Detail Riwayat Presensi agar seluruh halaman tsb selalu konsisten
// satu sama lain.
//
// Catatan: pengajuan berdurasi "Jam" (sebagian hari) TIDAK termasuk aturan ini - baris presensinya
// hanya berupa jaga-jaga sebagian hari, bukan penggantian hari kerja penuh, sehingga tidak relevan
// disandingkan dengan Hari Libur.
class LiburMendadak
{
    // Menentukan apakah suatu pengajuan berpotensi terdampak Libur Mendadak: harus berjenis
    // Izin/Sakit/Cuti, berdurasi "Hari" (sehari penuh, bukan "Jam"), dan berstatus "Disetujui" -
    // pengajuan berdurasi "Jam" atau yang belum disetujui tidak pernah membuat baris presensi untuk
    // seluruh tanggalnya sehingga tidak relevan dengan kondisi ini.
    public static function berpotensiTerdampak(Izin $izin): bool
    {
        return in_array($izin->jenis, ['Izin', 'Sakit', 'Cuti'], true)
            && $izin->durasi === 'Hari'
            && $izin->status === 'Disetujui';
    }

    // Mengambil daftar pengajuan Izin/Sakit/Cuti sehari penuh yang sudah Disetujui milik seorang
    // karyawan. Dipakai untuk mencocokkan tanggal presensi terhadap rentang pengajuannya tanpa perlu
    // query Izin berulang per tanggal/per baris presensi (lihat overrideUntukTanggal()).
    public static function izinPenuhDisetujuiUntuk(Karyawan $karyawan): Collection
    {
        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
            ->where('durasi', 'Hari')
            ->where('status', 'Disetujui')
            ->get(['id_izin', 'jenis', 'tanggal_mulai', 'tanggal_selesai']);
    }

    // Mencari Hari Libur yang bertepatan dengan suatu tanggal presensi, HANYA apabila tanggal tsb
    // termasuk dalam rentang salah satu pengajuan pada $izinPenuhDisetujui (hasil
    // izinPenuhDisetujuiUntuk()); mengembalikan null apabila tanggal ini bukan bagian dari pengajuan
    // Izin/Sakit/Cuti sehari penuh manapun, atau memang bukan Hari Libur sama sekali.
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

    // Mengambil daftar tanggal dalam rentang SATU pengajuan yang bertepatan dengan Hari Libur,
    // masing-masing dipasangkan dengan data Hari Libur yang cocok; dipakai untuk menyusun kalimat
    // informasi pada halaman Detail Pengajuan Izin dan Detail Riwayat Presensi (lihat pesanUntuk()).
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

    // Menentukan apakah satu tanggal tertentu (dalam rentang pengajuan $izin) termasuk yang
    // terdampak Libur Mendadak untuk pengajuan tsb.
    public static function tanggalIniTerdampak(Izin $izin, Carbon $tanggal, Collection $daftarLibur): bool
    {
        return self::tanggalTerdampak($izin, $daftarLibur)->contains(fn ($t) => $t['tanggal']->isSameDay($tanggal));
    }

    // Menyusun kalimat informasi "Libur Mendadak" untuk satu pengajuan, dikelompokkan per jenis
    // libur yang berbeda (mis. beberapa tanggal libur Nasional digabung jadi satu kalimat, terpisah
    // dari kalimat untuk libur Cuti Bersama), atau null apabila tidak ada tanggal yang terdampak
    // sama sekali. Contoh kalimat: "Tanggal 17 Agu 2026 bertepatan dengan libur Nasional, sehingga
    // dari 3 hari pengajuan, hanya 2 hari yang dihitung sebagai Cuti."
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