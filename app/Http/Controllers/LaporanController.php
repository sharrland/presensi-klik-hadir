<?php

namespace App\Http\Controllers;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Shift;
use App\Services\PresensiService;
use App\Support\LiburMendadak;
use App\Support\SearchTerm;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Digunakan untuk mengelola halaman Laporan/Rekap Presensi dan Rekap Lembur, meliputi ringkasan per karyawan, detail kalender bulanan, cetak, dan ekspor Excel.
class LaporanController extends Controller
{
    // Menentukan nama bulan lengkap dalam Bahasa Indonesia untuk label periode.
    private const NAMA_BULAN_PANJANG = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    // Menentukan warna kelas Tailwind (untuk tampilan web) dan warna hex (untuk cetak/PDF) bagi setiap kode keterangan rekap presensi, agar tampil konsisten di seluruh halaman.
    private const WARNA = [
        'TepatWaktu' => ['kelas' => 'bg-[#e8f5e9] text-[#2e7d32]', 'bg' => '#e8f5e9', 'text' => '#2e7d32'],
        'Terlambat' => ['kelas' => 'bg-[#fff8e1] text-[#ff8f00]', 'bg' => '#fff8e1', 'text' => '#ff8f00'],
        'Izin' => ['kelas' => 'bg-[#f3e5f5] text-[#7b1fa2]', 'bg' => '#f3e5f5', 'text' => '#7b1fa2'],
        'Sakit' => ['kelas' => 'bg-[#e1f5fe] text-[#0277bd]', 'bg' => '#e1f5fe', 'text' => '#0277bd'],
        'Alpha' => ['kelas' => 'bg-[#ffebee] text-[#c62828]', 'bg' => '#ffebee', 'text' => '#c62828'],
        'Cuti' => ['kelas' => 'bg-[#e8eaf6] text-[#3949ab]', 'bg' => '#e8eaf6', 'text' => '#3949ab'],
        'Libur' => ['kelas' => 'bg-[#eceff1] text-[#455a64]', 'bg' => '#eceff1', 'text' => '#455a64'],
        'TidakMasuk' => ['kelas' => 'bg-[#fbe9e7] text-[#bf360c]', 'bg' => '#fbe9e7', 'text' => '#bf360c'],
        'TidakPulang' => ['kelas' => 'bg-[#fbe9e7] text-[#bf360c]', 'bg' => '#fbe9e7', 'text' => '#bf360c'],
        'Kosong' => ['kelas' => 'bg-surface-container-lowest text-on-surface-variant/30', 'bg' => '#fafafa', 'text' => '#bdbdbd'],
    ];

    // Digunakan untuk menyuntikkan PresensiService, dipakai menghitung status presensi efektif secara konsisten dengan halaman lain.
    public function __construct(private PresensiService $presensiService)
    {
    }

    // Menyusun daftar kode, label, dan warna keterangan rekap presensi, dipakai bersama oleh tampilan web maupun cetak agar selalu konsisten.
    public static function keteranganKode(): array
    {
        $daftar = [
            ['kode' => 'v', 'label' => 'Tepat Waktu', 'warna' => 'TepatWaktu'],
            ['kode' => 'TL', 'label' => 'Terlambat', 'warna' => 'Terlambat'],
            ['kode' => 'I', 'label' => 'Izin', 'warna' => 'Izin'],
            ['kode' => 'S', 'label' => 'Sakit', 'warna' => 'Sakit'],
            ['kode' => 'A', 'label' => 'Tidak Presensi', 'warna' => 'Alpha'],
            ['kode' => 'C', 'label' => 'Cuti', 'warna' => 'Cuti'],
            ['kode' => null, 'label' => 'Libur', 'warna' => 'Libur'],
            ['kode' => 'TM', 'label' => 'Tidak Presensi Masuk', 'warna' => 'TidakMasuk'],
            ['kode' => 'TP', 'label' => 'Tidak Presensi Pulang', 'warna' => 'TidakPulang'],
        ];

        return array_map(fn ($k) => [...$k, ...self::WARNA[$k['warna']]], $daftar);
    }

    // Mengamankan nilai sel sebelum ditulis ke berkas ekspor (Excel), dengan menambahkan tanda kutip apabila nilai diawali karakter formula (=, +, -, @) ATAU karakter tab/carriage-return (keduanya juga bisa ditafsirkan Excel sebagai awalan formula pada sejumlah versi/parser), untuk mencegah celah formula injection saat dibuka di Excel/Sheets.
    private static function amankanSel(mixed $nilai): mixed
    {
        return is_string($nilai) && preg_match('/^[=+\-@\t\r]/', $nilai) ? "'" . $nilai : $nilai;
    }

    // Menampilkan label keterangan untuk satu kode presensi harian, diambil dari daftar keteranganKode() agar konsisten dengan legenda cetak/web.
    private static function labelKode(?string $kode): string
    {
        // Menangani kondisi kode null, yang berarti Libur.
        if ($kode === null) {
            return 'Libur';
        }

        // Menangani kondisi kode "-", yang berarti hari kerja tanpa catatan presensi sama sekali.
        if ($kode === '-') {
            return '-';
        }

        static $peta = null;
        $peta ??= collect(self::keteranganKode())->filter(fn ($k) => $k['kode'] !== null)->pluck('label', 'kode');

        return $peta->get($kode, '-');
    }

    // Menampilkan halaman Rekap Presensi: satu baris per karyawan berisi jumlah presensi per status pada periode terpilih, dengan dukungan pencarian dan pagination.
    public function rekap(Request $request): View
    {
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanRekapDipilih($request);
        $q = trim((string) $request->input('q', ''));

        $rekap = $this->paginateRingkasan($this->ringkasanKaryawan($tahun, $bulan, $q), $request);

        return view('laporan.rekap-presensi', [
            'rekap' => $rekap,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'tahunTersedia' => $tahunTersedia,
            'namaBulan' => $this->namaPeriode($tahun, $bulan),
            'q' => $q,
        ]);
    }

    // Menampilkan halaman versi cetak dari Rekap Presensi untuk periode terpilih.
    public function rekapPrint(Request $request): View
    {
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanRekapDipilih($request);
        $q = trim((string) $request->input('q', ''));

        // Seluruh karyawan sesuai filter (pencarian, bulan, tahun) yang sama dengan tabel di halaman Rekap Presensi, tanpa paginasi.
        return view('laporan.rekap-presensi-print', [
            'rekap' => $this->ringkasanKaryawan($tahun, $bulan, $q),
            'judulPeriode' => $this->namaPeriode($tahun, $bulan),
            'q' => $q,
        ]);
    }

