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

// Digunakan untuk menyajikan laporan presensi, meliputi rekap presensi seluruh karyawan, rekap detail per karyawan (bulanan, riwayat, dan lembur), tampilan cetak, serta ekspor ke file Excel.
class LaporanController extends Controller
{
    // Menentukan nama bulan lengkap yang digunakan pada keterangan periode laporan.
    private const NAMA_BULAN_PANJANG = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    // Menentukan warna tampilan (kelas CSS dan kode warna) untuk setiap status presensi pada laporan.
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

    // Menyediakan layanan presensi untuk menentukan status presensi pada laporan.
    public function __construct(private PresensiService $presensiService)
    {
    }

    // Menyediakan daftar keterangan kode presensi beserta label dan warnanya untuk legenda laporan.
    public static function keteranganKode(): array
    {
        // Menentukan kode, label, dan jenis warna untuk setiap status presensi.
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

        // Menggabungkan setiap kode status dengan pengaturan warna yang sesuai.
        return array_map(fn ($k) => [...$k, ...self::WARNA[$k['warna']]], $daftar);
    }

    // Mengamankan nilai sel Excel yang diawali karakter rumus (=, +, -, @) agar tidak dieksekusi sebagai rumus.
    private static function amankanSel(mixed $nilai): mixed
    {
        return is_string($nilai) && preg_match('/^[=+\-@\t\r]/', $nilai) ? "'" . $nilai : $nilai;
    }

    // Menentukan label status berdasarkan kode presensi; kode kosong berarti Libur dan tanda strip berarti tidak ada data.
    private static function labelKode(?string $kode): string
    {
        if ($kode === null) {
            return 'Libur';
        }

        if ($kode === '-') {
            return '-';
        }

        // Menyimpan peta kode ke label secara statis agar tidak disusun ulang pada setiap pemanggilan.
        static $peta = null;
        $peta ??= collect(self::keteranganKode())->filter(fn ($k) => $k['kode'] !== null)->pluck('label', 'kode');

        return $peta->get($kode, '-');
    }

    // Menampilkan halaman rekap presensi seluruh karyawan dalam bentuk tabel berdasarkan tahun, bulan, dan kata kunci pencarian.
    public function rekap(Request $request): View
    {
        // Menentukan daftar tahun yang tersedia serta tahun, bulan, dan kata kunci pencarian yang dipilih.
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanRekapDipilih($request);
        $q = trim((string) $request->input('q', ''));

        // Menghitung ringkasan presensi setiap karyawan pada periode terpilih lalu membaginya per halaman.
        $rekap = $this->paginateRingkasan($this->ringkasanKaryawan($tahun, $bulan, $q), $request);

        // Menampilkan halaman rekap presensi beserta data ringkasan dan filter periode.
        return view('laporan.rekap-presensi', [
            'rekap' => $rekap,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'tahunTersedia' => $tahunTersedia,
            'namaBulan' => $this->namaPeriode($tahun, $bulan),
            'q' => $q,
        ]);
    }

    // Menampilkan halaman cetak rekap presensi seluruh karyawan tanpa pembagian halaman.
    public function rekapPrint(Request $request): View
    {
        // Menentukan tahun, bulan, dan kata kunci pencarian yang akan dicetak.
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanRekapDipilih($request);
        $q = trim((string) $request->input('q', ''));

        // Menampilkan halaman cetak beserta seluruh data ringkasan dan judul periode.
        return view('laporan.rekap-presensi-print', [
            'rekap' => $this->ringkasanKaryawan($tahun, $bulan, $q),
            'judulPeriode' => $this->namaPeriode($tahun, $bulan),
            'q' => $q,
        ]);
    }

