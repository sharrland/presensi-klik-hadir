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

// Digunakan untuk menyajikan dashboard admin yang berisi statistik presensi per periode, grafik, distribusi jabatan, peringkat ketepatan waktu, dan rincian presensi.
class DashboardController extends Controller
{
    // Menyediakan layanan presensi untuk menentukan status tampilan dan perhitungan presensi.
    public function __construct(private PresensiService $presensiService)
    {
    }

    // Menentukan singkatan nama bulan yang digunakan sebagai label grafik tahunan.
    private const NAMA_BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    // Menentukan nama bulan lengkap yang digunakan pada keterangan periode.
    private const NAMA_BULAN_PANJANG = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    // Menentukan nilai awal jumlah setiap status presensi sebelum dilakukan penghitungan.
    private const STATUS_KOSONG = ['Hadir' => 0, 'Terlambat' => 0, 'Izin' => 0, 'Sakit' => 0, 'Cuti' => 0, 'Alpha' => 0];

    // Membatasi tampilan dashboard berdasarkan role: admin menampilkan dashboard, sedangkan karyawan diarahkan ke halaman presensi.
    public function index(Request $request): View|RedirectResponse
    {
        // Mengambil role pengguna dari sesi login.
        $role = session('auth_user')['role'];

        // Mengarahkan pengguna ke dashboard admin atau halaman presensi sesuai role.
        return $role === 'admin'
            ? $this->admin($request)
            : redirect()->route('presensi.index');
    }