    // Menyediakan unduhan Rekap Presensi dalam format Excel (.xlsx) untuk periode dan kata kunci pencarian
    // yang SEDANG terpilih pada halaman (filter bulan/tahun/pencarian ikut menentukan data yang diunduh).
    public function rekapExport(Request $request): StreamedResponse
    {
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanRekapDipilih($request);
        $q = trim((string) $request->input('q', ''));
        $karyawan = $this->ringkasanKaryawan($tahun, $bulan, $q);

        $filename = 'rekap-presensi_' . ($tahun ?? 'semua-tahun') . ($bulan ? sprintf('-%02d', $bulan) : '') . '.xlsx';

        // Menulis data ringkasan Rekap Presensi ke satu sheet Excel, dengan nilai teks diamankan dari celah formula injection.
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Presensi');
        $sheet->fromArray(['Nama Karyawan', 'Jabatan', 'Jumlah Hadir', 'Jumlah Terlambat', 'Jumlah Izin', 'Jumlah Sakit', 'Jumlah Cuti', 'Jumlah Tidak Presensi'], null, 'A1');
        $baris = 2;
        foreach ($karyawan as $k) {
            $sheet->fromArray([
                self::amankanSel($k->user->nama ?? 'Karyawan Dihapus'),
                self::amankanSel($k->jabatan->nama_jabatan ?? '-'),
                $k->jumlah_hadir, $k->jumlah_terlambat, $k->jumlah_izin, $k->jumlah_sakit, $k->jumlah_cuti, $k->jumlah_alpha,
            ], null, "A{$baris}");
            $baris++;
        }
        $sheet->getStyle('A1:H1')->getFont()->setBold(true);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // Menampilkan label periode terpilih untuk ditampilkan di judul halaman, cetak, dan nama file ekspor, mencakup seluruh kombinasi bulan/tahun yang dipilih maupun "semua".
    private function namaPeriode(?int $tahun, ?int $bulan): string
    {
        return match (true) {
            $bulan && $tahun => Carbon::create($tahun, $bulan, 1)->translatedFormat('F Y'),
            $bulan && ! $tahun => self::NAMA_BULAN_PANJANG[$bulan] . ' (Semua Tahun)',
            ! $bulan && $tahun => 'Semua Bulan ' . $tahun,
            default => 'Semua Bulan & Tahun',
        };
    }

    // Menampilkan halaman Detail Rekap Presensi satu karyawan, berisi kalender presensi bulanan dan rekap lembur sesuai jenis rekap yang dipilih.
    public function rekapDetail(Karyawan $karyawan, Request $request): View
    {
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanDipilih($request);
        $jenisRekap = $this->jenisRekapDipilih($request);
        $karyawan->load(['user', 'jabatan', 'shift']);

        [$sortLembur, $dirLembur] = $this->sortLemburDipilih($request);
        $lemburSemua = $this->urutkanLemburData($this->rekapLemburKaryawan($karyawan, $tahun, $bulan), $sortLembur, $dirLembur);

        $riwayatSemua = $this->riwayatTerurut($karyawan, $tahun, $bulan, $request);

        return view('laporan.rekap-presensi-detail', [
            'karyawan' => $karyawan,
            'bulanData' => $this->hitungBulanKaryawan($karyawan, $tahun, $bulan, $tahunTersedia),
            'lemburData' => $this->paginateKoleksi($lemburSemua, $request, 'page_lembur', 5),
            'riwayatData' => $this->paginateKoleksi($riwayatSemua, $request, 'page_riwayat', 5),
            'tahun' => $tahun,
            'bulan' => $bulan,
            'jenisRekap' => $jenisRekap,
            'tahunTersedia' => $tahunTersedia,
            'namaBulanTerpilih' => $bulan ? self::NAMA_BULAN_PANJANG[$bulan] : 'Semua Bulan',
            'namaPeriode' => $this->namaPeriode($tahun, $bulan),
            'keteranganKode' => self::keteranganKode(),
        ]);
    }

    // Menampilkan halaman versi cetak dari Detail Rekap Presensi satu karyawan.
    public function rekapDetailPrint(Karyawan $karyawan, Request $request): View
    {
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanDipilih($request);
        $jenisRekap = $this->jenisRekapDipilih($request);
        $karyawan->load(['user', 'jabatan', 'shift']);

        return view('laporan.rekap-presensi-detail-print', [
            'karyawan' => $karyawan,
            'bulanData' => $this->hitungBulanKaryawan($karyawan, $tahun, $bulan, $tahunTersedia),
            // Data Riwayat Presensi untuk PDF memakai pipeline pengurutan yang SAMA dengan tabel di halaman web
            // (default terlama -> terbaru), sehingga isi dan nomor urut keduanya selalu sama.
            'riwayatData' => $this->riwayatTerurut($karyawan, $tahun, $bulan, $request),
            // Lembur memakai pengurutan yang sama dengan tabel Rekap Lembur di halaman detail (sort_lembur/dir_lembur).
            'lemburData' => $this->urutkanLemburData($this->rekapLemburKaryawan($karyawan, $tahun, $bulan), ...$this->sortLemburDipilih($request)),
            'tahun' => $tahun,
            'jenisRekap' => $jenisRekap,
            'judulPeriode' => $this->namaPeriode($tahun, $bulan),
            'keteranganKode' => self::keteranganKode(),
        ]);
    }

    // Menyediakan unduhan Detail Rekap Presensi satu karyawan dalam format Excel (.xlsx), sesuai jenis rekap
    // dan filter bulan/tahun yang SEDANG terpilih pada halaman: jenis rekap tunggal (Presensi Bulanan/Riwayat
    // Presensi/Lembur) diunduh sebagai satu sheet, sedangkan jenis rekap "Semua" diunduh sebagai satu berkas
    // berisi SATU SHEET TERPISAH untuk setiap jenis rekap.
    public function rekapDetailExport(Karyawan $karyawan, Request $request): StreamedResponse
    {
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanDipilih($request);
        $jenisRekap = $this->jenisRekapDipilih($request);
        $karyawan->load('user');

        // Menguraikan jenis rekap "Semua" menjadi daftar jenis-jenis penyusunnya; jenis rekap tunggal
        // (presensi/riwayat/lembur) tetap menjadi daftar berisi satu elemen.
        $jenisTerpilih = $jenisRekap === 'semua' ? ['presensi', 'riwayat', 'lembur'] : [$jenisRekap];

        $bulanData = in_array('presensi', $jenisTerpilih, true) ? collect($this->hitungBulanKaryawan($karyawan, $tahun, $bulan, $tahunTersedia)) : collect();
        $riwayatData = in_array('riwayat', $jenisTerpilih, true) ? $this->rekapRiwayatKaryawan($karyawan, $tahun, $bulan) : collect();
        $lemburData = in_array('lembur', $jenisTerpilih, true) ? $this->rekapLemburKaryawan($karyawan, $tahun, $bulan) : collect();

        $namaFile = 'rekap-presensi_' . str_replace(' ', '-', strtolower($karyawan->user->nama ?? 'karyawan')) . '_' . ($tahun ?? 'semua-tahun') . ($bulan ? sprintf('-%02d', $bulan) : '');

        return $this->unduhXlsxRekapDetail($namaFile, $jenisTerpilih, $bulanData, $riwayatData, $lemburData);
    }

    // Menyediakan unduhan Excel (.xlsx) Detail Rekap Presensi: hanya membuat sheet untuk jenis rekap yang ada
    // di $jenisTerpilih (satu sheet untuk jenis rekap tunggal, TIGA SHEET TERPISAH - Rekap Bulanan, Riwayat
    // Presensi, Rekap Lembur - untuk jenis rekap "Semua"), sehingga baik satu jenis maupun "Semua" sama-sama
    // diunduh sebagai berkas Excel.
    private function unduhXlsxRekapDetail(string $namaFile, array $jenisTerpilih, Collection $bulanData, Collection $riwayatData, Collection $lemburData): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheetDibuat = 0;

        // Menyusun sheet Rekap Presensi Bulanan apabila jenis ini termasuk yang dipilih.
        if (in_array('presensi', $jenisTerpilih, true)) {
            $sheetBulanan = $sheetDibuat === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $sheetBulanan->setTitle('Rekap Bulanan');
            $sheetBulanan->fromArray(['Tahun', 'Bulan', 'Tanggal', 'Kode Presensi', 'Keterangan'], null, 'A1');
            $baris = 2;
            foreach ($bulanData as $blok) {
                for ($d = 1; $d <= $blok['jumlah_hari']; $d++) {
                    $kode = $blok['hari'][$d]['kode'];
                    $sheetBulanan->fromArray([$blok['tahun'], self::amankanSel($blok['label']), $d, self::amankanSel($kode ?? ''), self::amankanSel(self::labelKode($kode))], null, "A{$baris}");
                    $baris++;
                }
            }
            $sheetBulanan->getStyle('A1:E1')->getFont()->setBold(true);
            $sheetDibuat++;
        }

        // Menyusun sheet Riwayat Presensi apabila jenis ini termasuk yang dipilih (foto tidak disertakan
        // karena berupa berkas gambar, hanya sumber foto dan koordinat lokasi masuk/pulang sebagai teks).
        if (in_array('riwayat', $jenisTerpilih, true)) {
            $sheetRiwayat = $sheetDibuat === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $sheetRiwayat->setTitle('Riwayat Presensi');
            $sheetRiwayat->fromArray(['No', 'Tanggal', 'Shift', 'Jam Masuk', 'Sumber Foto Masuk', 'Latitude Masuk', 'Longitude Masuk', 'Jam Keluar', 'Sumber Foto Keluar', 'Latitude Keluar', 'Longitude Keluar', 'Status Presensi', 'Keterangan Presensi'], null, 'A1');
            $baris = 2;
            foreach ($riwayatData as $i => $row) {
                $sheetRiwayat->fromArray([
                    $i + 1,
                    $row['tanggal']->translatedFormat('d M Y'),
                    self::amankanSel($row['shift_waktu']),
                    $row['jam_masuk']?->format('H:i') ?? '-',
                    $row['sumber_foto_masuk'],
                    $row['latitude_masuk'],
                    $row['longitude_masuk'],
                    $row['jam_pulang']?->format('H:i') ?? '-',
                    $row['sumber_foto_pulang'],
                    $row['latitude_pulang'],
                    $row['longitude_pulang'],
                    self::amankanSel($row['status_label']),
                    self::amankanSel($row['keterangan']),
                ], null, "A{$baris}");
                $baris++;
            }
            foreach (range('A', 'M') as $kolom) {
                $sheetRiwayat->getColumnDimension($kolom)->setAutoSize(true);
            }
            $sheetRiwayat->getStyle('A1:M1')->getFont()->setBold(true);
            $sheetDibuat++;
        }

        // Menyusun sheet Rekap Lembur apabila jenis ini termasuk yang dipilih.
        if (in_array('lembur', $jenisTerpilih, true)) {
            $sheetLembur = $sheetDibuat === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $sheetLembur->setTitle('Rekap Lembur');
            $sheetLembur->fromArray(['No', 'Tanggal', 'Shift', 'Jam Masuk', 'Jam Pulang', 'Mulai Lembur', 'Selesai Lembur', 'Total Lembur', 'Alasan Lembur'], null, 'A1');
            $baris = 2;
            foreach ($lemburData as $i => $row) {
                $sheetLembur->fromArray([
                    $i + 1,
                    $row['tanggal']->translatedFormat('d M Y'),
                    self::amankanSel($row['shift']),
                    $row['jam_masuk']?->format('H:i') ?? '-',
                    $row['jam_pulang']?->format('H:i') ?? '-',
                    $row['mulai_lembur'] ?? '-',
                    $row['selesai_lembur'] ?? '-',
                    $row['total_jam_lembur'] ?? '-',
                    self::amankanSel($row['alasan_lembur'] ?? '-'),
                ], null, "A{$baris}");
                $baris++;
            }
            $sheetLembur->getStyle('A1:I1')->getFont()->setBold(true);
            $sheetDibuat++;
        }

        // Mengaktifkan kembali sheet pertama sebagai sheet yang tampil saat berkas dibuka.
        $spreadsheet->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, "{$namaFile}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // Menghitung ringkasan jumlah presensi per status (Hadir/Terlambat/Izin/Sakit/Cuti/Tidak Presensi) untuk setiap karyawan pada periode terpilih, dengan dukungan pencarian nama/jabatan; jumlah Tidak Presensi menggabungkan status Alpha murni dan presensi masuk tanpa presensi pulang setelah shift berakhir.
    private function ringkasanKaryawan(?int $tahun, ?int $bulan, string $q): Collection
    {
        $konstrain = fn ($query) => $query
            ->when($tahun, fn ($q2) => $q2->whereYear('tanggal', $tahun))
            ->when($bulan, fn ($q2) => $q2->whereMonth('tanggal', $bulan));

        $kolomUntukStatus = [
            'Hadir' => 'jumlah_hadir',
            'Terlambat' => 'jumlah_terlambat',
            'Izin' => 'jumlah_izin',
            'Sakit' => 'jumlah_sakit',
            'Cuti' => 'jumlah_cuti',
            'Alpha' => 'jumlah_alpha',
        ];

        // Mengambil data karyawan beserta relasi user, jabatan, dan presensi pada periode terpilih, disaring berdasarkan kata kunci pencarian nama atau jabatan jika diisi.
        // Kolom presensi yang dimuat dibatasi hanya yang benar-benar dipakai perhitungan status (bukan seluruh kolom
        // termasuk keterangan/foto/koordinat GPS yang tidak diperlukan di sini), mengurangi transfer data & memori
        // saat dataset presensi berjumlah besar (perbaikan performa, lihat temuan H9 pada laporan pengujian).
        return Karyawan::with(['user', 'jabatan'])
            ->with(['presensi' => fn ($q2) => $konstrain($q2)
                ->select(['id_presensi', 'id_karyawan', 'id_shift', 'tanggal', 'status', 'jam_masuk', 'jam_pulang', 'jadwal_pulang'])
                ->with('shift')])
            // Karakter wildcard LIKE ('%' dan '_') di-escape lebih dulu lewat SearchTerm::like() agar
            // diperlakukan sebagai karakter literal, bukan wildcard SQL (lihat Temuan #4 laporan pengujian).
            ->when($q !== '', fn ($qr) => $qr->where(fn ($q2) => $q2
                ->whereHas('user', fn ($q3) => $q3->where('nama', 'like', SearchTerm::like($q)))
                ->orWhereHas('jabatan', fn ($q3) => $q3->where('nama_jabatan', 'like', SearchTerm::like($q)))))
            ->get()
            ->each(function (Karyawan $k) use ($kolomUntukStatus) {
                $jumlah = ['jumlah_hadir' => 0, 'jumlah_terlambat' => 0, 'jumlah_izin' => 0, 'jumlah_sakit' => 0, 'jumlah_cuti' => 0, 'jumlah_alpha' => 0];

                // Mengambil pengajuan Izin/Sakit/Cuti sehari penuh yang disetujui dan daftar Hari Libur milik
                // karyawan ini SEKALI di luar perulangan tanggal, dipakai untuk mendeteksi kondisi "Libur
                // Mendadak" (lihat App\Support\LiburMendadak) tanpa perlu query berulang per baris presensi.
                $izinPenuhDisetujui = LiburMendadak::izinPenuhDisetujuiUntuk($k);
                $daftarLiburK = $this->daftarLibur($k);
                $tanggalIzinJam = $this->presensiService->tanggalIzinJamDisetujui($k);

                // Menghitung jumlah presensi per status efektif untuk karyawan ini, agar konsisten dengan Riwayat Presensi dan Rekap Detail.
                foreach ($k->presensi as $p) {
                    // Baris "jaga-jaga" Izin/Sakit berdurasi "Jam" TIDAK dihitung sebagai Izin/Sakit sehari penuh:
                    // dihitung mengikuti status presensi final (Tidak Presensi bila tidak presensi masuk sampai
                    // shift berakhir; tidak dihitung apa pun selama presensi belum berjalan/masih berjalan).
                    if ($this->presensiService->barisJagaJagaIzinJam($p, $tanggalIzinJam)) {
                        $bukanLibur = $p->jam_pulang !== null || ! $this->cariLibur($p->tanggal, $daftarLiburK);
                        if ($bukanLibur && $this->presensiService->statusFinalBarisJagaJaga($p, $k) === 'Alpha') {
                            $jumlah['jumlah_alpha']++;
                        }

                        continue;
                    }

                    $statusEfektif = $this->presensiService->statusTampilan($p)['status'];

                    // Menangani kondisi "Libur Mendadak": Izin/Sakit/Cuti sehari penuh yang sudah disetujui,
                    // namun tanggalnya kini bertepatan dengan Hari Libur yang ditambahkan setelah pengajuan
                    // disetujui - tanggal ini TIDAK dihitung sebagai Izin/Sakit/Cuti (jatahnya berkurang),
                    // konsisten dengan tampilan kalender pada hitungBulanKaryawan()/kodeHari().
                    if (in_array($statusEfektif, ['Izin', 'Sakit', 'Cuti'], true)
                        && LiburMendadak::overrideUntukTanggal($p->tanggal, $izinPenuhDisetujui, $daftarLiburK)) {
                        continue;
                    }

                    $kolom = $kolomUntukStatus[$statusEfektif] ?? null;

                    if ($kolom) {
                        $jumlah[$kolom]++;
                    }
                }

                foreach ($jumlah as $kolom => $nilai) {
                    $k->{$kolom} = $nilai;
                }

                // Menghapus data presensi mentah dari objek karyawan setelah selesai dihitung, agar tidak ikut terbawa ke tampilan atau ekspor.
                unset($k->presensi);
            })
            ->sortBy(fn (Karyawan $k) => $k->user->nama ?? '')
            ->values();
    }

    // Membagi koleksi ringkasan karyawan menjadi halaman-halaman menggunakan paginator manual, karena datanya sudah berupa Collection PHP hasil perhitungan, bukan query builder.
    private function paginateRingkasan(Collection $karyawan, Request $request): LengthAwarePaginator
    {
        return $this->paginateKoleksi($karyawan, $request, 'page', 10);
    }

    // Membagi koleksi apa pun (hasil perhitungan PHP, bukan query builder) menjadi halaman-halaman menggunakan paginator manual, dengan nama parameter query yang dapat ditentukan sendiri agar beberapa tabel berpaginasi di halaman yang sama tidak saling menimpa nomor halaman satu sama lain.
    private function paginateKoleksi(Collection $data, Request $request, string $pageName, int $perPage): LengthAwarePaginator
    {
        $page = max(1, (int) $request->input($pageName, 1));
        $items = $data->slice(($page - 1) * $perPage, $perPage)->values();

        return new LengthAwarePaginator(
            $items,
            $data->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->except($pageName), 'pageName' => $pageName]
        );
    }

