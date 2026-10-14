<?php

namespace App\Http\Controllers;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\User;
use App\Services\PresensiService;
use App\Support\LiburMendadak;
use App\Support\Skema;
use App\Support\Toast;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

// Digunakan untuk menampilkan halaman Dashboard admin, meliputi kartu ringkasan KPI, grafik statistik presensi, distribusi jabatan, leaderboard tepat waktu, dan tabel detail presensi.
class DashboardController extends Controller
{
    // Digunakan untuk menyuntikkan PresensiService, dipakai menghitung status presensi efektif secara konsisten dengan halaman lain.
    public function __construct(private PresensiService $presensiService)
    {
    }

    // Menentukan singkatan nama bulan untuk label grafik.
    private const NAMA_BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    // Menentukan nama bulan lengkap untuk judul periode yang ditampilkan.
    private const NAMA_BULAN_PANJANG = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    // Menentukan struktur awal penghitung status presensi dengan nilai nol untuk setiap status.
    private const STATUS_KOSONG = ['Hadir' => 0, 'Terlambat' => 0, 'Izin' => 0, 'Sakit' => 0, 'Cuti' => 0, 'Alpha' => 0];

    // Mengarahkan pengguna ke halaman Dashboard admin, atau ke halaman Presensi bagi karyawan yang mencoba mengakses halaman ini secara langsung.
    public function index(Request $request): View|RedirectResponse
    {
        $role = session('auth_user')['role'];

        return $role === 'admin'
            ? $this->admin($request)
            : redirect()->route('presensi.index');
    }

