<?php

namespace App\Http\Controllers;

use App\Models\HariLibur;
use App\Models\Karyawan;
use App\Support\SearchTerm;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

// Digunakan untuk mengelola data hari libur, baik berdasarkan tanggal tertentu maupun berdasarkan hari mingguan, untuk seluruh karyawan atau karyawan tertentu.
class HariLiburController extends Controller
{
    // Menentukan daftar jenis hari libur yang diizinkan.
    private const JENIS = ['Nasional', 'Operasional', 'Khusus', 'Rutin', 'Lainnya'];

    // Menentukan pola hari libur: berdasarkan tanggal tertentu atau berdasarkan hari dalam seminggu.
    private const POLA = [
        'tanggal_tertentu' => 'Tanggal Tertentu',
        'hari_mingguan' => 'Berdasarkan Hari',
    ];

    // Menentukan kolom yang diizinkan sebagai dasar pengurutan agar parameter sort dari pengguna tidak dapat memakai kolom di luar daftar.
    private const SORTABLE = ['tanggal_mulai', 'jenis_libur', 'karyawan'];

    // Menentukan nama bulan yang digunakan pada pencarian berdasarkan nama bulan.
    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    // Menampilkan daftar hari libur dalam bentuk tabel dengan fitur pencarian, filter jenis libur, pengurutan, dan navigasi halaman.
    public function index(Request $request): View
    {
        // Menentukan kolom dan arah pengurutan berdasarkan parameter permintaan, dengan nilai bawaan tanggal mulai terbaru.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'tanggal_mulai';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        // Mengambil data hari libur beserta informasi karyawan dan user.
        $query = HariLibur::with('karyawan.user')
            // Menyediakan pencarian berdasarkan keterangan, nama karyawan, hari, bulan, tahun, tanggal, dan penanda semua karyawan.
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $likeTerm = SearchTerm::like($term);
                $q->where(function ($q2) use ($term, $likeTerm) {
                    $q2->where('keterangan', 'like', $likeTerm)
                        ->orWhereHas('karyawan.user', fn ($q3) => $q3->where('nama', 'like', $likeTerm));

                    // Mencocokkan kata kunci dengan teks "semua karyawan" untuk menampilkan hari libur yang berlaku bagi seluruh karyawan.
                    if (mb_strlen($term) >= 3 && str_contains('semua karyawan', mb_strtolower($term))) {
                        $q2->orWhereNull('id_karyawan');
                    }

                    // Mencocokkan kata kunci dengan nama hari untuk pola hari mingguan.
                    $hariCocok = collect(HariLibur::HARI)->filter(fn ($label) => stripos($label, $term) !== false)->keys();
                    foreach ($hariCocok as $slug) {
                        $q2->orWhereJsonContains('daftar_hari_mingguan', $slug);
                    }

                    // Mencocokkan kata kunci dengan nama bulan pada tanggal mulai atau tanggal selesai.
                    $bulanCocok = collect(self::BULAN)->filter(fn ($label) => stripos($label, $term) !== false)->keys();
                    foreach ($bulanCocok as $bulanNum) {
                        $q2->orWhereMonth('tanggal_mulai', $bulanNum)
                            ->orWhereMonth('tanggal_selesai', $bulanNum);
                    }

                    // Mencocokkan kata kunci berupa angka dengan tahun (4 digit) atau tanggal (maksimal 2 digit).
                    if (ctype_digit($term) && $term !== '') {
                        if (strlen($term) === 4) {
                            $q2->orWhereYear('tanggal_mulai', $term)
                                ->orWhereYear('tanggal_selesai', $term);
                        } elseif (strlen($term) <= 2) {
                            $q2->orWhereDay('tanggal_mulai', $term)
                                ->orWhereDay('tanggal_selesai', $term);
                        }
                    }

                    // Mencocokkan kata kunci dengan format tanggal dd-mm-yyyy dan dd/mm/yyyy.
                    $q2->orWhereRaw("DATE_FORMAT(tanggal_mulai, '%d-%m-%Y') LIKE ?", [$likeTerm])
                        ->orWhereRaw("DATE_FORMAT(tanggal_mulai, '%d/%m/%Y') LIKE ?", [$likeTerm])
                        ->orWhereRaw("DATE_FORMAT(tanggal_selesai, '%d-%m-%Y') LIKE ?", [$likeTerm])
                        ->orWhereRaw("DATE_FORMAT(tanggal_selesai, '%d/%m/%Y') LIKE ?", [$likeTerm]);
                });
            })
            // Menyediakan filter berdasarkan jenis libur.
            ->when($request->filled('jenis_libur'), fn ($q) => $q->where('jenis_libur', $request->jenis_libur));

        // Mengurutkan berdasarkan nama karyawan melalui subquery pada tabel user, atau berdasarkan kolom lain secara langsung.
        if ($sort === 'karyawan') {
            $query->orderBy(
                Karyawan::join('user', 'user.id_user', '=', 'karyawan.id_user')
                    ->select('user.nama')
                    ->whereColumn('karyawan.id_karyawan', 'hari_libur.id_karyawan'),
                $dir
            );
        } else {
            $query->orderBy($sort, $dir);
        }
        // Menambahkan pengurutan tanggal mulai terbaru dan ID libur sebagai pengurutan lanjutan agar hasil konsisten.
        if ($sort !== 'tanggal_mulai') {
            $query->orderByDesc('tanggal_mulai');
        }
        $query->orderByDesc('id_libur');

        // Membagi data per 10 baris dan mempertahankan parameter pencarian serta pengurutan pada navigasi halaman.
        /** @var \Illuminate\Pagination\LengthAwarePaginator $hariLibur */
        $hariLibur = $query->paginate(10);
        $hariLibur = $hariLibur->withQueryString();

        // Menampilkan halaman daftar hari libur beserta daftar jenis libur dan kondisi pengurutan.
        return view('presensi.hari-libur', ['hariLibur' => $hariLibur, 'jenisList' => self::JENIS, 'sort' => $sort, 'dir' => $dir]);
    }

    // Menampilkan halaman detail hari libur terpilih.
    public function show(HariLibur $hari_libur): View
    {
        // Mengambil data hari libur beserta informasi karyawan dan user.
        $hari_libur->load('karyawan.user');

        return view('presensi.hari-libur-detail', [
            'item' => $hari_libur,
            'polaList' => self::POLA,
            'hariList' => HariLibur::HARI,
        ]);
    }

    // Menampilkan halaman form tambah hari libur beserta pilihan jenis, pola, hari, dan karyawan aktif.
    public function create(): View
    {
        return view('presensi.hari-libur-create', [
            'jenisList' => self::JENIS,
            'polaList' => self::POLA,
            'hariList' => HariLibur::HARI,
            'karyawan' => $this->daftarKaryawan(),
        ]);
    }

    // Menyimpan data hari libur baru setelah divalidasi, lalu menampilkan pesan sesuai kondisi data.
    public function store(Request $request): RedirectResponse
    {
        // Memastikan data hari libur valid dan tidak bentrok dengan data lain sebelum disimpan.
        $data = $this->validasi($request);

        // Menyimpan data hari libur ke dalam tabel hari libur.
        $baru = HariLibur::create($data);

        // Memeriksa apakah hari libur baru tertutupi oleh jenis libur lain yang lebih diprioritaskan pada tanggal yang beririsan.
        $tertutupi = $baru->tertutupiJenisLain();

        // Menyusun pesan hasil penyimpanan, termasuk informasi riwayat data yang pernah dihapus dan peringatan prioritas jenis libur.
        $riwayat = session()->pull('info_riwayat_libur');
        $pesan = 'Hari libur berhasil ditambahkan.';
        if ($riwayat) {
            $pesan .= ' ' . $riwayat;
        }
        if ($tertutupi) {
            $pesan .= " Perhatian: pada tanggal-tanggal yang beririsan, Hari Libur berjenis \"{$tertutupi}\" akan lebih diprioritaskan tampil di Rekap Presensi.";
        }
        // Menampilkan pesan informasi apabila terdapat catatan tambahan, atau pesan sukses apabila tidak ada.
        ($riwayat || $tertutupi) ? Toast::info($pesan) : Toast::success($pesan);

        // Mengarahkan pengguna ke halaman daftar hari libur setelah proses penyimpanan.
        return redirect()->route('hari-libur.index');
    }

    // Menampilkan halaman form ubah hari libur yang belum terjadi.
    public function edit(HariLibur $hari_libur): View
    {
        // Membatasi akses ubah: data hari libur yang sudah terjadi tidak dapat diubah.
        abort_if($hari_libur->sudahTerjadi(), 403, 'Data hari libur yang sudah terjadi tidak dapat diubah.');

        return view('presensi.hari-libur-edit', [
            'item' => $hari_libur,
            'jenisList' => self::JENIS,
            'polaList' => self::POLA,
            'hariList' => HariLibur::HARI,
            'karyawan' => $this->daftarKaryawan(),
        ]);
    }

    // Memperbarui data hari libur terpilih; data yang sedang berjalan hanya dapat diubah sebagian.
    public function update(Request $request, HariLibur $hari_libur): RedirectResponse
    {
        // Membatasi akses ubah: data hari libur yang sudah terjadi tidak dapat diubah.
        abort_if($hari_libur->sudahTerjadi(), 403, 'Data hari libur yang sudah terjadi tidak dapat diubah.');

        // Mengarahkan ke proses pembaruan terbatas apabila periode hari libur sedang berjalan.
        if ($hari_libur->sedangBerjalan()) {
            return $this->updateSedangBerjalan($request, $hari_libur);
        }

        // Memastikan data hari libur valid dan tidak bentrok dengan data lain (data ini dikecualikan dari pengecekan).
        $data = $this->validasi($request, $hari_libur);

        // Memperbarui data hari libur berdasarkan hasil validasi.
        $hari_libur->update($data);

        // Memeriksa apakah hari libur tertutupi oleh jenis libur lain yang lebih diprioritaskan pada tanggal yang beririsan.
        $tertutupi = $hari_libur->fresh()->tertutupiJenisLain();

        // Menyusun pesan hasil pembaruan, termasuk informasi riwayat data yang pernah dihapus dan peringatan prioritas jenis libur.
        $riwayat = session()->pull('info_riwayat_libur');
        $pesan = 'Hari libur berhasil diperbarui.';
        if ($riwayat) {
            $pesan .= ' ' . $riwayat;
        }
        if ($tertutupi) {
            $pesan .= " Perhatian: pada tanggal-tanggal yang beririsan, Hari Libur berjenis \"{$tertutupi}\" akan lebih diprioritaskan tampil di Rekap Presensi.";
        }
        // Menampilkan pesan informasi apabila terdapat catatan tambahan, atau pesan sukses apabila tidak ada.
        ($riwayat || $tertutupi) ? Toast::info($pesan) : Toast::success($pesan);

        // Mengarahkan pengguna ke halaman daftar hari libur setelah proses pembaruan.
        return redirect()->route('hari-libur.index');
    }

    // Memperbarui hari libur yang periodenya sedang berjalan dengan hanya mengizinkan perubahan jenis, keterangan, dan tanggal akhir.
    private function updateSedangBerjalan(Request $request, HariLibur $hariLibur): RedirectResponse
    {
        // Mengambil tanggal hari ini sebagai batas minimal tanggal akhir yang baru.
        $hariIni = Carbon::today()->toDateString();

        // Menangani hari libur berpola hari mingguan: tanggal akhir bersifat opsional dan dicek agar tidak menduplikasi data lain.
        if ($hariLibur->isHariMingguan()) {
            // Memastikan jenis libur valid, keterangan sesuai batas, dan tanggal akhir tidak lebih awal dari hari ini.
            $validated = $request->validate([
                'jenis_libur' => ['required', Rule::in(self::JENIS)],
                'keterangan' => ['nullable', 'string', 'max:255'],
                'sampai_tanggal' => ['nullable', 'date', "after_or_equal:{$hariIni}"],
            ]);
            $tanggalAkhirBaru = $validated['sampai_tanggal'] ?? null;

            // Memastikan perubahan tanggal akhir tidak menyebabkan data duplikat dengan hari libur mingguan lain.
            $duplikat = HariLibur::duplikatHariAktif(
                $hariLibur->id_karyawan,
                $hariLibur->daftar_hari_mingguan ?? [],
                $hariLibur->tanggal_mulai->toDateString(),
                $tanggalAkhirBaru,
                $hariLibur->id_libur
            );
            // Menolak proses dengan pesan validasi apabila ditemukan data hari mingguan yang duplikat.
            if ($duplikat) {
                throw ValidationException::withMessages([
                    'sampai_tanggal' => [$this->pesanDuplikatHari($duplikat, $hariLibur->tanggal_mulai->toDateString(), $tanggalAkhirBaru)],
                ]);
            }

            // Memperbarui jenis, keterangan, tanggal akhir, dan tipe akhir berulang hari libur mingguan.
            $hariLibur->update([
                'jenis_libur' => $validated['jenis_libur'],
                'keterangan' => $validated['keterangan'] ?? null,
                'tanggal_selesai' => $tanggalAkhirBaru,
                'tipe_akhir_berulang' => $tanggalAkhirBaru ? 'pilih_tanggal' : 'tidak_ditentukan',
            ]);

            // Menampilkan pesan sukses setelah hari libur berhasil diperbarui.
            Toast::success('Hari libur berhasil diperbarui.');

            return redirect()->route('hari-libur.index');
        }

        // Menangani hari libur berpola tanggal tertentu: tanggal selesai wajib diisi dan tidak boleh lebih awal dari hari ini.
        $validated = $request->validate([
            'jenis_libur' => ['required', Rule::in(self::JENIS)],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'tanggal_selesai' => ['required', 'date', "after_or_equal:{$hariIni}"],
        ]);
        $tanggalSelesaiBaru = $validated['tanggal_selesai'];

        // Memastikan perubahan tanggal selesai tidak menyebabkan data duplikat dengan hari libur lain pada tanggal yang sama.
        $duplikatAktif = HariLibur::duplikatTanggalAktif(
            $hariLibur->id_karyawan,
            $hariLibur->tanggal_mulai->toDateString(),
            $tanggalSelesaiBaru,
            $hariLibur->id_libur
        );
        // Menolak proses dengan pesan validasi yang menjelaskan cakupan data duplikat (semua karyawan atau karyawan ini).
        if ($duplikatAktif) {
            $keteranganCakupan = $duplikatAktif->id_karyawan === null
                ? 'berlaku untuk semua karyawan'
                : 'khusus untuk karyawan ini';

            throw ValidationException::withMessages([
                'tanggal_selesai' => ["Data hari libur dengan jenis {$duplikatAktif->jenis_libur} ({$keteranganCakupan}) pada tanggal tersebut sudah ada."],
            ]);
        }

        // Memperbarui jenis, keterangan, dan tanggal selesai hari libur berdasarkan hasil validasi.
        $hariLibur->update([
            'jenis_libur' => $validated['jenis_libur'],
            'keterangan' => $validated['keterangan'] ?? null,
            'tanggal_selesai' => $tanggalSelesaiBaru,
        ]);

        // Menampilkan pesan sukses setelah hari libur berhasil diperbarui.
        Toast::success('Hari libur berhasil diperbarui.');

        return redirect()->route('hari-libur.index');
    }

    // Menghapus data hari libur terpilih apabila belum terjadi dan belum berjalan.
    public function destroy(HariLibur $hari_libur): RedirectResponse
    {
        // Membatasi penghapusan: data hari libur yang sudah terjadi tidak dapat dihapus.
        abort_if($hari_libur->sudahTerjadi(), 403, 'Data hari libur yang sudah terjadi tidak dapat dihapus.');
        // Membatasi penghapusan: periode yang sudah berjalan tidak dapat dihapus, dan pengguna diarahkan mengubah tanggal akhirnya.
        abort_if($hari_libur->sedangBerjalan(), 403, 'Periode hari libur yang sudah berjalan tidak dapat dihapus. Ubah tanggal akhirnya (Tanggal Selesai/Sampai Tanggal) apabila ingin mengakhirinya lebih awal.');

        // Menghapus data hari libur dari tabel hari libur.
        $hari_libur->delete();

        // Menampilkan pesan sukses setelah hari libur berhasil dihapus.
        Toast::success('Hari libur berhasil dihapus. Rekap Presensi bulanan tidak lagi menampilkan status Libur untuk periode ini.');

        return redirect()->route('hari-libur.index');
    }

    // Memvalidasi input hari libur untuk proses tambah maupun ubah, serta menyusun data yang siap disimpan sesuai pola libur.
    private function validasi(Request $request, ?HariLibur $hariLibur = null): array
    {
        // Memastikan karyawan, pola, jenis, keterangan, serta tanggal atau hari mingguan terisi sesuai pola yang dipilih dan berlaku mulai setelah hari ini.
        $validated = $request->validate([
            'id_karyawan' => ['nullable', 'exists:karyawan,id_karyawan'],
            'pola_libur' => ['required', Rule::in(array_keys(self::POLA))],
            'jenis_libur' => ['required', Rule::in(self::JENIS)],
            'keterangan' => ['nullable', 'string', 'max:255'],

            'tanggal_mulai' => ['required_if:pola_libur,tanggal_tertentu', 'nullable', 'date', 'after:today'],
            'tanggal_selesai' => ['required_if:pola_libur,tanggal_tertentu', 'nullable', 'date', 'after_or_equal:tanggal_mulai'],

            'hari_libur' => ['required_if:pola_libur,hari_mingguan', 'array', 'min:1'],
            'hari_libur.*' => [Rule::in(array_keys(HariLibur::HARI))],
            'mulai_berlaku' => ['required_if:pola_libur,hari_mingguan', 'nullable', 'date', 'after:today'],
            'sampai_tanggal' => ['nullable', 'date', 'after_or_equal:mulai_berlaku'],
        ]);

        // Menentukan karyawan (kosong berarti semua karyawan) dan ID data yang dikecualikan dari pengecekan duplikat.
        $idKaryawan = $validated['id_karyawan'] ?? null;
        $kecuali = $hariLibur?->id_libur;

        // Menangani pola hari mingguan: memeriksa data duplikat dan presensi kehadiran yang akan tertindih sebelum menyusun data.
        if ($validated['pola_libur'] === 'hari_mingguan') {
            $daftarHari = array_values($validated['hari_libur']);
            $mulaiBerlaku = $validated['mulai_berlaku'];
            $sampaiTanggal = $validated['sampai_tanggal'] ?? null;
            $tipeAkhirBerulang = $sampaiTanggal ? 'pilih_tanggal' : 'tidak_ditentukan';

            // Memastikan tidak ada hari libur mingguan lain yang duplikat atau beririsan pada hari dan periode yang sama.
            $duplikat = HariLibur::duplikatHariAktif($idKaryawan, $daftarHari, $mulaiBerlaku, $sampaiTanggal, $kecuali);
            if ($duplikat) {
                throw ValidationException::withMessages([
                    'hari_libur' => [$this->pesanDuplikatHari($duplikat, $mulaiBerlaku, $sampaiTanggal)],
                ]);
            }

            // Memastikan tidak ada presensi kehadiran pada periode tersebut yang akan tertindih oleh hari libur.
            $presensiTertindih = HariLibur::presensiTertindihHari($idKaryawan, $daftarHari, $mulaiBerlaku, $sampaiTanggal);
            if ($presensiTertindih) {
                throw ValidationException::withMessages([
                    'mulai_berlaku' => ["Tidak dapat disimpan: sudah ada data presensi kehadiran pada {$presensiTertindih->tanggal->translatedFormat('d M Y')} yang akan tertindih oleh hari libur ini."],
                ]);
            }

            // Mengembalikan data hari libur berpola hari mingguan yang siap disimpan.
            return [
                'id_karyawan' => $idKaryawan,
                'pola_libur' => 'hari_mingguan',
                'jenis_libur' => $validated['jenis_libur'],
                'keterangan' => $validated['keterangan'] ?? null,
                'tanggal_mulai' => $mulaiBerlaku,
                'tanggal_selesai' => $sampaiTanggal,
                'daftar_hari_mingguan' => $daftarHari,
                'tipe_akhir_berulang' => $tipeAkhirBerulang,
            ];
        }

        // Menangani pola tanggal tertentu: mengambil tanggal mulai dan tanggal selesai hasil validasi.
        $mulai = $validated['tanggal_mulai'];
        $selesai = $validated['tanggal_selesai'];

        // Memastikan tidak ada hari libur lain yang duplikat pada rentang tanggal yang sama.
        $duplikatAktif = HariLibur::duplikatTanggalAktif($idKaryawan, $mulai, $selesai, $kecuali);
        if ($duplikatAktif) {
            $keteranganCakupan = $duplikatAktif->id_karyawan === null
                ? 'berlaku untuk semua karyawan'
                : 'khusus untuk karyawan ini';

            throw ValidationException::withMessages([
                'tanggal_mulai' => ["Data hari libur dengan jenis {$duplikatAktif->jenis_libur} ({$keteranganCakupan}) pada tanggal tersebut sudah ada."],
            ]);
        }

        // Memastikan tidak ada presensi kehadiran pada rentang tanggal tersebut yang akan tertindih oleh hari libur.
        $presensiTertindih = HariLibur::presensiTertindihTanggal($idKaryawan, $mulai, $selesai);
        if ($presensiTertindih) {
            throw ValidationException::withMessages([
                'tanggal_mulai' => ["Tidak dapat disimpan: sudah ada data presensi kehadiran pada {$presensiTertindih->tanggal->translatedFormat('d M Y')} yang akan tertindih oleh hari libur ini."],
            ]);
        }

        // Memeriksa data hari libur pada tanggal yang sama yang pernah dihapus; pengguna diminta konfirmasi, atau informasi riwayat disimpan sementara untuk pesan berikutnya.
        $riwayatTerhapus = HariLibur::riwayatTanggalTerhapus($idKaryawan, $mulai, $selesai);
        if ($riwayatTerhapus && $request->input('konfirmasi_duplikat') !== '1') {
            throw ValidationException::withMessages([
                'konfirmasi_tanggal' => ["Data hari libur pada tanggal tersebut pernah digunakan dan telah dihapus. Jenis libur: {$riwayatTerhapus->jenis_libur}."],
            ]);
        }
        if ($riwayatTerhapus) {
            session()->flash(
                'info_riwayat_libur',
                "Data hari libur pada tanggal tersebut pernah digunakan dan telah dihapus. Jenis libur: {$riwayatTerhapus->jenis_libur}."
            );
        }

        // Mengembalikan data hari libur berpola tanggal tertentu yang siap disimpan.
        return [
            'id_karyawan' => $idKaryawan,
            'pola_libur' => 'tanggal_tertentu',
            'jenis_libur' => $validated['jenis_libur'],
            'keterangan' => $validated['keterangan'] ?? null,
            'tanggal_mulai' => $mulai,
            'tanggal_selesai' => $selesai,
            'daftar_hari_mingguan' => null,
            'tipe_akhir_berulang' => null,
        ];
    }

    // Menyusun pesan duplikat hari libur mingguan sesuai kondisi: tanpa tanggal akhir, periode yang sama persis, atau periode yang beririsan.
    private function pesanDuplikatHari(HariLibur $duplikat, string $mulaiBerlakuBaru, ?string $sampaiTanggalBaru): string
    {
        if (! $duplikat->tanggal_selesai) {
            return 'Data hari libur karyawan pada hari tersebut sudah ada.';
        }

        $periodeSamaPersis = $duplikat->tanggal_mulai->toDateString() === $mulaiBerlakuBaru
            && $sampaiTanggalBaru === $duplikat->tanggal_selesai->toDateString();
        if ($periodeSamaPersis) {
            return 'Data hari libur karyawan pada periode tersebut sudah ada.';
        }

        return 'Data hari libur karyawan pada periode tersebut sudah ada atau beririsan dengan data sebelumnya.';
    }

    // Mengambil daftar karyawan aktif beserta informasi user, diurutkan berdasarkan nama.
    private function daftarKaryawan()
    {
        return Karyawan::with('user')
            ->whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            ->get()
            ->sortBy(fn ($k) => $k->user->nama)
            ->values();
    }
}