    // Menentukan bulan yang dipilih untuk halaman ringkasan Rekap Presensi: bulan berjalan sebagai default apabila parameter tidak dikirim, atau null ("Semua Bulan") apabila dipilih eksplisit dari dropdown.
    private function bulanRekapDipilih(Request $request): ?int
    {
        // Menangani kondisi ketika parameter bulan tidak dikirim sama sekali, memakai bulan berjalan sebagai default.
        if (! $request->has('bulan')) {
            return now()->month;
        }

        $bulan = $request->input('bulan');
        // Menangani kondisi ketika "Semua Bulan" dipilih eksplisit dari dropdown.
        if ($bulan === '' || $bulan === 'semua') {
            return null;
        }

        $bulan = (int) $bulan;

        return ($bulan >= 1 && $bulan <= 12) ? $bulan : now()->month;
    }

    // Mengambil daftar tahun yang tersedia dari data presensi yang ada, atau tahun berjalan apabila belum ada data presensi sama sekali.
    private function tahunTersedia(): Collection
    {
        $tahun = Presensi::selectRaw('DISTINCT YEAR(tanggal) as tahun')->orderByDesc('tahun')->pluck('tahun');

        return $tahun->isEmpty() ? collect([(int) date('Y')]) : $tahun->map(fn ($t) => (int) $t);
    }