    // Menampilkan halaman dashboard admin berisi kartu statistik, grafik, peringkat, dan tabel rincian presensi berdasarkan periode terpilih.
    private function admin(Request $request): View
    {
        // Memeriksa kesiapan struktur database untuk fitur Face Recognition dan jejak audit, lalu mengumpulkan fitur yang belum aktif.
        $fiturBelumAktif = [];
        if (! Skema::punya('karyawan', ['foto_wajah', 'face_descriptor']) || ! Skema::punya('presensi', ['status_wajah_masuk', 'jarak_wajah_masuk', 'status_wajah_pulang', 'jarak_wajah_pulang'])) {
            $fiturBelumAktif[] = 'Face Recognition';
        }
        if (! Skema::punya('izin', ['diputuskan_oleh', 'diputuskan_pada']) || ! Skema::punya('presensi', ['dikoreksi_oleh', 'dikoreksi_pada'])) {
            $fiturBelumAktif[] = 'jejak audit keputusan/koreksi';
        }
        // Menampilkan pesan peringatan ketika terdapat fitur yang belum aktif karena database belum diperbarui.
        if ($fiturBelumAktif) {
            Toast::warning('Database belum diperbarui: fitur ' . implode(' dan ', $fiturBelumAktif) . ' belum aktif. Jalankan perintah "php artisan migrate" di folder project.');
        }

        // Menentukan daftar tahun yang tersedia serta tahun dan bulan yang dipilih pengguna sebagai periode dashboard.
        $tahunTersedia = $this->tahunTersedia();
        $tahun = $this->tahunDipilih($request, $tahunTersedia);
        $bulan = $this->bulanDipilih($request);

        // Menghitung rekap status presensi, data grafik, dan peringkat karyawan berdasarkan periode terpilih.
        $data = $this->hitungPeriode($tahun, $bulan);

        // Menghitung jumlah karyawan aktif dan seluruh karyawan sebagai dasar persentase kartu statistik.
        $totalKaryawanAktif = Karyawan::whereHas('user', fn ($q) => $q->where('status', 'aktif'))->count();
        $totalKaryawanSemua = Karyawan::count();

        // Menghitung total presensi (hadir, terlambat, dan tidak presensi) sebagai dasar persentase.
        $totalPresensi = $data['status']['Hadir'] + $data['status']['Terlambat'] + $data['status']['Alpha'];

        // Menentukan persentase dari jumlah terhadap total, dengan nilai 0 apabila total kosong.
        $persen = fn (int $jumlah, int $total) => $total > 0 ? (int) round($jumlah / $total * 100) : 0;

        // Menampilkan informasi jumlah dan persentase dalam bentuk card/KPI untuk karyawan aktif, hadir, terlambat, dan tidak presensi.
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

        // Menyusun data grafik per bulan (jika periode tahunan) atau per tanggal (jika bulan dipilih) dari hasil rekap status.
        $grafikBulan = collect(range(1, $data['jumlah_unit']))->map(fn ($u) => array_merge(
            ['label' => $bulan ? (string) $u : self::NAMA_BULAN[$u - 1]],
            $data['tally'][$u]
        ))->values();

        // Mengambil jumlah karyawan aktif untuk setiap jabatan sebagai data distribusi jabatan.
        $distribusiJabatan = Karyawan::query()
            ->join('jabatan', 'jabatan.id_jabatan', '=', 'karyawan.id_jabatan')
            ->join('user', 'user.id_user', '=', 'karyawan.id_user')
            ->where('user.status', 'aktif')
            ->selectRaw('jabatan.nama_jabatan as nama_jabatan, count(*) as jumlah')
            ->groupBy('jabatan.nama_jabatan')
            ->orderByDesc('jumlah')
            ->pluck('jumlah', 'nama_jabatan');

        // Menyusun peringkat karyawan berdasarkan jumlah kehadiran tepat waktu, diurutkan dari jumlah terbanyak lalu nama.
        $qTop = trim((string) $request->input('qtop', ''));
        $peringkatSemua = $data['top_tepat_waktu']
            ->sort(function ($a, $b) {
                return [$b['jumlah'], mb_strtolower($a['nama'])] <=> [$a['jumlah'], mb_strtolower($b['nama'])];
            })
            ->values()
            ->map(fn ($row, $i) => $row + ['peringkat' => $i + 1]);

        // Menyediakan pencarian nama pada peringkat dan membatasi tampilan peringkat pada 5 teratas.
        $topTepatWaktu = ($qTop !== ''
            ? $peringkatSemua->filter(fn ($row) => str_contains(mb_strtolower($row['nama']), mb_strtolower($qTop)))
            : $peringkatSemua)->take(5)->values();

        // Menentukan kata kunci pencarian, kolom pengurutan, dan arah pengurutan untuk tabel rincian presensi.
        $q = trim((string) $request->input('q', ''));
        $sortAllowed = ['tanggal', 'nama', 'jam_masuk', 'jam_pulang', 'status'];
        $sort = in_array($request->input('sort'), $sortAllowed, true) ? $request->input('sort') : 'tanggal';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        // Menyusun query dasar rincian presensi beserta relasi karyawan dan shift berdasarkan tahun dan bulan terpilih.
        $detailQueryDasar = Presensi::with(['karyawan.user', 'karyawan.shift', 'shift'])
            ->whereYear('tanggal', $tahun)
            ->when($bulan, fn ($qr) => $qr->whereMonth('tanggal', $bulan));

        // Menentukan label alternatif status agar pencarian dapat mengenali penamaan yang tampil di halaman.
        $statusLabel = ['Alpha' => 'Tidak Presensi'];

        // Menyiapkan penyimpanan sementara data libur mendadak agar tidak diambil berulang untuk karyawan yang sama.
        $liburMendadakCache = [];

        // Menangani kondisi ketika pencarian diisi: data diambil lengkap lalu disaring karena status tampilan dihitung di sisi aplikasi.
        if ($q !== '') {
            // Mengambil seluruh presensi pada periode terpilih dan menghitung status tampilan setiap data.
            $kandidat = (clone $detailQueryDasar)->get();
            $kandidat->each(fn (Presensi $p) => $this->hitungStatusTampilanDetail($p, $liburMendadakCache));

            // Menyaring data yang cocok dengan kata kunci berdasarkan tanggal, nama karyawan, jam masuk, jam pulang, dan status.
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

            // Mengurutkan hasil pencarian lalu membentuk navigasi halaman secara manual dengan 5 data per halaman.
            $cocok = $this->urutkanDetail($cocok, $sort, $dir);

            $halaman = max(1, (int) $request->input('page', 1));
            $perHalaman = 5;
            $detail = new \Illuminate\Pagination\LengthAwarePaginator(
                $cocok->forPage($halaman, $perHalaman)->values(),
                $cocok->count(),
                $perHalaman,
                $halaman,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        } else {
            // Menangani kondisi ketika pencarian kosong: pengurutan dan navigasi halaman dilakukan langsung pada query database.
            $detailQuery = clone $detailQueryDasar;

            // Mengurutkan berdasarkan nama karyawan melalui subquery pada tabel user, atau berdasarkan kolom lain secara langsung.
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
            // Menambahkan pengurutan tanggal terbaru dan ID presensi sebagai pengurutan lanjutan agar hasil konsisten.
            if ($sort !== 'tanggal') {
                $detailQuery->orderByDesc('tanggal');
            }
            $detailQuery->orderByDesc('id_presensi');
            
            // Membagi data per 5 baris dan mempertahankan parameter pencarian serta pengurutan pada navigasi halaman.
            /** @var \Illuminate\Pagination\LengthAwarePaginator $detail */
            $detail = $detailQuery->paginate(5);
            $detail = $detail->withQueryString();

            // Menghitung status tampilan setiap presensi pada halaman yang sedang dibuka.
            $detail->getCollection()->each(fn (Presensi $p) => $this->hitungStatusTampilanDetail($p, $liburMendadakCache));
        }

        // Menentukan keterangan pulang lebih awal untuk setiap presensi yang ditampilkan.
        $detail->getCollection()->each(fn (Presensi $p) => $p->pulang_awal = $this->presensiService->pulangAwal($p));

        // Menampilkan halaman dashboard beserta seluruh data statistik, grafik, peringkat, dan rincian presensi.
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

    // Mengurutkan koleksi rincian presensi berdasarkan kolom dan arah terpilih, dengan tanggal dan ID presensi sebagai pengurutan lanjutan.
    private function urutkanDetail(Collection $data, string $sort, string $dir): Collection
    {
        // Menentukan nilai pembanding untuk setiap kolom pengurutan.
        $nilai = fn (Presensi $p) => match ($sort) {
            'nama' => mb_strtolower($p->karyawan->user->nama ?? ''),
            'jam_masuk' => $p->jam_masuk?->format('H:i:s') ?? '',
            'jam_pulang' => $p->jam_pulang?->format('H:i:s') ?? '',
            'status' => $p->status_tampilan,
            default => $p->tanggal->format('Y-m-d'),
        };

        // Mengurutkan data menggunakan fungsi pembanding khusus dan mengembalikannya sebagai koleksi.
        $items = $data->values()->all();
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

    // Menentukan status tampilan presensi, termasuk kondisi izin sebagian hari, libur mendadak, dan presensi yang sedang berlangsung.
    private function hitungStatusTampilanDetail(Presensi $p, array &$liburMendadakCache): void
    {
        // Mengambil status tampilan dan kondisi presensi yang sedang berlangsung dari layanan presensi.
        ['status' => $statusTampilan, 'sedang_berlangsung' => $sedangBerlangsung] = $this->presensiService->statusTampilan($p);

        // Mengambil izin atau sakit per jam yang telah disetujui pada tanggal presensi tersebut.
        $izinJam = Izin::whereIn('jenis', ['Izin', 'Sakit'])
            ->where('durasi', 'Jam')
            ->where('id_karyawan', $p->id_karyawan)
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $p->tanggal)
            ->latest('id_izin')
            ->first();

        // Menentukan status Alpha ketika presensi izin/sakit tidak memiliki jam masuk dan tidak sedang berlangsung, padahal hanya terdapat izin per jam.
        if (in_array($p->status, ['Izin', 'Sakit'], true) && $p->jam_masuk === null && ! $sedangBerlangsung && $izinJam) {
            $statusTampilan = 'Alpha';
        }

        // Menentukan status libur mendadak apabila tanggal presensi bertepatan dengan hari libur atau izin penuh yang berlaku.
        if (in_array($statusTampilan, ['Izin', 'Sakit', 'Cuti'], true)) {
            $cache = $this->muatLiburMendadak($p->karyawan, $liburMendadakCache);
            $liburMendadak = LiburMendadak::overrideUntukTanggal($p->tanggal, $cache['izin'], $cache['libur']);
            if ($liburMendadak) {
                $statusTampilan = "Libur {$liburMendadak->jenis_libur}";
            }
        }

        // Mengosongkan status untuk presensi sementara (izin per jam) pada tanggal yang belum tiba.
        $isJagaJagaSebagianHari = in_array($p->status, ['Izin', 'Sakit'], true) && $p->jam_masuk === null && $izinJam;
        if ($isJagaJagaSebagianHari && $p->tanggal->isFuture()) {
            $statusTampilan = null;
        }

        // Menyimpan status tampilan dan keterangan sebagian hari pada data presensi.
        $p->status_tampilan = $statusTampilan;
        $p->status_sebagian_hari = $izinJam ? "{$izinJam->jenis} Sebagian Hari" : null;
    }

    // Mengambil data izin penuh dan hari libur milik karyawan dengan memanfaatkan penyimpanan sementara agar tidak diambil berulang.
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

    // Mengambil daftar tahun yang memiliki data presensi, atau tahun berjalan apabila belum ada data.
    private function tahunTersedia(): Collection
    {
        $tahun = Presensi::selectRaw('DISTINCT YEAR(tanggal) as tahun')->orderByDesc('tahun')->pluck('tahun');

        return $tahun->isEmpty() ? collect([(int) date('Y')]) : $tahun->map(fn ($t) => (int) $t);
    }

    // Menentukan tahun yang dipilih dan memastikan nilainya tersedia, jika tidak memakai tahun terbaru.
    private function tahunDipilih(Request $request, Collection $tersedia): int
    {
        $tahun = (int) $request->input('tahun', $tersedia->first());

        return $tersedia->contains($tahun) ? $tahun : $tersedia->first();
    }

    // Menentukan bulan yang dipilih; nilai kosong atau tidak valid berarti seluruh bulan.
    private function bulanDipilih(Request $request): ?int
    {
        $bulan = $request->input('bulan');

        if ($bulan === null || $bulan === '' || $bulan === 'semua') {
            return null;
        }

        $bulan = (int) $bulan;

        return ($bulan >= 1 && $bulan <= 12) ? $bulan : null;
    }

    // Menghitung rekap status presensi, data grafik harian atau bulanan, peringkat tepat waktu, dan lembur terealisasi pada periode terpilih.
    private function hitungPeriode(int $tahun, ?int $bulan): array
    {
        // Mengambil data presensi beserta relasi karyawan dan shift pada tahun dan bulan terpilih.
        $presensi = Presensi::with(['karyawan.user', 'karyawan.shift', 'shift'])
            ->whereYear('tanggal', $tahun)
            ->when($bulan, fn ($q) => $q->whereMonth('tanggal', $bulan))
            ->get();

        // Mengambil izin atau sakit per jam yang telah disetujui pada periode terpilih sebagai pembanding presensi.
        $izinJamPeriode = Izin::whereIn('jenis', ['Izin', 'Sakit'])
            ->where('durasi', 'Jam')
            ->where('status', 'Disetujui')
            ->whereYear('tanggal_mulai', $tahun)
            ->when($bulan, fn ($q) => $q->whereMonth('tanggal_mulai', $bulan))
            ->get(['id_karyawan', 'tanggal_mulai'])
            ->mapWithKeys(fn (Izin $i) => [$i->id_karyawan . '|' . $i->tanggal_mulai->toDateString() => true])
            ->all();
        // Menyiapkan penyimpanan sementara data libur mendadak per karyawan.
        $liburMendadakCache = [];

        // Menyiapkan penghitung status keseluruhan dan penghitung per unit waktu (tanggal atau bulan).
        $status = self::STATUS_KOSONG;
        $jumlahUnit = $bulan ? Carbon::create($tahun, $bulan, 1)->daysInMonth : 12;
        $tally = [];
        foreach (range(1, $jumlahUnit) as $u) {
            $tally[$u] = self::STATUS_KOSONG;
        }
        $tepatWaktuPerKaryawan = collect();
        $presensiIndex = [];

        // Menghitung status setiap presensi ke dalam rekap keseluruhan, grafik, dan peringkat karyawan.
        foreach ($presensi as $p) {
            $unit = $bulan ? $p->tanggal->day : $p->tanggal->month;

            $tglPresensi = $p->tanggal->toDateString();
            $adaIzinJam = isset($izinJamPeriode[$p->id_karyawan . '|' . $tglPresensi]) ? [$tglPresensi => true] : [];
            // Menangani presensi sementara dari izin per jam: dihitung Alpha hanya apabila bukan hari libur dan status akhirnya Alpha.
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

            // Menentukan status efektif presensi lalu menambahkannya ke rekap keseluruhan dan grafik.
            $statusEfektif = $this->presensiService->statusTampilan($p)['status'];

            if (array_key_exists($statusEfektif, $status)) {
                $status[$statusEfektif]++;
                $tally[$unit][$statusEfektif]++;
            }

            // Menghitung jumlah kehadiran tepat waktu per karyawan aktif untuk peringkat.
            if ($statusEfektif === 'Hadir' && ($p->karyawan->user->status ?? null) === 'aktif') {
                $nama = $p->karyawan->user->nama ?? 'Karyawan Dihapus';
                if ($tepatWaktuPerKaryawan->has($p->id_karyawan)) {
                    $item = $tepatWaktuPerKaryawan[$p->id_karyawan];
                    $item['jumlah']++;
                    $tepatWaktuPerKaryawan[$p->id_karyawan] = $item;
                } else {
                    $tepatWaktuPerKaryawan[$p->id_karyawan] = ['nama' => $nama, 'jumlah' => 1];
                }
            }

            $presensiIndex[$p->id_karyawan . '|' . $p->tanggal->toDateString()] = $p;
        }

        // Menambahkan karyawan aktif yang belum memiliki kehadiran tepat waktu dengan jumlah 0 agar tetap muncul pada peringkat.
        $karyawanAktif = Karyawan::with('user')
            ->whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            ->get();
        foreach ($karyawanAktif as $k) {
            if (! $tepatWaktuPerKaryawan->has($k->id_karyawan)) {
                $tepatWaktuPerKaryawan[$k->id_karyawan] = ['nama' => $k->user->nama ?? 'Karyawan Dihapus', 'jumlah' => 0];
            }
        }

        // Menghitung lembur disetujui yang terealisasi, yaitu apabila karyawan telah melakukan presensi pulang pada tanggal lembur.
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

        // Mengembalikan hasil rekap status, data grafik, peringkat tepat waktu, dan jumlah lembur terealisasi.
        return [
            'status' => $status,
            'tally' => $tally,
            'jumlah_unit' => $jumlahUnit,
            'top_tepat_waktu' => $tepatWaktuPerKaryawan,
            'lembur_terealisasi' => $lemburTerealisasi,
        ];
    }
}