    // Menyusun seluruh data yang dibutuhkan halaman Dashboard admin: kartu ringkasan, grafik statistik, distribusi jabatan, leaderboard, dan tabel detail presensi sesuai periode yang dipilih.
    private function admin(Request $request): View
    {
        // Memperingatkan admin bila database belum diperbarui (migrasi baru belum dijalankan): fitur terkait dilewati secara aman,
        // tetapi admin perlu tahu agar menjalankan "php artisan migrate".
        $fiturBelumAktif = [];
        if (! Skema::punya('karyawan', ['foto_wajah', 'face_descriptor']) || ! Skema::punya('presensi', ['status_wajah_masuk', 'jarak_wajah_masuk', 'status_wajah_pulang', 'jarak_wajah_pulang'])) {
            $fiturBelumAktif[] = 'Face Recognition';
        }
        if (! Skema::punya('izin', ['diputuskan_oleh', 'diputuskan_pada']) || ! Skema::punya('presensi', ['dikoreksi_oleh', 'dikoreksi_pada'])) {
            $fiturBelumAktif[] = 'jejak audit keputusan/koreksi';
        }
        if ($fiturBelumAktif) {
            Toast::warning('Database belum diperbarui: fitur ' . implode(' dan ', $fiturBelumAktif) . ' belum aktif. Jalankan perintah "php artisan migrate" di folder project.');
        }

        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanDipilih($request); // null = "Semua Bulan" (satu tahun penuh)

        $data = $this->hitungPeriode($tahun, $bulan);

        // Mengambil jumlah karyawan aktif dan jumlah seluruh karyawan sebagai dasar perhitungan persentase kartu ringkasan.
        $totalKaryawanAktif = Karyawan::whereHas('user', fn ($q) => $q->where('status', 'aktif'))->count();
        $totalKaryawanSemua = Karyawan::count();

        // Menghitung total kejadian presensi (Hadir+Terlambat+Alpha) pada periode ini sebagai penyebut persentase Tepat Waktu/Terlambat/Tidak Presensi; Izin/Sakit/Cuti tidak diikutkan karena termasuk ketidakhadiran yang sah.
        $totalPresensi = $data['status']['Hadir'] + $data['status']['Terlambat'] + $data['status']['Alpha'];

        // Menghitung persentase suatu jumlah terhadap total, dengan hasil 0 apabila total bernilai nol.
        $persen = fn (int $jumlah, int $total) => $total > 0 ? (int) round($jumlah / $total * 100) : 0;

        // Menyusun data kartu ringkasan KPI: jumlah karyawan aktif, total presensi Hadir, Terlambat, dan Tidak Presensi beserta persentasenya masing-masing.
        $kartu = [
            'jumlah_karyawan' => [
                'jumlah' => $totalKaryawanAktif,
                'label' => 'Total Karyawan Aktif',
                'persen' => $persen($totalKaryawanAktif, $totalKaryawanSemua),
            ],
            'tepat_waktu' => [
                'jumlah' => $data['status']['Hadir'],
                'label' => 'Total Presensi Hadir',
                'persen' => $persen($data['status']['Hadir'], $totalPresensi),
            ],
            'terlambat' => [
                'jumlah' => $data['status']['Terlambat'],
                'label' => 'Total Presensi Terlambat',
                'persen' => $persen($data['status']['Terlambat'], $totalPresensi),
            ],
            'tidak_presensi' => [
                'jumlah' => $data['status']['Alpha'],
                'label' => 'Total Tidak Presensi',
                'persen' => $persen($data['status']['Alpha'], $totalPresensi),
            ],
        ];

        // Menyusun data grafik batang bertumpuk (stacked bar) status presensi: per bulan jika "Semua Bulan" dipilih, atau per tanggal jika satu bulan tertentu dipilih.
        $grafikBulan = collect(range(1, $data['jumlah_unit']))->map(fn ($u) => array_merge(
            ['label' => $bulan ? (string) $u : self::NAMA_BULAN[$u - 1]],
            $data['tally'][$u]
        ))->values();

        // Menghitung distribusi jumlah karyawan AKTIF saat ini per jabatan untuk grafik donat, tanpa terikat filter periode karena menggambarkan komposisi staf aktif saat ini.
        $distribusiJabatan = Karyawan::query()
            ->join('jabatan', 'jabatan.id_jabatan', '=', 'karyawan.id_jabatan')
            ->join('user', 'user.id_user', '=', 'karyawan.id_user')
            ->where('user.status', 'aktif')
            ->selectRaw('jabatan.nama_jabatan as nama_jabatan, count(*) as jumlah')
            ->groupBy('jabatan.nama_jabatan')
            ->orderByDesc('jumlah')
            ->pluck('jumlah', 'nama_jabatan');

        // Menyusun peringkat SELURUH karyawan aktif berdasarkan jumlah presensi tepat waktu (status Hadir) terbanyak
        // pada periode ini, urutan seri (jumlah sama) ditentukan berdasarkan nama agar peringkat selalu konsisten.
        // Peringkat ditetapkan SEBELUM pencarian diterapkan, sehingga karyawan yang berada di luar 5 besar tetap
        // muncul saat dicari dengan nomor urut (peringkat sebenarnya) dan jumlah tepat waktu yang tepat, bukan
        // nomor 1 yang hanya berasal dari urutan baris hasil pencarian. Koleksi ini di-key berdasarkan id_karyawan
        // (BUKAN nama) sejak perbaikan Temuan W3 laporan pengujian.
        $qTop = trim((string) $request->input('qtop', ''));
        $peringkatSemua = $data['top_tepat_waktu']
            ->sort(function ($a, $b) {
                return [$b['jumlah'], mb_strtolower($a['nama'])] <=> [$a['jumlah'], mb_strtolower($b['nama'])];
            })
            ->values()
            ->map(fn ($row, $i) => $row + ['peringkat' => $i + 1]);

        // Menyaring berdasarkan nama apabila kata kunci pencarian diisi (dicari pada seluruh karyawan, bukan hanya 5 besar), lalu menampilkan maksimal lima baris.
        $topTepatWaktu = ($qTop !== ''
            ? $peringkatSemua->filter(fn ($row) => str_contains(mb_strtolower($row['nama']), mb_strtolower($qTop)))
            : $peringkatSemua)->take(5)->values();

        // Menentukan kolom dan arah pengurutan tabel Detail Presensi berdasarkan input pengguna, dengan nilai default tanggal menurun.
        $q = trim((string) $request->input('q', ''));
        $sortAllowed = ['tanggal', 'nama', 'jam_masuk', 'jam_pulang', 'status'];
        $sort = in_array($request->input('sort'), $sortAllowed, true) ? $request->input('sort') : 'tanggal';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        // Mengambil data presensi dasar untuk periode terpilih beserta relasi karyawan dan shift.
        $detailQueryDasar = Presensi::with(['karyawan.user', 'karyawan.shift', 'shift'])
            ->whereYear('tanggal', $tahun)
            ->when($bulan, fn ($qr) => $qr->whereMonth('tanggal', $bulan));

        // Menentukan label tampilan alternatif untuk status Alpha pada hasil pencarian.
        $statusLabel = ['Alpha' => 'Tidak Presensi'];

        // Menyiapkan cache lookup Libur Mendadak per karyawan (dipakai di dalam hitungStatusTampilanDetail()), agar
        // tidak melakukan query HariLibur/Izin berulang untuk karyawan yang sama pada tabel Detail Presensi ini.
        $liburMendadakCache = [];

        // Menangani kondisi ketika kata kunci pencarian "q" diisi: seluruh baris kandidat periode ini dimuat penuh, dicocokkan ke semua kolom yang tampil (tanggal, nama, jam masuk/pulang, status), lalu dipaginasi manual di PHP.
        if ($q !== '') {
            $kandidat = (clone $detailQueryDasar)->get();
            // Menghitung status tampilan efektif untuk setiap baris presensi kandidat sebelum disaring, dengan logika yang sama persis dengan Riwayat Presensi (lihat hitungStatusTampilanDetail()).
            $kandidat->each(fn (Presensi $p) => $this->hitungStatusTampilanDetail($p, $liburMendadakCache));

            // Menyaring baris presensi yang cocok dengan kata kunci pada salah satu kolom: tanggal, nama karyawan, jam masuk, jam pulang, atau status.
            $cocok = $kandidat->filter(function (Presensi $p) use ($q, $statusLabel) {
                if (stripos($p->tanggal->translatedFormat('d M Y'), $q) !== false) {
                    return true;
                }
                if (stripos($p->tanggal->translatedFormat('d F Y'), $q) !== false) {
                    return true;
                }
                if (stripos($p->karyawan->user->nama ?? 'Karyawan Dihapus', $q) !== false) {
                    return true;
                }
                if ($p->jam_masuk && stripos($p->jam_masuk->format('H:i'), $q) !== false) {
                    return true;
                }
                if ($p->jam_pulang && stripos($p->jam_pulang->format('H:i'), $q) !== false) {
                    return true;
                }
                if (stripos((string) $p->status_tampilan, $q) !== false) {
                    return true;
                }
                if (isset($statusLabel[$p->status_tampilan]) && stripos($statusLabel[$p->status_tampilan], $q) !== false) {
                    return true;
                }

                return false;
            })->values();

            // Mengurutkan hasil pencarian sesuai kolom dan arah pengurutan yang dipilih.
            $cocok = $this->urutkanDetail($cocok, $sort, $dir);

            $halaman = max(1, (int) $request->input('page', 1));
            $perHalaman = 5;
            // Menyusun hasil pencarian menjadi objek paginator manual, karena data sudah berbentuk Collection PHP, bukan lagi query builder.
            $detail = new \Illuminate\Pagination\LengthAwarePaginator(
                $cocok->forPage($halaman, $perHalaman)->values(),
                $cocok->count(),
                $perHalaman,
                $halaman,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            $detailQuery = clone $detailQueryDasar;

            // Menentukan cara pengurutan berdasarkan kolom yang dipilih: kolom "nama" diurutkan lewat subquery karena berasal dari tabel user melalui relasi karyawan, kolom lain diurutkan langsung.
            if ($sort === 'nama') {
                $detailQuery->orderBy(
                    Karyawan::query()
                        ->join('user', 'user.id_user', '=', 'karyawan.id_user')
                        ->select('user.nama')
                        ->whereColumn('karyawan.id_karyawan', 'presensi.id_karyawan'),
                    $dir
                );
            } else {
                $detailQuery->orderBy($sort, $dir);
            }
            // Menambahkan pengurutan tanggal menurun sebagai kriteria kedua agar baris dengan nilai sama tetap konsisten urutannya.
            if ($sort !== 'tanggal') {
                $detailQuery->orderByDesc('tanggal');
            }
            // Menambahkan pengurutan id_presensi menurun sebagai penentu akhir agar urutan selalu deterministik antar pemuatan halaman.
            $detailQuery->orderByDesc('id_presensi');
            
            /** @var \Illuminate\Pagination\LengthAwarePaginator $detail */
            $detail = $detailQuery->paginate(5);
            $detail = $detail->withQueryString();

            // Menghitung status tampilan efektif untuk setiap baris presensi pada halaman ini, dengan logika yang sama persis dengan Riwayat Presensi (lihat hitungStatusTampilanDetail()).
            $detail->getCollection()->each(fn (Presensi $p) => $this->hitungStatusTampilanDetail($p, $liburMendadakCache));
        }

        // Menandai Jam Pulang "(Awal)" hanya untuk baris yang tampil pada halaman ini (bukan seluruh kandidat pencarian),
        // memakai aturan terpusat PresensiService::pulangAwal() termasuk kasus pulang sebelum jam selesai lembur disetujui.
        $detail->getCollection()->each(fn (Presensi $p) => $p->pulang_awal = $this->presensiService->pulangAwal($p));

        return view('dashboard.dashboard', [
            'tahun' => $tahun,
            'bulan' => $bulan,
            'tahunTersedia' => $tahunTersedia,
            'namaPeriode' => $bulan ? (self::NAMA_BULAN_PANJANG[$bulan] . ' ' . $tahun) : ('Tahun ' . $tahun),
            'kartu' => $kartu,
            'grafikBulan' => $grafikBulan,
            'distribusiJabatan' => $distribusiJabatan,
            'topTepatWaktu' => $topTepatWaktu,
            'detail' => $detail,
            'q' => $q,
            'qTop' => $qTop,
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    // Mengurutkan koleksi hasil pencarian tabel Detail Presensi mengikuti kolom sort yang sama seperti query database biasa, lengkap dengan pengurutan tanggal dan id presensi sebagai penentu akhir.
    private function urutkanDetail(Collection $data, string $sort, string $dir): Collection
    {
        // Menentukan nilai pembanding untuk pengurutan berdasarkan kolom sort yang dipilih.
        $nilai = fn (Presensi $p) => match ($sort) {
            'nama' => mb_strtolower($p->karyawan->user->nama ?? ''),
            'jam_masuk' => $p->jam_masuk?->format('H:i:s') ?? '',
            'jam_pulang' => $p->jam_pulang?->format('H:i:s') ?? '',
            'status' => $p->status_tampilan,
            default => $p->tanggal->format('Y-m-d'),
        };

        $items = $data->values()->all();
        // Mengurutkan data berdasarkan nilai kolom sort, dengan tanggal sebagai pembanding kedua dan id_presensi sebagai penentu akhir jika nilai lainnya sama.
        usort($items, function (Presensi $a, Presensi $b) use ($nilai, $sort, $dir) {
            $cmp = $nilai($a) <=> $nilai($b);
            if ($dir === 'desc') {
                $cmp = -$cmp;
            }
            if ($cmp !== 0) {
                return $cmp;
            }
            if ($sort !== 'tanggal') {
                $cmp = $b->tanggal->format('Y-m-d') <=> $a->tanggal->format('Y-m-d');
                if ($cmp !== 0) {
                    return $cmp;
                }
            }

            return $b->id_presensi <=> $a->id_presensi;
        });

        return collect($items);
    }

    // Menghitung status tampilan efektif satu baris presensi untuk tabel Detail Presensi Dashboard, dengan logika
    // yang SAMA PERSIS dengan PresensiController::riwayat() agar isi kolom Status pada kedua halaman selalu
    // konsisten: (1) baris "jaga-jaga" berstatus Izin/Sakit yang jendela presensinya sudah tertutup TANPA karyawan
    // pernah presensi masuk sama sekali ditampilkan sebagai "Alpha" (Tidak Presensi), bukan label mentah Izin/Sakit;
    // (2) baris Izin/Sakit/Cuti sehari penuh yang kini bertepatan dengan Hari Libur yang ditambahkan setelah
    // pengajuan tsb disetujui ("Libur Mendadak") ditampilkan sebagai "Libur {jenis_libur}"; (3) baris yang punya
    // pengajuan Izin/Sakit durasi "Jam" (Sebagian Hari) yang disetujui pada tanggal yang sama ditampilkan dengan
    // badge tambahan "Sebagian Hari" berdampingan dengan status utama; dan (4) baris "jaga-jaga" Sebagian Hari
    // yang tanggal presensinya BELUM TIBA menyembunyikan status utama (null) - lihat poin (4) di bawah.
    private function hitungStatusTampilanDetail(Presensi $p, array &$liburMendadakCache): void
    {
        ['status' => $statusTampilan, 'sedang_berlangsung' => $sedangBerlangsung] = $this->presensiService->statusTampilan($p);

        $izinJam = Izin::whereIn('jenis', ['Izin', 'Sakit'])
            ->where('durasi', 'Jam')
            ->where('id_karyawan', $p->id_karyawan)
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $p->tanggal)
            ->latest('id_izin')
            ->first();

        // Reklasifikasi ke 'Alpha' HANYA berlaku untuk baris "jaga-jaga" Izin/Sakit durasi "Jam" (Sebagian Hari,
        // $izinJam terisi) - lihat penjelasan lengkap pada PresensiController::statusTampilanEfektif(). Izin/Sakit
        // SEHARI PENUH (durasi "Hari") TIDAK BOLEH direklasifikasi karena jam_masuk kosong memang kondisi normal
        // untuk pengajuan tsb (perbaikan bug: sebelumnya syarat durasi "Jam" ini tidak diperiksa sama sekali).
        if (in_array($p->status, ['Izin', 'Sakit'], true) && $p->jam_masuk === null && ! $sedangBerlangsung && $izinJam) {
            $statusTampilan = 'Alpha';
        }

        if (in_array($statusTampilan, ['Izin', 'Sakit', 'Cuti'], true)) {
            $cache = $this->muatLiburMendadak($p->karyawan, $liburMendadakCache);
            $liburMendadak = LiburMendadak::overrideUntukTanggal($p->tanggal, $cache['izin'], $cache['libur']);
            if ($liburMendadak) {
                $statusTampilan = "Libur {$liburMendadak->jenis_libur}";
            }
        }

        // (4) Menyembunyikan status utama (badge Izin/Sakit mentah) untuk baris "jaga-jaga" Sebagian Hari yang
        // tanggal presensinya BELUM TIBA - konsisten dengan PresensiController::riwayat()/dataDetailPresensi():
        // status presensi belum relevan sama sekali sebelum tanggalnya berjalan, jadi hanya badge Sebagian Hari
        // yang tampil di kolom Status, bukan berdampingan dengan status mentahnya (Izin/Sakit).
        $isJagaJagaSebagianHari = in_array($p->status, ['Izin', 'Sakit'], true) && $p->jam_masuk === null && $izinJam;
        if ($isJagaJagaSebagianHari && $p->tanggal->isFuture()) {
            $statusTampilan = null;
        }

        $p->status_tampilan = $statusTampilan;
        $p->status_sebagian_hari = $izinJam ? "{$izinJam->jenis} Sebagian Hari" : null;
    }

    // Mengambil (dengan cache per karyawan) data Izin/Cuti sehari penuh yang disetujui dan daftar Hari Libur yang
    // berlaku untuk karyawan tsb, dipakai oleh hitungStatusTampilanDetail() untuk mendeteksi kondisi Libur Mendadak.
    private function muatLiburMendadak(Karyawan $karyawan, array &$cache): array
    {
        if (! isset($cache[$karyawan->id_karyawan])) {
            $cache[$karyawan->id_karyawan] = [
                'izin' => LiburMendadak::izinPenuhDisetujuiUntuk($karyawan),
                'libur' => HariLibur::daftarUntuk($karyawan),
            ];
        }

        return $cache[$karyawan->id_karyawan];
    }

    // Mengambil daftar tahun yang tersedia dari data presensi yang ada, atau tahun berjalan apabila belum ada data presensi sama sekali.
    private function tahunTersedia(): Collection
    {
        $tahun = Presensi::selectRaw('DISTINCT YEAR(tanggal) as tahun')->orderByDesc('tahun')->pluck('tahun');

        return $tahun->isEmpty() ? collect([(int) date('Y')]) : $tahun->map(fn ($t) => (int) $t);
    }

    // Menentukan tahun yang sedang dipilih pada filter Dashboard, memastikan nilainya termasuk dalam daftar tahun yang tersedia.
    private function tahunDipilih(Request $request, Collection $tersedia): int
    {
        $tahun = (int) $request->input('tahun', $tersedia->first());

        return $tersedia->contains($tahun) ? $tahun : $tersedia->first();
    }

    // Menentukan bulan yang sedang dipilih pada filter Dashboard, bernilai null apabila pengguna memilih "Semua Bulan" atau nilainya tidak valid.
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

    // Menghitung seluruh data statistik presensi untuk periode (tahun, dan bulan jika diisi): breakdown status efektif, tally per unit waktu untuk grafik, leaderboard tepat waktu, dan jumlah lembur yang benar-benar terealisasi.
    private function hitungPeriode(int $tahun, ?int $bulan): array
    {
        // Mengambil seluruh data presensi pada periode yang ditentukan beserta relasi karyawan dan shift.
        $presensi = Presensi::with(['karyawan.user', 'karyawan.shift', 'shift'])
            ->whereYear('tanggal', $tahun)
            ->when($bulan, fn ($q) => $q->whereMonth('tanggal', $bulan))
            ->get();

        // Mengambil tanggal pengajuan Izin/Sakit berdurasi "Jam" yang disetujui pada periode ini (key "idKaryawan|Y-m-d"),
        // agar baris "jaga-jaga"-nya tidak dihitung sebagai Izin/Sakit sehari penuh (lihat PresensiService::barisJagaJagaIzinJam()).
        $izinJamPeriode = Izin::whereIn('jenis', ['Izin', 'Sakit'])
            ->where('durasi', 'Jam')
            ->where('status', 'Disetujui')
            ->whereYear('tanggal_mulai', $tahun)
            ->when($bulan, fn ($q) => $q->whereMonth('tanggal_mulai', $bulan))
            ->get(['id_karyawan', 'tanggal_mulai'])
            ->mapWithKeys(fn (Izin $i) => [$i->id_karyawan . '|' . $i->tanggal_mulai->toDateString() => true])
            ->all();
        $liburMendadakCache = [];

        $status = self::STATUS_KOSONG;
        $jumlahUnit = $bulan ? Carbon::create($tahun, $bulan, 1)->daysInMonth : 12;
        $tally = [];
        foreach (range(1, $jumlahUnit) as $u) {
            $tally[$u] = self::STATUS_KOSONG;
        }
        $tepatWaktuPerKaryawan = collect();
        $presensiIndex = [];

        // Menghitung status efektif setiap baris presensi (bukan kolom status mentah), agar baris Hadir/Terlambat tanpa presensi pulang setelah shift berakhir ikut terhitung sebagai Tidak Presensi, konsisten dengan Riwayat dan Rekap Presensi.
        foreach ($presensi as $p) {
            $unit = $bulan ? $p->tanggal->day : $p->tanggal->month;

            // Baris "jaga-jaga" Izin/Sakit berdurasi "Jam" mengikuti status presensi final: dihitung Tidak Presensi
            // (Alpha) bila tidak presensi masuk sampai shift berakhir, dan TIDAK dihitung apa pun selama presensi
            // belum berjalan/masih berjalan sesuai shift (bukan Izin/Sakit sehari penuh).
            $tglPresensi = $p->tanggal->toDateString();
            $adaIzinJam = isset($izinJamPeriode[$p->id_karyawan . '|' . $tglPresensi]) ? [$tglPresensi => true] : [];
            if ($this->presensiService->barisJagaJagaIzinJam($p, $adaIzinJam)) {
                $libur = $this->muatLiburMendadak($p->karyawan, $liburMendadakCache)['libur'];
                $bukanLibur = $p->jam_pulang !== null || ! HariLibur::cariCocokDenganTanggal($p->tanggal, $libur);
                if ($bukanLibur && $this->presensiService->statusFinalBarisJagaJaga($p, $p->karyawan) === 'Alpha') {
                    $status['Alpha']++;
                    $tally[$unit]['Alpha']++;
                }
                $presensiIndex[$p->id_karyawan . '|' . $tglPresensi] = $p;

                continue;
            }

            $statusEfektif = $this->presensiService->statusTampilan($p)['status'];

            // Menambahkan hitungan status efektif ke total keseluruhan dan ke tally per unit waktu (bulan atau tanggal).
            if (array_key_exists($statusEfektif, $status)) {
                $status[$statusEfektif]++;
                $tally[$unit][$statusEfektif]++;
            }

            // Menambahkan hitungan presensi Hadir per karyawan untuk keperluan leaderboard tepat waktu. Koleksi
            // ini di-key berdasarkan id_karyawan (BUKAN nama) - lihat Temuan W3 laporan pengujian: sebelumnya
            // di-key dari nama, sehingga dua karyawan aktif dengan nama yang kebetulan sama akan tergabung
            // jumlah presensinya menjadi satu baris leaderboard. Hanya karyawan yang BERSTATUS AKTIF SAAT INI
            // yang dihitung ke leaderboard (konsisten dengan padding 0 di bawah yang juga hanya untuk karyawan
            // aktif - lihat Temuan B3 laporan pengujian): "Pegawai dengan Presensi Terbaik" dimaksudkan sebagai
            // cerminan performa karyawan yang MASIH ada saat ini, bukan rekap historis seluruh mantan karyawan.
            // Statistik lain ($status, $tally di atas) TETAP menghitung seluruh presensi tanpa terkecuali,
            // karena keduanya memang laporan historis periode tsb, berbeda tujuan dari leaderboard ini.
            if ($statusEfektif === 'Hadir' && ($p->karyawan->user->status ?? null) === 'aktif') {
                $nama = $p->karyawan->user->nama ?? 'Karyawan Dihapus';
                if ($tepatWaktuPerKaryawan->has($p->id_karyawan)) {
                    // Menghindari modifikasi bersarang langsung pada elemen Collection (mis.
                    // $tepatWaktuPerKaryawan[$id]['jumlah']++), karena Collection::offsetGet() tidak
                    // mengembalikan referensi sehingga PHP akan melempar "Indirect modification of
                    // overloaded element of Illuminate\Support\Collection has no effect" (dikonversi
                    // Laravel menjadi ErrorException -> 500). Ambil dulu array-nya, ubah, baru set balik.
                    $item = $tepatWaktuPerKaryawan[$p->id_karyawan];
                    $item['jumlah']++;
                    $tepatWaktuPerKaryawan[$p->id_karyawan] = $item;
                } else {
                    $tepatWaktuPerKaryawan[$p->id_karyawan] = ['nama' => $nama, 'jumlah' => 1];
                }
            }

            $presensiIndex[$p->id_karyawan . '|' . $p->tanggal->toDateString()] = $p;
        }

        // Menyertakan seluruh karyawan AKTIF ke leaderboard tepat waktu dengan jumlah 0 apabila belum memiliki
        // satu pun presensi Hadir pada periode ini (dihitung realtime dari data presensi di atas, bukan dari
        // cache). Tanpa ini, karyawan yang belum pernah presensi Hadir sama sekali tidak akan pernah muncul di
        // leaderboard - padahal admin memerlukan Top 5 Presensi Terbaik tetap terisi hingga 5 baris selama
        // jumlah karyawan aktif mencukupi, termasuk karyawan yang baru saja ditambahkan (otomatis bernilai 0
        // tepat waktu) apabila jumlah karyawan yang sudah memiliki presensi Hadir masih kurang dari 5.
        $karyawanAktif = Karyawan::with('user')
            ->whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            ->get();
        foreach ($karyawanAktif as $k) {
            if (! $tepatWaktuPerKaryawan->has($k->id_karyawan)) {
                $tepatWaktuPerKaryawan[$k->id_karyawan] = ['nama' => $k->user->nama ?? 'Karyawan Dihapus', 'jumlah' => 0];
            }
        }

        // Menghitung jumlah kejadian pengajuan Lembur yang sudah Disetujui dan benar-benar terealisasi (karyawan tercatat presensi pulang pada tanggal lembur tsb) pada periode ini, dihitung per kejadian bukan per karyawan unik.
        $lemburTerealisasi = Izin::where('jenis', 'Lembur')
            ->where('status', 'Disetujui')
            ->whereYear('tanggal_mulai', $tahun)
            ->when($bulan, fn ($q) => $q->whereMonth('tanggal_mulai', $bulan))
            ->get(['id_karyawan', 'tanggal_mulai'])
            ->filter(function (Izin $izin) use ($presensiIndex) {
                $p = $presensiIndex[$izin->id_karyawan . '|' . $izin->tanggal_mulai->toDateString()] ?? null;

                return $p !== null && $p->jam_pulang !== null;
            })
            ->count();

        return [
            'status' => $status,
            'tally' => $tally,
            'jumlah_unit' => $jumlahUnit,
            'top_tepat_waktu' => $tepatWaktuPerKaryawan,
            'lembur_terealisasi' => $lemburTerealisasi,
        ];
    }
}