    // Menentukan tahun yang dipilih: tahun terbaru sebagai default apabila parameter tidak dikirim, atau null ("Semua Tahun") apabila dipilih eksplisit dari dropdown.
    private function tahunDipilih(Request $request, Collection $tersedia): ?int
    {
        // Menangani kondisi ketika parameter tahun tidak dikirim sama sekali, memakai tahun terbaru sebagai default.
        if (! $request->has('tahun')) {
            return $tersedia->first();
        }

        $tahun = $request->input('tahun');
        // Menangani kondisi ketika "Semua Tahun" dipilih eksplisit dari dropdown.
        if ($tahun === '' || $tahun === 'semua') {
            return null;
        }

        $tahun = (int) $tahun;

        return $tersedia->contains($tahun) ? $tahun : $tersedia->first();
    }

    // Menentukan bulan yang dipilih pada halaman Detail Rekap Presensi, bernilai null untuk "Semua Bulan" (default tampilan satu tahun penuh).
    private function bulanDipilih(Request $request): ?int
    {
        $bulan = $request->input('bulan');

        // Menangani kondisi ketika filter bulan tidak diisi atau memilih "Semua Bulan".
        if ($bulan === null || $bulan === '' || $bulan === 'semua') {
            return null;
        }

        $bulan = (int) $bulan;

        return ($bulan >= 1 && $bulan <= 12) ? $bulan : null;
    }

    // Menentukan jenis kartu yang ditampilkan pada halaman Detail Rekap Presensi: 'presensi' (kalender bulanan saja), 'riwayat' (tabel riwayat presensi harian saja), 'lembur' (rekap lembur saja), atau 'semua' (kalender bulanan + lembur, default).
    private function jenisRekapDipilih(Request $request): string
    {
        $jenis = $request->input('jenis_rekap', 'semua');

        return in_array($jenis, ['presensi', 'riwayat', 'lembur', 'semua'], true) ? $jenis : 'semua';
    }

    // Menentukan daftar kolom yang diizinkan untuk pengurutan tabel Rekap Lembur, beserta arah default menaik.
    private const SORT_LEMBUR_VALID = ['tanggal', 'jam_masuk', 'jam_pulang', 'shift', 'mulai_lembur', 'selesai_lembur', 'total_jam_lembur', 'alasan_lembur'];

    // Menentukan daftar kolom yang diizinkan untuk pengurutan tabel Riwayat Presensi, beserta arah default menaik.
    private const SORT_RIWAYAT_VALID = ['tanggal', 'shift', 'jam_masuk', 'jam_pulang', 'status'];