    // Mengekspor rekap presensi seluruh karyawan ke file Excel (.xlsx) sesuai periode dan pencarian terpilih.
    public function rekapExport(Request $request): StreamedResponse
    {
        // Menentukan tahun, bulan, kata kunci pencarian, dan data ringkasan karyawan yang akan diekspor.
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanRekapDipilih($request);
        $q = trim((string) $request->input('q', ''));
        $karyawan = $this->ringkasanKaryawan($tahun, $bulan, $q);

        // Menentukan nama file ekspor berdasarkan tahun dan bulan terpilih.
        $filename = 'rekap-presensi_' . ($tahun ?? 'semua-tahun') . ($bulan ? sprintf('-%02d', $bulan) : '') . '.xlsx';

        // Menyusun lembar kerja Excel berisi judul kolom dan data ringkasan presensi setiap karyawan.
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Presensi');
        $sheet->fromArray(['Nama Karyawan', 'Jabatan', 'Jumlah Hadir', 'Jumlah Terlambat', 'Jumlah Izin', 'Jumlah Sakit', 'Jumlah Cuti', 'Jumlah Tidak Presensi'], null, 'A1');
        $baris = 2;
        // Menuliskan data setiap karyawan ke baris lembar kerja dengan mengamankan nilai teks dari karakter rumus.
        foreach ($karyawan as $k) {
            $sheet->fromArray([
                self::amankanSel($k->user->nama ?? 'Karyawan Dihapus'),
                self::amankanSel($k->jabatan->nama_jabatan ?? '-'),
                $k->jumlah_hadir, $k->jumlah_terlambat, $k->jumlah_izin, $k->jumlah_sakit, $k->jumlah_cuti, $k->jumlah_alpha,
            ], null, "A{$baris}");
            $baris++;
        }
        // Menebalkan baris judul kolom pada lembar kerja.
        $sheet->getStyle('A1:H1')->getFont()->setBold(true);

        // Mengirim file Excel sebagai unduhan secara streaming.
        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // Menentukan teks keterangan periode berdasarkan tahun dan bulan yang dipilih.
    private function namaPeriode(?int $tahun, ?int $bulan): string
    {
        return match (true) {
            $bulan && $tahun => Carbon::create($tahun, $bulan, 1)->translatedFormat('F Y'),
            $bulan && ! $tahun => self::NAMA_BULAN_PANJANG[$bulan] . ' (Semua Tahun)',
            ! $bulan && $tahun => 'Semua Bulan ' . $tahun,
            default => 'Semua Bulan & Tahun',
        };
    }

    // Menampilkan halaman rekap detail satu karyawan, meliputi rekap bulanan, riwayat presensi, dan rekap lembur.
    public function rekapDetail(Karyawan $karyawan, Request $request): View
    {
        // Menentukan tahun, bulan, dan jenis rekap yang dipilih, serta memuat data karyawan beserta user, jabatan, dan shift.
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanDipilih($request);
        $jenisRekap = $this->jenisRekapDipilih($request);
        $karyawan->load(['user', 'jabatan', 'shift']);

        // Menyiapkan data rekap lembur yang telah diurutkan sesuai pilihan pengguna.
        [$sortLembur, $dirLembur] = $this->sortLemburDipilih($request);
        $lemburSemua = $this->urutkanLemburData($this->rekapLemburKaryawan($karyawan, $tahun, $bulan), $sortLembur, $dirLembur);

        // Menyiapkan data riwayat presensi yang telah diurutkan sesuai pilihan pengguna.
        $riwayatSemua = $this->riwayatTerurut($karyawan, $tahun, $bulan, $request);

        // Menampilkan halaman rekap detail beserta data bulanan, lembur, dan riwayat yang dibagi per 5 data.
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

    // Menampilkan halaman cetak rekap detail satu karyawan tanpa pembagian halaman.
    public function rekapDetailPrint(Karyawan $karyawan, Request $request): View
    {
        // Menentukan tahun, bulan, dan jenis rekap yang dipilih, serta memuat data karyawan beserta user, jabatan, dan shift.
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanDipilih($request);
        $jenisRekap = $this->jenisRekapDipilih($request);
        $karyawan->load(['user', 'jabatan', 'shift']);

        // Menampilkan halaman cetak beserta seluruh data bulanan, riwayat, dan lembur sesuai pengurutan.
        return view('laporan.rekap-presensi-detail-print', [
            'karyawan' => $karyawan,
            'bulanData' => $this->hitungBulanKaryawan($karyawan, $tahun, $bulan, $tahunTersedia),
            'riwayatData' => $this->riwayatTerurut($karyawan, $tahun, $bulan, $request),
            'lemburData' => $this->urutkanLemburData($this->rekapLemburKaryawan($karyawan, $tahun, $bulan), ...$this->sortLemburDipilih($request)),
            'tahun' => $tahun,
            'jenisRekap' => $jenisRekap,
            'judulPeriode' => $this->namaPeriode($tahun, $bulan),
            'keteranganKode' => self::keteranganKode(),
        ]);
    }

    // Mengekspor rekap detail satu karyawan ke file Excel (.xlsx) sesuai jenis rekap yang dipilih.
    public function rekapDetailExport(Karyawan $karyawan, Request $request): StreamedResponse
    {
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanDipilih($request);
        $jenisRekap = $this->jenisRekapDipilih($request);
        $karyawan->load('user');

        // Menentukan jenis rekap yang akan diekspor: seluruhnya atau salah satu jenis saja.
        $jenisTerpilih = $jenisRekap === 'semua' ? ['presensi', 'riwayat', 'lembur'] : [$jenisRekap];

        // Mengambil data bulanan, riwayat, dan lembur hanya untuk jenis rekap yang dipilih.
        $bulanData = in_array('presensi', $jenisTerpilih, true) ? collect($this->hitungBulanKaryawan($karyawan, $tahun, $bulan, $tahunTersedia)) : collect();
        $riwayatData = in_array('riwayat', $jenisTerpilih, true) ? $this->rekapRiwayatKaryawan($karyawan, $tahun, $bulan) : collect();
        $lemburData = in_array('lembur', $jenisTerpilih, true) ? $this->rekapLemburKaryawan($karyawan, $tahun, $bulan) : collect();

        // Menentukan nama file ekspor berdasarkan nama karyawan, tahun, dan bulan terpilih.
        $namaFile = 'rekap-presensi_' . str_replace(' ', '-', strtolower($karyawan->user->nama ?? 'karyawan')) . '_' . ($tahun ?? 'semua-tahun') . ($bulan ? sprintf('-%02d', $bulan) : '');

        // Menyusun dan mengirim file Excel rekap detail.
        return $this->unduhXlsxRekapDetail($namaFile, $jenisTerpilih, $bulanData, $riwayatData, $lemburData);
    }

    // Menyusun file Excel rekap detail dengan satu lembar kerja untuk setiap jenis rekap yang dipilih, lalu mengirimnya sebagai unduhan.
    private function unduhXlsxRekapDetail(string $namaFile, array $jenisTerpilih, Collection $bulanData, Collection $riwayatData, Collection $lemburData): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheetDibuat = 0;

        // Menyusun lembar Rekap Bulanan berisi kode presensi setiap tanggal beserta keterangannya.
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

        // Menyusun lembar Riwayat Presensi berisi jam, sumber foto, dan koordinat presensi masuk serta pulang beserta statusnya.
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
            // Menyesuaikan lebar kolom secara otomatis agar seluruh isi riwayat terbaca.
            foreach (range('A', 'M') as $kolom) {
                $sheetRiwayat->getColumnDimension($kolom)->setAutoSize(true);
            }
            $sheetRiwayat->getStyle('A1:M1')->getFont()->setBold(true);
            $sheetDibuat++;
        }

        // Menyusun lembar Rekap Lembur berisi jam lembur, total lembur, dan alasan lembur.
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

        // Mengaktifkan lembar kerja pertama sebagai tampilan awal saat file dibuka.
        $spreadsheet->setActiveSheetIndex(0);

        // Mengirim file Excel sebagai unduhan secara streaming.
        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, "{$namaFile}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // Menghitung ringkasan jumlah hadir, terlambat, izin, sakit, cuti, dan tidak presensi setiap karyawan pada periode dan pencarian terpilih.
    private function ringkasanKaryawan(?int $tahun, ?int $bulan, string $q): Collection
    {
        // Menyusun pembatas periode (tahun dan bulan) yang diterapkan pada data presensi.
        $konstrain = fn ($query) => $query
            ->when($tahun, fn ($q2) => $q2->whereYear('tanggal', $tahun))
            ->when($bulan, fn ($q2) => $q2->whereMonth('tanggal', $bulan));

        // Memetakan status presensi ke nama kolom penghitung pada ringkasan.
        $kolomUntukStatus = [
            'Hadir' => 'jumlah_hadir',
            'Terlambat' => 'jumlah_terlambat',
            'Izin' => 'jumlah_izin',
            'Sakit' => 'jumlah_sakit',
            'Cuti' => 'jumlah_cuti',
            'Alpha' => 'jumlah_alpha',
        ];

        // Mengambil data karyawan beserta user, jabatan, dan presensi pada periode terpilih.
        return Karyawan::with(['user', 'jabatan'])
            ->with(['presensi' => fn ($q2) => $konstrain($q2)
                ->select(['id_presensi', 'id_karyawan', 'id_shift', 'tanggal', 'status', 'jam_masuk', 'jam_pulang', 'jadwal_pulang'])
                ->with('shift')])
            // Menyediakan pencarian berdasarkan nama karyawan dan nama jabatan.
            ->when($q !== '', fn ($qr) => $qr->where(fn ($q2) => $q2
                ->whereHas('user', fn ($q3) => $q3->where('nama', 'like', SearchTerm::like($q)))
                ->orWhereHas('jabatan', fn ($q3) => $q3->where('nama_jabatan', 'like', SearchTerm::like($q)))))
            ->get()
            // Menghitung jumlah setiap status presensi untuk setiap karyawan.
            ->each(function (Karyawan $k) use ($kolomUntukStatus) {
                $jumlah = ['jumlah_hadir' => 0, 'jumlah_terlambat' => 0, 'jumlah_izin' => 0, 'jumlah_sakit' => 0, 'jumlah_cuti' => 0, 'jumlah_alpha' => 0];

                // Mengambil data izin penuh yang disetujui, hari libur, dan tanggal izin per jam milik karyawan sebagai dasar penentuan status.
                $izinPenuhDisetujui = LiburMendadak::izinPenuhDisetujuiUntuk($k);
                $daftarLiburK = $this->daftarLibur($k);
                $tanggalIzinJam = $this->presensiService->tanggalIzinJamDisetujui($k);

                // Menentukan status efektif setiap presensi lalu menambahkannya ke penghitung yang sesuai.
                foreach ($k->presensi as $p) {
                    // Menangani presensi sementara dari izin per jam: dihitung Alpha hanya apabila bukan hari libur dan status akhirnya Alpha.
                    if ($this->presensiService->barisJagaJagaIzinJam($p, $tanggalIzinJam)) {
                        $bukanLibur = $p->jam_pulang !== null || ! $this->cariLibur($p->tanggal, $daftarLiburK);
                        if ($bukanLibur && $this->presensiService->statusFinalBarisJagaJaga($p, $k) === 'Alpha') {
                            $jumlah['jumlah_alpha']++;
                        }

                        continue;
                    }

                    // Menentukan status efektif presensi dari layanan presensi.
                    $statusEfektif = $this->presensiService->statusTampilan($p)['status'];

                    // Melewati status izin, sakit, atau cuti yang tertimpa libur mendadak agar tidak dihitung pada rekap.
                    if (in_array($statusEfektif, ['Izin', 'Sakit', 'Cuti'], true)
                        && LiburMendadak::overrideUntukTanggal($p->tanggal, $izinPenuhDisetujui, $daftarLiburK)) {
                        continue;
                    }

                    // Menambahkan hitungan pada kolom sesuai status efektif.
                    $kolom = $kolomUntukStatus[$statusEfektif] ?? null;

                    if ($kolom) {
                        $jumlah[$kolom]++;
                    }
                }

                // Menyimpan hasil penghitungan ke dalam data karyawan dan membuang data presensi yang tidak lagi diperlukan.
                foreach ($jumlah as $kolom => $nilai) {
                    $k->{$kolom} = $nilai;
                }

                unset($k->presensi);
            })
            // Mengurutkan karyawan berdasarkan nama.
            ->sortBy(fn (Karyawan $k) => $k->user->nama ?? '')
            ->values();
    }

    // Membagi data ringkasan karyawan per 10 data untuk navigasi halaman.
    private function paginateRingkasan(Collection $karyawan, Request $request): LengthAwarePaginator
    {
        return $this->paginateKoleksi($karyawan, $request, 'page', 10);
    }

    // Membentuk navigasi halaman dari koleksi data secara manual sesuai nama halaman dan jumlah data per halaman.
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

    // Menentukan bulan yang dipilih pada rekap: bulan berjalan jika tidak dipilih, atau semua bulan jika diminta.
    private function bulanRekapDipilih(Request $request): ?int
    {
        if (! $request->has('bulan')) {
            return now()->month;
        }

        $bulan = $request->input('bulan');
        if ($bulan === '' || $bulan === 'semua') {
            return null;
        }

        $bulan = (int) $bulan;

        return ($bulan >= 1 && $bulan <= 12) ? $bulan : now()->month;
    }

    // Mengambil daftar tahun yang memiliki data presensi, atau tahun berjalan apabila belum ada data.
    private function tahunTersedia(): Collection
    {
        $tahun = Presensi::selectRaw('DISTINCT YEAR(tanggal) as tahun')->orderByDesc('tahun')->pluck('tahun');

        return $tahun->isEmpty() ? collect([(int) date('Y')]) : $tahun->map(fn ($t) => (int) $t);
    }

    // Menentukan tahun yang dipilih: tahun terbaru jika tidak dipilih, semua tahun jika diminta, dan tahun terbaru jika nilai tidak tersedia.
    private function tahunDipilih(Request $request, Collection $tersedia): ?int
    {
        if (! $request->has('tahun')) {
            return $tersedia->first();
        }

        $tahun = $request->input('tahun');
        if ($tahun === '' || $tahun === 'semua') {
            return null;
        }

        $tahun = (int) $tahun;

        return $tersedia->contains($tahun) ? $tahun : $tersedia->first();
    }

    // Menentukan bulan yang dipilih pada rekap detail; nilai kosong atau tidak valid berarti semua bulan.
    private function bulanDipilih(Request $request): ?int
    {
        $bulan = $request->input('bulan');

        if ($bulan === null || $bulan === '' || $bulan === 'semua') {
            return null;
        }

        $bulan = (int) $bulan;

        return ($bulan >= 1 && $bulan <= 12) ? $bulan : null;
    }

    // Menentukan jenis rekap yang dipilih (presensi, riwayat, lembur, atau semua) dengan nilai bawaan semua.
    private function jenisRekapDipilih(Request $request): string
    {
        $jenis = $request->input('jenis_rekap', 'semua');

        return in_array($jenis, ['presensi', 'riwayat', 'lembur', 'semua'], true) ? $jenis : 'semua';
    }

    // Menentukan kolom yang diizinkan sebagai dasar pengurutan rekap lembur.
    private const SORT_LEMBUR_VALID = ['tanggal', 'jam_masuk', 'jam_pulang', 'shift', 'mulai_lembur', 'selesai_lembur', 'total_jam_lembur', 'alasan_lembur'];

    // Menentukan kolom yang diizinkan sebagai dasar pengurutan riwayat presensi.
    private const SORT_RIWAYAT_VALID = ['tanggal', 'shift', 'jam_masuk', 'jam_pulang', 'status'];

    // Menentukan kolom dan arah pengurutan rekap lembur berdasarkan parameter permintaan.
    private function sortLemburDipilih(Request $request): array
    {
        $sort = in_array($request->input('sort_lembur'), self::SORT_LEMBUR_VALID, true)
            ? $request->input('sort_lembur')
            : 'tanggal';
        $dir = $request->input('dir_lembur') === 'desc' ? 'desc' : 'asc';

        return [$sort, $dir];
    }

    // Mengurutkan data rekap lembur berdasarkan kolom terpilih, dengan data kosong ditempatkan paling akhir.
    private function urutkanLemburData(Collection $data, string $sort, string $dir): Collection
    {
        // Menentukan nilai pembanding untuk setiap kolom pengurutan lembur.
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

        // Memisahkan data berisi dan data kosong agar data kosong selalu berada di bagian akhir.
        [$berisi, $kosong] = $data->partition(fn (array $r) => $ambilNilai($r) !== null);

        $berisi = $dir === 'desc' ? $berisi->sortByDesc($ambilNilai) : $berisi->sortBy($ambilNilai);

        return $berisi->values()->concat($kosong)->values();
    }

    // Mengambil riwayat presensi karyawan yang telah diurutkan sesuai pilihan pengguna.
    private function riwayatTerurut(Karyawan $karyawan, ?int $tahun, ?int $bulan, Request $request): Collection
    {
        [$sortRiwayat, $dirRiwayat] = $this->sortRiwayatDipilih($request);

        return $this->urutkanRiwayatData($this->rekapRiwayatKaryawan($karyawan, $tahun, $bulan), $sortRiwayat, $dirRiwayat);
    }

    // Menentukan kolom dan arah pengurutan riwayat presensi berdasarkan parameter permintaan.
    private function sortRiwayatDipilih(Request $request): array
    {
        $sort = in_array($request->input('sort_riwayat'), self::SORT_RIWAYAT_VALID, true)
            ? $request->input('sort_riwayat')
            : 'tanggal';
        $dir = $request->input('dir_riwayat') === 'desc' ? 'desc' : 'asc';

        return [$sort, $dir];
    }

    // Mengurutkan data riwayat presensi berdasarkan kolom terpilih, dengan data kosong ditempatkan paling akhir.
    private function urutkanRiwayatData(Collection $data, string $sort, string $dir): Collection
    {
        // Mengurutkan data berdasarkan ID presensi terlebih dahulu agar urutan lanjutan konsisten.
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

    // Menyusun label shift berisi nama shift beserta jam masuk dan jam pulang.
    private function labelShiftDenganJam(?Shift $shift): string
    {
        if (! $shift) {
            return '-';
        }

        return $shift->nama_shift . ' (' . Carbon::parse($shift->jam_masuk)->format('H:i') . '-' . Carbon::parse($shift->jam_pulang)->format('H:i') . ')';
    }

    // Menyusun data rekap lembur disetujui milik karyawan pada periode terpilih beserta jam presensi dan total jam lembur.
    private function rekapLemburKaryawan(Karyawan $karyawan, ?int $tahun, ?int $bulan): Collection
    {
        // Mengambil pengajuan lembur yang disetujui pada periode terpilih.
        $lembur = Izin::with('shift')
            ->where('id_karyawan', $karyawan->id_karyawan)
            ->where('jenis', 'Lembur')
            ->where('status', 'Disetujui')
            ->when($tahun, fn ($q) => $q->whereYear('tanggal_mulai', $tahun))
            ->when($bulan, fn ($q) => $q->whereMonth('tanggal_mulai', $bulan))
            ->orderBy('tanggal_mulai')
            ->get();

        // Menangani kondisi ketika tidak ada data lembur dengan mengembalikan koleksi kosong.
        if ($lembur->isEmpty()) {
            return collect();
        }

        // Mengambil data presensi pada tanggal lembur sebagai pembanding jam masuk dan jam pulang.
        $presensiByTanggal = Presensi::with('shift')
            ->where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('tanggal', $lembur->pluck('tanggal_mulai')->map->toDateString())
            ->get()
            ->keyBy(fn (Presensi $p) => $p->tanggal->toDateString());

        // Menyusun data setiap lembur, termasuk rentang jam lembur yang melewati tengah malam.
        return $lembur->map(function (Izin $l) use ($presensiByTanggal) {
            $presensi = $presensiByTanggal->get($l->tanggal_mulai->toDateString());
            $rentang = $l->rentangLembur();

            $mulaiLembur = $rentang ? Carbon::createFromFormat('H:i', $rentang['mulai']) : null;
            $selesaiLembur = $rentang ? Carbon::createFromFormat('H:i', $rentang['selesai']) : null;
            if ($mulaiLembur && $selesaiLembur && $selesaiLembur->lessThanOrEqualTo($mulaiLembur)) {
                $selesaiLembur->addDay();
            }

            // Mengembalikan data tanggal, shift, jam presensi, total jam kerja, jam lembur, total jam lembur, dan alasan.
            return [
                'tanggal' => $l->tanggal_mulai,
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

    // Menghitung selisih dua waktu dalam format jam dan menit (misalnya 2j 30m).
    private function formatDurasiJam(?Carbon $mulai, ?Carbon $selesai): ?string
    {
        if (! $mulai || ! $selesai) {
            return null;
        }

        $menit = $mulai->diffInMinutes($selesai);
        $jam = intdiv($menit, 60);
        $sisaMenit = $menit % 60;

        return sprintf('%dj %02dm', $jam, $sisaMenit);
    }

    // Menyusun data riwayat presensi karyawan pada periode terpilih beserta status, keterangan, dan informasi foto serta lokasi.
    private function rekapRiwayatKaryawan(Karyawan $karyawan, ?int $tahun, ?int $bulan): Collection
    {
        // Mengambil data hari libur, izin penuh yang disetujui, dan tanggal izin per jam milik karyawan.
        $daftarLibur = $this->daftarLibur($karyawan);
        $izinPenuhDisetujui = LiburMendadak::izinPenuhDisetujuiUntuk($karyawan);
        $tanggalIzinJam = $this->presensiService->tanggalIzinJamDisetujui($karyawan);

        // Mengambil data presensi karyawan pada periode terpilih beserta shift.
        $presensi = Presensi::with('shift')
            ->where('id_karyawan', $karyawan->id_karyawan)
            ->when($tahun, fn ($q) => $q->whereYear('tanggal', $tahun))
            ->when($bulan, fn ($q) => $q->whereMonth('tanggal', $bulan))
            ->orderByDesc('tanggal')
            ->orderByDesc('id_presensi')
            ->get();

        // Mengambil pengajuan izin, sakit, dan cuti harian yang disetujui untuk melengkapi keterangan dan bukti pada riwayat.
        $pengajuanHari = Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
            ->where('durasi', 'Hari')
            ->where('status', 'Disetujui')
            ->get();
        $jenisPengajuanPerKode = ['I' => 'Izin', 'S' => 'Sakit', 'C' => 'Cuti'];

        // Menyusun data setiap baris riwayat presensi beserta kode status, keterangan, bukti pengajuan, dan status masuk serta pulang.
        return $presensi->map(function (Presensi $p) use ($karyawan, $daftarLibur, $izinPenuhDisetujui, $tanggalIzinJam, $pengajuanHari, $jenisPengajuanPerKode) {
            // Menentukan kode status hari tersebut berdasarkan data presensi, hari libur, dan pengajuan.
            $kodeInfo = $this->kodeHari($p, $karyawan, $p->tanggal, $daftarLibur, $izinPenuhDisetujui, $tanggalIzinJam);

            // Mencocokkan kode izin, sakit, atau cuti dengan pengajuan yang berlaku pada tanggal presensi.
            $jenisPengajuan = $jenisPengajuanPerKode[$kodeInfo['kode'] ?? ''] ?? null;
            $izinTerkait = $jenisPengajuan
                ? $pengajuanHari->first(fn (Izin $i) => $i->jenis === $jenisPengajuan
                    && $p->tanggal->betweenIncluded($i->tanggal_mulai->copy()->startOfDay(), $i->tanggal_selesai->copy()->endOfDay()))
                : null;
            $shift = $p->shift ?? $karyawan->shift;
            $statusLabel = $kodeInfo['tooltip'] ?? self::labelKode($kodeInfo['kode']);

            // Mengembalikan data riwayat presensi lengkap beserta informasi shift, jam, sumber foto, koordinat, status, dan keterangan.
            return [
                'presensi' => $p,
                'tanggal' => $p->tanggal,
                'shift_label' => $shift?->nama_shift ?? '-',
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
                    : ($p->keterangan ?: $this->keteranganPresensiDetail($p, $karyawan, $kodeInfo, $tanggalIzinJam) ?: $this->keteranganRingkasRiwayat($kodeInfo, $p)),
                'tipe' => $jenisPengajuan ? 'pengajuan' : 'presensi',
                'jenis_pengajuan' => $jenisPengajuan,
                'bukti' => $izinTerkait?->daftarBukti() ?? [],
                'izin' => $izinTerkait,
                'shift_jam' => $shift ? '(' . Carbon::parse($shift->jam_masuk)->format('H:i') . '-' . Carbon::parse($shift->jam_pulang)->format('H:i') . ')' : '',
                'sisi' => $this->statusPerSisi($kodeInfo, $p),
            ];
        });
    }

    // Menentukan status, warna, dan keterangan secara terpisah untuk sisi presensi masuk dan presensi pulang.
    private function statusPerSisi(array $kodeInfo, Presensi $p): array
    {
        $kode = $kodeInfo['kode'];
        $manual = $p->keterangan ?: null;
        // Menyusun data tampilan satu sisi (masuk atau pulang) berdasarkan jenis warna, label, dan keterangan.
        $sisi = fn (string $warna, string $label, string $keterangan) => [
            'label' => $label,
            'kelas' => self::WARNA[$warna]['kelas'],
            'bg' => self::WARNA[$warna]['bg'],
            'text' => self::WARNA[$warna]['text'],
            'keterangan' => $manual ?: $keterangan,
        ];

        // Menggunakan status yang sama untuk sisi masuk dan pulang apabila kode bukan kode presensi hadir atau tidak presensi.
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

        // Menentukan apakah presensi masuk tergolong terlambat.
        $terlambat = $kode === 'TL' || ($kode === 'TP' && $p->status === 'Terlambat');

        // Menentukan status sisi masuk: tidak presensi masuk, tidak presensi, terlambat, atau tepat waktu.
        $masuk = match (true) {
            $kode === 'TM' => $sisi('TidakMasuk', 'Tidak Presensi Masuk', 'Tidak presensi masuk'),
            $kode === 'A' => $sisi('Alpha', 'Tidak Presensi', 'Tidak presensi'),
            $terlambat => $sisi('Terlambat', 'Terlambat', $p->menit_terlambat ? "Terlambat {$p->menit_terlambat} menit" : 'Terlambat'),
            default => $sisi('TepatWaktu', 'Tepat Waktu', 'Masuk tepat waktu'),
        };

        // Menentukan status sisi pulang: tidak presensi, tidak presensi pulang, belum pulang, atau sudah pulang.
        $pulang = match (true) {
            $kode === 'A' => $sisi('Alpha', 'Tidak Presensi', 'Tidak presensi'),
            $kode === 'TP' => $sisi('TidakPulang', 'Tidak Presensi Pulang', 'Tidak presensi pulang'),
            $p->jam_pulang === null => $sisi('Libur', 'Belum Pulang', 'Belum presensi pulang'),
            default => $sisi('TepatWaktu', 'Sudah Pulang', 'Presensi pulang tercatat'),
        };

        return ['masuk' => $masuk, 'pulang' => $pulang];
    }

    // Menentukan label sumber foto presensi (galeri atau kamera).
    private function sumberFotoLabel(?string $sumber): string
    {
        return match ($sumber) {
            'galeri' => 'Galeri',
            'kamera' => 'Kamera',
            default => '-',
        };
    }

    // Menyusun keterangan presensi yang sama dengan "Keterangan Presensi" pada Detail Riwayat Presensi, hanya untuk baris dengan kode presensi hadir atau tidak presensi; bernilai null untuk kode lainnya.
    private function keteranganPresensiDetail(Presensi $p, Karyawan $karyawan, array $kodeInfo, array $tanggalIzinJam): ?string
    {
        if (! in_array($kodeInfo['kode'], ['v', 'TL', 'TP', 'TM', 'A'], true)) {
            return null;
        }

        return $this->presensiService->keteranganPresensi($p, $karyawan, $tanggalIzinJam);
    }

    // Menentukan keterangan singkat riwayat presensi berdasarkan kode status.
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

    // Menyusun data kalender presensi bulanan karyawan berisi kode status untuk setiap tanggal pada tahun dan bulan terpilih.
    private function hitungBulanKaryawan(Karyawan $karyawan, ?int $tahun, ?int $bulan, Collection $tahunTersedia): array
    {
        // Menentukan daftar tahun dan bulan yang diproses serta data pendukung (hari libur, izin penuh, dan izin per jam).
        $daftarTahun = $tahun ? [$tahun] : $tahunTersedia->sort()->values()->all();
        $daftarBulan = $bulan ? [$bulan] : range(1, 12);
        $daftarLibur = $this->daftarLibur($karyawan);
        $izinPenuhDisetujui = LiburMendadak::izinPenuhDisetujuiUntuk($karyawan);
        $tanggalIzinJam = $this->presensiService->tanggalIzinJamDisetujui($karyawan);
        $tampilkanTahunDiLabel = count($daftarTahun) > 1;
        $blok = [];

        // Menyusun satu blok data untuk setiap kombinasi tahun dan bulan.
        foreach ($daftarTahun as $t) {
            foreach ($daftarBulan as $b) {
                $jumlahHariBulan = Carbon::create($t, $b, 1)->daysInMonth;

                // Mengambil data presensi karyawan pada bulan tersebut berdasarkan tanggal.
                $presensiBulan = Presensi::where('id_karyawan', $karyawan->id_karyawan)
                    ->whereYear('tanggal', $t)
                    ->whereMonth('tanggal', $b)
                    ->get()
                    ->keyBy(fn (Presensi $p) => $p->tanggal->day);

                // Menentukan kode status untuk setiap tanggal; tanggal di luar jumlah hari pada bulan tersebut dikosongkan.
                $hari = [];
                for ($d = 1; $d <= 31; $d++) {
                    if ($d > $jumlahHariBulan) {
                        $hari[$d] = ['kode' => null, 'kelas' => 'bg-surface-container-lowest', 'bg' => '', 'text' => ''];
                        continue;
                    }
                    $tanggal = Carbon::create($t, $b, $d);
                    $hari[$d] = $this->kodeHari($presensiBulan->get($d), $karyawan, $tanggal, $daftarLibur, $izinPenuhDisetujui, $tanggalIzinJam);
                }

                // Menyusun label bulan, dengan menambahkan tahun apabila rekap mencakup lebih dari satu tahun.
                $label = self::NAMA_BULAN_PANJANG[$b] . ($tampilkanTahunDiLabel ? ' ' . $t : '');

                $blok[] = ['bulan' => $b, 'tahun' => $t, 'label' => $label, 'jumlah_hari' => $jumlahHariBulan, 'hari' => $hari];
            }
        }

        return $blok;
    }

    // Mengambil daftar hari libur yang berlaku bagi karyawan.
    private function daftarLibur(Karyawan $karyawan): Collection
    {
        return HariLibur::daftarUntuk($karyawan);
    }

    // Mencari hari libur yang cocok dengan tanggal tertentu dari daftar hari libur.
    private function cariLibur(Carbon $tanggal, Collection $daftarLibur): ?HariLibur
    {
        return HariLibur::cariCocokDenganTanggal($tanggal, $daftarLibur);
    }

    // Menentukan kode, warna, dan keterangan status presensi karyawan pada tanggal tertentu.
    private function kodeHari(?Presensi $p, Karyawan $k, Carbon $tanggal, Collection $daftarLibur, Collection $izinPenuhDisetujui, array $tanggalIzinJam = []): array
    {
        // Menangani presensi sementara dari izin per jam: status ditentukan sebagai libur, tidak presensi, atau kosong.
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

        // Menangani presensi berstatus izin, sakit, atau cuti, kecuali tertimpa libur mendadak yang ditampilkan sebagai libur.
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

        // Menangani tanggal tanpa data presensi: ditampilkan sebagai libur apabila bertepatan dengan hari libur, atau kosong.
        if (! $p) {
            $libur = $this->cariLibur($tanggal, $daftarLibur);

            return $libur
                ? ['kode' => null, ...self::WARNA['Libur'], 'tooltip' => "Libur {$libur->jenis_libur}"]
                : ['kode' => '-', ...self::WARNA['Kosong']];
        }

        // Menangani status tidak presensi: tidak presensi masuk apabila sudah ada jam pulang, atau tidak presensi apabila belum.
        if ($p->status === 'Alpha' && ! $p->jam_masuk) {
            return $p->jam_pulang
                ? ['kode' => 'TM', ...self::WARNA['TidakMasuk']]
                : ['kode' => 'A', ...self::WARNA['Alpha']];
        }

        // Menangani kondisi ketika sudah presensi masuk namun belum pulang: ditandai tidak presensi pulang apabila jadwal pulang telah lewat.
        if ($p->jam_masuk && ! $p->jam_pulang) {
            $shift = $p->shift ?? $k->shift;
            $sudahBerakhir = ! $shift || $this->presensiService->jadwal($shift, $tanggal)['jam_pulang_target']->isPast();

            if ($sudahBerakhir) {
                return ['kode' => 'TP', ...self::WARNA['TidakPulang']];
            }
        }

        // Menentukan kode terlambat, tidak presensi, atau tepat waktu berdasarkan status presensi.
        if ($p->status === 'Terlambat') {
            return ['kode' => 'TL', ...self::WARNA['Terlambat']];
        }

        if ($p->status === 'Alpha') {
            return ['kode' => 'A', ...self::WARNA['Alpha']];
        }

        return ['kode' => 'v', ...self::WARNA['TepatWaktu']];
    }
}