    // Menentukan kolom dan arah pengurutan tabel Rekap Lembur dari parameter query terpisah (sort_lembur/dir_lembur), agar tidak saling menimpa dengan filter Jenis Rekap/Bulan/Tahun.
    private function sortLemburDipilih(Request $request): array
    {
        $sort = in_array($request->input('sort_lembur'), self::SORT_LEMBUR_VALID, true)
            ? $request->input('sort_lembur')
            : 'tanggal';
        $dir = $request->input('dir_lembur') === 'desc' ? 'desc' : 'asc';

        return [$sort, $dir];
    }

    // Mengurutkan ulang data Rekap Lembur (Collection hasil gabungan Izin dan Presensi) berdasarkan kolom yang dipilih, dengan baris tanpa nilai pada kolom tsb selalu ditempatkan di akhir apa pun arah pengurutannya.
    private function urutkanLemburData(Collection $data, string $sort, string $dir): Collection
    {
        // Menentukan nilai pembanding untuk pengurutan berdasarkan kolom sort yang dipilih; kolom durasi diurutkan lewat nilai menit mentahnya agar perbandingan angka tetap akurat.
        $ambilNilai = match ($sort) {
            'shift' => fn (array $r) => mb_strtolower($r['shift']),
            'jam_masuk' => fn (array $r) => $r['jam_masuk']?->timestamp,
            'jam_pulang' => fn (array $r) => $r['jam_pulang']?->timestamp,
            'total_jam_kerja' => fn (array $r) => $r['total_jam_kerja_menit'],
            'mulai_lembur' => fn (array $r) => $r['mulai_lembur'],
            'selesai_lembur' => fn (array $r) => $r['selesai_lembur'],
            'total_jam_lembur' => fn (array $r) => $r['total_jam_lembur_menit'],
            'alasan_lembur' => fn (array $r) => $r['alasan_lembur'] ? mb_strtolower($r['alasan_lembur']) : null,
            default => fn (array $r) => $r['tanggal']->timestamp,
        };

        // Memisahkan baris yang memiliki nilai pada kolom sort dari baris yang tidak memiliki nilai, agar baris kosong selalu ditempatkan di akhir.
        [$berisi, $kosong] = $data->partition(fn (array $r) => $ambilNilai($r) !== null);

        $berisi = $dir === 'desc' ? $berisi->sortByDesc($ambilNilai) : $berisi->sortBy($ambilNilai);

        return $berisi->values()->concat($kosong)->values();
    }

    // Menyusun data Riwayat Presensi satu karyawan yang sudah terurut sesuai pilihan pengurutan pada request (default: tanggal terlama -> terbaru). Dipakai bersama oleh tampilan web dan PDF agar isi serta nomor urut kedua tabel selalu identik.
    private function riwayatTerurut(Karyawan $karyawan, ?int $tahun, ?int $bulan, Request $request): Collection
    {
        [$sortRiwayat, $dirRiwayat] = $this->sortRiwayatDipilih($request);

        return $this->urutkanRiwayatData($this->rekapRiwayatKaryawan($karyawan, $tahun, $bulan), $sortRiwayat, $dirRiwayat);
    }

    // Menentukan kolom dan arah pengurutan tabel Riwayat Presensi dari parameter query terpisah (sort_riwayat/dir_riwayat), agar tidak saling menimpa dengan filter Jenis Rekap/Bulan/Tahun maupun pengurutan tabel Rekap Lembur.
    private function sortRiwayatDipilih(Request $request): array
    {
        $sort = in_array($request->input('sort_riwayat'), self::SORT_RIWAYAT_VALID, true)
            ? $request->input('sort_riwayat')
            : 'tanggal';
        $dir = $request->input('dir_riwayat') === 'desc' ? 'desc' : 'asc';

        return [$sort, $dir];
    }

    // Mengurutkan ulang data Riwayat Presensi berdasarkan kolom yang dipilih, dengan baris tanpa nilai pada kolom tsb selalu ditempatkan di akhir apa pun arah pengurutannya.
    private function urutkanRiwayatData(Collection $data, string $sort, string $dir): Collection
    {
        // Mengurutkan awal berdasarkan id_presensi (menaik) agar baris dengan nilai pembanding sama (mis. tanggal sama) selalu berurutan konsisten.
        $data = $data->sortBy(fn (array $r) => $r['presensi']->id_presensi)->values();

        $ambilNilai = match ($sort) {
            'shift' => fn (array $r) => mb_strtolower($r['shift_label']),
            'jam_masuk' => fn (array $r) => $r['jam_masuk']?->timestamp,
            'jam_pulang' => fn (array $r) => $r['jam_pulang']?->timestamp,
            'status' => fn (array $r) => mb_strtolower($r['status_label']),
            default => fn (array $r) => $r['tanggal']->timestamp,
        };

        [$berisi, $kosong] = $data->partition(fn (array $r) => $ambilNilai($r) !== null);

        $berisi = $dir === 'desc' ? $berisi->sortByDesc($ambilNilai) : $berisi->sortBy($ambilNilai);

        return $berisi->values()->concat($kosong)->values();
    }

    // Menyusun label shift dengan format "nama shift (jam masuk-jam pulang)", atau "-" bila shift tidak tersedia.
    private function labelShiftDenganJam(?Shift $shift): string
    {
        if (! $shift) {
            return '-';
        }

        return $shift->nama_shift . ' (' . Carbon::parse($shift->jam_masuk)->format('H:i') . '-' . Carbon::parse($shift->jam_pulang)->format('H:i') . ')';
    }

    // Menghitung data Rekap Lembur satu karyawan: setiap baris berasal dari pengajuan Lembur yang sudah Disetujui, dipasangkan dengan data Presensi pada tanggal yang sama untuk menghitung total jam kerja dan total jam lembur.
    private function rekapLemburKaryawan(Karyawan $karyawan, ?int $tahun, ?int $bulan): Collection
    {
        // Mengambil seluruh pengajuan Lembur yang sudah Disetujui milik karyawan ini pada periode terpilih, beserta relasi shift.
        $lembur = Izin::with('shift')
            ->where('id_karyawan', $karyawan->id_karyawan)
            ->where('jenis', 'Lembur')
            ->where('status', 'Disetujui')
            ->when($tahun, fn ($q) => $q->whereYear('tanggal_mulai', $tahun))
            ->when($bulan, fn ($q) => $q->whereMonth('tanggal_mulai', $bulan))
            ->orderBy('tanggal_mulai')
            ->get();

        // Memastikan ada data pengajuan lembur sebelum melanjutkan proses pengambilan data presensi terkait.
        if ($lembur->isEmpty()) {
            return collect();
        }

        // Mengambil data presensi karyawan pada tanggal-tanggal yang sesuai dengan tanggal lembur, untuk dipasangkan dengan data lembur.
        $presensiByTanggal = Presensi::with('shift')
            ->where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('tanggal', $lembur->pluck('tanggal_mulai')->map->toDateString())
            ->get()
            ->keyBy(fn (Presensi $p) => $p->tanggal->toDateString());

        // Menyusun data gabungan lembur dan presensi per tanggal, termasuk menghitung total jam kerja dan total jam lembur.
        return $lembur->map(function (Izin $l) use ($presensiByTanggal) {
            $presensi = $presensiByTanggal->get($l->tanggal_mulai->toDateString());
            $rentang = $l->rentangLembur();

            $mulaiLembur = $rentang ? Carbon::createFromFormat('H:i', $rentang['mulai']) : null;
            $selesaiLembur = $rentang ? Carbon::createFromFormat('H:i', $rentang['selesai']) : null;
            // Menangani kondisi lembur lintas tengah malam, dengan menggeser waktu selesai ke hari berikutnya.
            if ($mulaiLembur && $selesaiLembur && $selesaiLembur->lessThanOrEqualTo($mulaiLembur)) {
                $selesaiLembur->addDay();
            }

            return [
                'tanggal' => $l->tanggal_mulai,
                // Menampilkan shift dengan format "nama shift (jam masuk-jam pulang shift)", memakai shift pada pengajuan lembur
                // dan fallback ke shift pada presensi tanggal tsb.
                'shift' => $this->labelShiftDenganJam($l->shift ?? $presensi?->shift),
                'jam_masuk' => $presensi?->jam_masuk,
                'jam_pulang' => $presensi?->jam_pulang,
                'total_jam_kerja' => $this->formatDurasiJam($presensi?->jam_masuk, $presensi?->jam_pulang),
                'total_jam_kerja_menit' => $presensi?->jam_masuk && $presensi?->jam_pulang ? $presensi->jam_masuk->diffInMinutes($presensi->jam_pulang) : null,
                'mulai_lembur' => $rentang['mulai'] ?? null,
                'selesai_lembur' => $rentang['selesai'] ?? null,
                'total_jam_lembur' => $this->formatDurasiJam($mulaiLembur, $selesaiLembur),
                'total_jam_lembur_menit' => $mulaiLembur && $selesaiLembur ? $mulaiLembur->diffInMinutes($selesaiLembur) : null,
                'alasan_lembur' => $l->alasan,
            ];
        });
    }

    // Menghitung dan memformat durasi antara dua waktu menjadi teks "Xj Ym"; mengembalikan null apabila salah satu waktu belum tersedia.
    private function formatDurasiJam(?Carbon $mulai, ?Carbon $selesai): ?string
    {
        // Memastikan kedua waktu (mulai dan selesai) tersedia sebelum durasi dihitung.
        if (! $mulai || ! $selesai) {
            return null;
        }

        $menit = $mulai->diffInMinutes($selesai);
        $jam = intdiv($menit, 60);
        $sisaMenit = $menit % 60;

        return sprintf('%dj %02dm', $jam, $sisaMenit);
    }

    // Menyusun data tabel Riwayat Presensi satu karyawan pada periode terpilih: satu baris per data Presensi
    // yang benar-benar tercatat (Hadir/Terlambat/Alpha/Izin/Sakit/Cuti), berisi jam masuk/pulang beserta bukti
    // foto, sumber foto, dan lokasi tercatatnya, serta status presensi final yang dihitung dengan kodeHari() -
    // rumus yang SAMA dengan yang dipakai kalender Rekap Presensi Bulanan, agar kedua tampilan selalu konsisten.
    private function rekapRiwayatKaryawan(Karyawan $karyawan, ?int $tahun, ?int $bulan): Collection
    {
        $daftarLibur = $this->daftarLibur($karyawan);
        $izinPenuhDisetujui = LiburMendadak::izinPenuhDisetujuiUntuk($karyawan);
        $tanggalIzinJam = $this->presensiService->tanggalIzinJamDisetujui($karyawan);

        $presensi = Presensi::with('shift')
            ->where('id_karyawan', $karyawan->id_karyawan)
            ->when($tahun, fn ($q) => $q->whereYear('tanggal', $tahun))
            ->when($bulan, fn ($q) => $q->whereMonth('tanggal', $bulan))
            ->orderByDesc('tanggal')
            ->orderByDesc('id_presensi')
            ->get();

        // Mengambil pengajuan Izin/Sakit/Cuti sehari penuh yang sudah Disetujui, dipakai untuk menampilkan baris
        // "Pengajuan" (bukti dan alasan) pada tanggal-tanggal yang berstatus Izin/Sakit/Cuti.
        $pengajuanHari = Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
            ->where('durasi', 'Hari')
            ->where('status', 'Disetujui')
            ->get();
        $jenisPengajuanPerKode = ['I' => 'Izin', 'S' => 'Sakit', 'C' => 'Cuti'];

        return $presensi->map(function (Presensi $p) use ($karyawan, $daftarLibur, $izinPenuhDisetujui, $tanggalIzinJam, $pengajuanHari, $jenisPengajuanPerKode) {
            $kodeInfo = $this->kodeHari($p, $karyawan, $p->tanggal, $daftarLibur, $izinPenuhDisetujui, $tanggalIzinJam);

            // Menentukan apakah baris ini ditampilkan sebagai "Pengajuan" (Izin/Sakit/Cuti sehari penuh) alih-alih
            // sepasang baris Presensi Masuk/Pulang, beserta pengajuan yang melatarinya (untuk bukti dan alasan).
            $jenisPengajuan = $jenisPengajuanPerKode[$kodeInfo['kode'] ?? ''] ?? null;
            $izinTerkait = $jenisPengajuan
                ? $pengajuanHari->first(fn (Izin $i) => $i->jenis === $jenisPengajuan
                    && $p->tanggal->betweenIncluded($i->tanggal_mulai->copy()->startOfDay(), $i->tanggal_selesai->copy()->endOfDay()))
                : null;
            $shift = $p->shift ?? $karyawan->shift;
            $statusLabel = $kodeInfo['tooltip'] ?? self::labelKode($kodeInfo['kode']);

            return [
                'presensi' => $p,
                'tanggal' => $p->tanggal,
                // Hanya menampilkan nama shift (tanpa jam shift) agar konsisten dengan kolom Shift pada
                // halaman Riwayat Presensi (Presensi > Riwayat Presensi) yang juga hanya menampilkan nama shift.
                'shift_label' => $shift?->nama_shift ?? '-',
                // Nama shift beserta waktu shift (jam masuk-jam pulang), khusus dipakai kolom Shift pada ekspor Excel Riwayat Presensi.
                'shift_waktu' => $shift ? $shift->nama_shift . ' (' . Carbon::parse($shift->jam_masuk)->format('H:i') . '-' . Carbon::parse($shift->jam_pulang)->format('H:i') . ')' : '-',
                'jam_masuk' => $p->jam_masuk,
                'jam_pulang' => $p->jam_pulang,
                'sumber_foto_masuk' => $this->sumberFotoLabel($p->sumber_foto_masuk),
                'latitude_masuk' => $p->latitude_masuk ?: '-',
                'longitude_masuk' => $p->longitude_masuk ?: '-',
                'sumber_foto_pulang' => $this->sumberFotoLabel($p->sumber_foto_pulang),
                'latitude_pulang' => $p->latitude_pulang ?: '-',
                'longitude_pulang' => $p->longitude_pulang ?: '-',
                'status_kode' => $kodeInfo['kode'],
                'status_label' => $statusLabel,
                'status_kelas' => $kodeInfo['kelas'],
                'status_bg' => $kodeInfo['bg'] ?? null,
                'status_text' => $kodeInfo['text'] ?? null,
                'keterangan' => $jenisPengajuan && $izinTerkait?->alasan
                    ? $izinTerkait->alasan
                    : ($p->keterangan ?: $this->keteranganRingkasRiwayat($kodeInfo, $p)),
                'tipe' => $jenisPengajuan ? 'pengajuan' : 'presensi',
                'jenis_pengajuan' => $jenisPengajuan,
                'bukti' => $izinTerkait?->daftarBukti() ?? [],
                'izin' => $izinTerkait,
                // Nama shift dan jam shift dipisah agar tabel Riwayat Presensi (web & PDF) bisa menampilkannya
                // dua baris: "nama shift" lalu "(jam shift)" sesuai format tabel yang diminta.
                'shift_jam' => $shift ? '(' . Carbon::parse($shift->jam_masuk)->format('H:i') . '-' . Carbon::parse($shift->jam_pulang)->format('H:i') . ')' : '',
                // Status & keterangan final dipecah per sisi (masuk/pulang) karena tabel Riwayat Presensi
                // menampilkan dua baris (MASUK dan PULANG) untuk setiap tanggal.
                'sisi' => $this->statusPerSisi($kodeInfo, $p),
            ];
        });
    }

    // Memecah status presensi final (hasil kodeHari()) menjadi status untuk baris MASUK dan baris PULANG pada tabel
    // Riwayat Presensi, sehingga kedua baris tetap konsisten dengan kalender Rekap Presensi Bulanan:
    // - Izin/Sakit/Cuti/Libur berlaku untuk seluruh hari, jadi kedua baris menampilkan status yang sama.
    // - Tepat Waktu/Terlambat/Tidak Presensi Masuk/Tidak Presensi Pulang/Tidak Presensi dipisah menjadi
    //   status sisi masuk dan sisi pulang. Keterangan manual hasil Koreksi Presensi (jika ada) tampil di kedua baris.
    private function statusPerSisi(array $kodeInfo, Presensi $p): array
    {
        $kode = $kodeInfo['kode'];
        $manual = $p->keterangan ?: null;
        $sisi = fn (string $warna, string $label, string $keterangan) => [
            'label' => $label,
            'kelas' => self::WARNA[$warna]['kelas'],
            'bg' => self::WARNA[$warna]['bg'],
            'text' => self::WARNA[$warna]['text'],
            'keterangan' => $manual ?: $keterangan,
        ];

        // Menangani kondisi status yang berlaku untuk seluruh hari (Izin/Sakit/Cuti/Libur): kedua baris sama.
        if (! in_array($kode, ['v', 'TL', 'TP', 'TM', 'A'], true)) {
            $sama = [
                'label' => $kodeInfo['tooltip'] ?? self::labelKode($kode),
                'kelas' => $kodeInfo['kelas'],
                'bg' => $kodeInfo['bg'],
                'text' => $kodeInfo['text'],
                'keterangan' => $manual ?: $this->keteranganRingkasRiwayat($kodeInfo, $p),
            ];

            return ['masuk' => $sama, 'pulang' => $sama];
        }

        // Menentukan apakah presensi masuk tercatat terlambat (TP = masuk tercatat tetapi tidak presensi pulang, sehingga ketepatan masuknya dibaca dari kolom status).
        $terlambat = $kode === 'TL' || ($kode === 'TP' && $p->status === 'Terlambat');

        $masuk = match (true) {
            $kode === 'TM' => $sisi('TidakMasuk', 'Tidak Presensi Masuk', 'Tidak presensi masuk'),
            $kode === 'A' => $sisi('Alpha', 'Tidak Presensi', 'Tidak presensi'),
            $terlambat => $sisi('Terlambat', 'Terlambat', $p->menit_terlambat ? "Terlambat {$p->menit_terlambat} menit" : 'Terlambat'),
            default => $sisi('TepatWaktu', 'Tepat Waktu', 'Masuk tepat waktu'),
        };

        $pulang = match (true) {
            $kode === 'A' => $sisi('Alpha', 'Tidak Presensi', 'Tidak presensi'),
            $kode === 'TP' => $sisi('TidakPulang', 'Tidak Presensi Pulang', 'Tidak presensi pulang'),
            $p->jam_pulang === null => $sisi('Libur', 'Belum Pulang', 'Belum presensi pulang'),
            default => $sisi('TepatWaktu', 'Sudah Pulang', 'Presensi pulang tercatat'),
        };

        return ['masuk' => $masuk, 'pulang' => $pulang];
    }

    // Menyusun label sumber foto (Kamera/Galeri) untuk satu sisi presensi (masuk/pulang), dipakai kolom "Sumber Foto Masuk"/"Sumber Foto Keluar" pada tampilan web, PDF, dan ekspor Excel Riwayat Presensi.
    private function sumberFotoLabel(?string $sumber): string
    {
        return match ($sumber) {
            'galeri' => 'Galeri',
            'kamera' => 'Kamera',
            default => '-',
        };
    }

    // Menyusun kalimat "Keterangan" ringkas untuk satu baris Riwayat Presensi apabila baris ini belum pernah diisi keterangan manual (hasil Koreksi Presensi), berdasarkan kode status final hasil kodeHari().
    private function keteranganRingkasRiwayat(array $kodeInfo, Presensi $p): string
    {
        return match ($kodeInfo['kode']) {
            'v' => 'Tepat waktu',
            'TL' => $p->menit_terlambat ? "Terlambat {$p->menit_terlambat} menit" : 'Terlambat',
            'TM' => 'Tidak presensi masuk',
            'TP' => 'Tidak presensi pulang',
            'A' => 'Tidak presensi',
            'I' => 'Izin',
            'S' => 'Sakit',
            'C' => 'Cuti',
            null => $kodeInfo['tooltip'] ?? 'Libur',
            default => '-',
        };
    }

    // Menyusun data kalender presensi satu karyawan per blok bulan (dan per tahun apabila "Semua Tahun" dipilih), masing-masing blok berisi 31 sel hari agar seluruh blok tetap sejajar pada tabel yang sama.
    private function hitungBulanKaryawan(Karyawan $karyawan, ?int $tahun, ?int $bulan, Collection $tahunTersedia): array
    {
        $daftarTahun = $tahun ? [$tahun] : $tahunTersedia->sort()->values()->all();
        $daftarBulan = $bulan ? [$bulan] : range(1, 12);
        $daftarLibur = $this->daftarLibur($karyawan);
        // Mengambil pengajuan Izin/Sakit/Cuti sehari penuh yang disetujui milik karyawan ini SEKALI di luar
        // perulangan tanggal, dipakai kodeHari() untuk mendeteksi kondisi "Libur Mendadak" tanpa query berulang.
        $izinPenuhDisetujui = LiburMendadak::izinPenuhDisetujuiUntuk($karyawan);
        $tanggalIzinJam = $this->presensiService->tanggalIzinJamDisetujui($karyawan);
        $tampilkanTahunDiLabel = count($daftarTahun) > 1;
        $blok = [];

        // Memproses setiap kombinasi tahun dan bulan untuk menyusun satu blok kalender per bulan.
        foreach ($daftarTahun as $t) {
            foreach ($daftarBulan as $b) {
                $jumlahHariBulan = Carbon::create($t, $b, 1)->daysInMonth;

                // Mengambil data presensi karyawan pada bulan dan tahun ini, dikelompokkan berdasarkan tanggal.
                $presensiBulan = Presensi::where('id_karyawan', $karyawan->id_karyawan)
                    ->whereYear('tanggal', $t)
                    ->whereMonth('tanggal', $b)
                    ->get()
                    ->keyBy(fn (Presensi $p) => $p->tanggal->day);

                $hari = [];
                for ($d = 1; $d <= 31; $d++) {
                    // Menangani kondisi ketika tanggal melebihi jumlah hari dalam bulan tsb, diisi sel kosong abu-abu.
                    if ($d > $jumlahHariBulan) {
                        $hari[$d] = ['kode' => null, 'kelas' => 'bg-surface-container-lowest', 'bg' => '', 'text' => ''];
                        continue;
                    }
                    $tanggal = Carbon::create($t, $b, $d);
                    $hari[$d] = $this->kodeHari($presensiBulan->get($d), $karyawan, $tanggal, $daftarLibur, $izinPenuhDisetujui, $tanggalIzinJam);
                }

                $label = self::NAMA_BULAN_PANJANG[$b] . ($tampilkanTahunDiLabel ? ' ' . $t : '');

                $blok[] = ['bulan' => $b, 'tahun' => $t, 'label' => $label, 'jumlah_hari' => $jumlahHariBulan, 'hari' => $hari];
            }
        }

        return $blok;
    }

    // Mengambil daftar Hari Libur yang berlaku untuk karyawan ini, baik yang berlaku umum maupun khusus untuknya.
    // Hanya menyertakan data yang MASIH AKTIF (belum dihapus): sebuah Hari Libur hanya bisa dihapus selama belum
    // pernah terjadi sama sekali (lihat HariLibur::bisaDihapus()), sehingga begitu dihapus, Rekap Presensi harus
    // langsung berhenti menampilkan status Libur untuk tanggal-tanggalnya (rekap bersih, tanpa perlu
    // menyertakan data yang sudah dihapus di sini).
    private function daftarLibur(Karyawan $karyawan): Collection
    {
        return HariLibur::daftarUntuk($karyawan);
    }

    // Mencari data Hari Libur yang cocok dengan suatu tanggal bagi karyawan ini, berdasarkan pola Tanggal Tertentu maupun Hari Mingguan yang berlaku, atau null apabila bukan hari libur.
    private function cariLibur(Carbon $tanggal, Collection $daftarLibur): ?HariLibur
    {
        return HariLibur::cariCocokDenganTanggal($tanggal, $daftarLibur);
    }

    // Menentukan kode dan warna satu sel kalender (satu karyawan, satu tanggal): Izin/Sakit/Cuti diprioritaskan, data presensi nyata selalu diutamakan atas Hari Libur, dan sisanya ditentukan berdasarkan kelengkapan presensi masuk/pulang serta status keterlambatan.
    private function kodeHari(?Presensi $p, Karyawan $k, Carbon $tanggal, Collection $daftarLibur, Collection $izinPenuhDisetujui, array $tanggalIzinJam = []): array
    {
        // Menangani baris "jaga-jaga" Izin/Sakit berdurasi "Jam" (Sebagian Hari): ini BUKAN Izin/Sakit sehari penuh,
        // sehingga rekap mengikuti status presensi final karyawan - Tidak Presensi (A) bila tidak presensi masuk
        // sampai shift berakhir, Libur bila bertepatan dengan Hari Libur, atau kosong selama presensi belum
        // berjalan / masih berjalan sesuai shift. Karyawan yang sudah presensi masuk tidak lagi berstatus
        // Izin/Sakit (status berubah jadi Hadir/Terlambat) sehingga otomatis mengikuti cabang di bawah.
        if ($p && $this->presensiService->barisJagaJagaIzinJam($p, $tanggalIzinJam)) {
            if ($p->jam_pulang === null && ($libur = $this->cariLibur($tanggal, $daftarLibur))) {
                return ['kode' => null, ...self::WARNA['Libur'], 'tooltip' => "Libur {$libur->jenis_libur}"];
            }

            if ($this->presensiService->statusFinalBarisJagaJaga($p, $k) === 'Alpha') {
                return $p->jam_pulang !== null
                    ? ['kode' => 'TM', ...self::WARNA['TidakMasuk']]
                    : ['kode' => 'A', ...self::WARNA['Alpha']];
            }

            return ['kode' => '-', ...self::WARNA['Kosong']];
        }

        // Menangani kondisi ketika baris presensi berstatus Izin/Sakit/Cuti, kode dan warna mengikuti status tsb -
        // KECUALI apabila tanggal ini termasuk pengajuan Izin/Sakit/Cuti sehari penuh yang sudah Disetujui namun
        // kini bertepatan dengan Hari Libur yang ditambahkan SETELAH pengajuan tsb disetujui ("Libur Mendadak"):
        // tanggal ini tetap dihitung sebagai Libur, bukan Izin/Sakit/Cuti, sehingga jatah cuti/sakit/izin karyawan
        // untuk pengajuan tsb berkurang sesuai jumlah tanggal yang bertepatan (lihat App\Support\LiburMendadak,
        // konsisten dengan penghitungan jumlah pada ringkasanKaryawan(), dan dengan informasi tambahan yang
        // ditampilkan pada Detail Pengajuan Izin/Detail Riwayat Presensi).
        if ($p && in_array($p->status, ['Izin', 'Sakit', 'Cuti'], true)) {
            $liburMendadak = LiburMendadak::overrideUntukTanggal($tanggal, $izinPenuhDisetujui, $daftarLibur);

            if ($liburMendadak) {
                return ['kode' => null, ...self::WARNA['Libur'], 'tooltip' => "Libur {$liburMendadak->jenis_libur}"];
            }

            return match ($p->status) {
                'Izin' => ['kode' => 'I', ...self::WARNA['Izin']],
                'Sakit' => ['kode' => 'S', ...self::WARNA['Sakit']],
                'Cuti' => ['kode' => 'C', ...self::WARNA['Cuti']],
            };
        }

        // Menangani kondisi ketika tidak ada baris Presensi sama sekali pada tanggal ini: dianggap Libur apabila cocok dengan Hari Libur karyawan (beserta tooltip jenis liburnya), atau dianggap kosong (hari kerja tanpa catatan).
        if (! $p) {
            $libur = $this->cariLibur($tanggal, $daftarLibur);

            return $libur
                ? ['kode' => null, ...self::WARNA['Libur'], 'tooltip' => "Libur {$libur->jenis_libur}"]
                : ['kode' => '-', ...self::WARNA['Kosong']];
        }

        // Menangani kondisi ketika status Alpha dan tidak ada presensi masuk: ditandai sebagai Tidak Presensi Masuk
        // (TM) hanya apabila karyawan tetap sempat presensi pulang (mis. lupa presensi masuk namun presensi
        // pulang seperti biasa). Apabila presensi pulang juga tidak ada sama sekali, ini tergolong Tidak Presensi
        // (A) murni, bukan TM, karena tidak ada aktivitas presensi apa pun pada hari itu.
        if ($p->status === 'Alpha' && ! $p->jam_masuk) {
            return $p->jam_pulang
                ? ['kode' => 'TM', ...self::WARNA['TidakMasuk']]
                : ['kode' => 'A', ...self::WARNA['Alpha']];
        }

        // Menangani kondisi ketika sudah presensi masuk namun belum presensi pulang, ditandai Tidak Presensi Pulang hanya apabila shift hari itu sudah benar-benar berakhir.
        if ($p->jam_masuk && ! $p->jam_pulang) {
            $shift = $p->shift ?? $k->shift;
            $sudahBerakhir = ! $shift || $this->presensiService->jadwal($shift, $tanggal)['jam_pulang_target']->isPast();

            if ($sudahBerakhir) {
                return ['kode' => 'TP', ...self::WARNA['TidakPulang']];
            }
        }

        // Menangani kondisi status Terlambat, ditandai dengan kode TL.
        if ($p->status === 'Terlambat') {
            return ['kode' => 'TL', ...self::WARNA['Terlambat']];
        }

        // Menangani sisa kondisi status Alpha lainnya, ditandai dengan kode A.
        if ($p->status === 'Alpha') {
            return ['kode' => 'A', ...self::WARNA['Alpha']];
        }

        return ['kode' => 'v', ...self::WARNA['TepatWaktu']];
    }
}