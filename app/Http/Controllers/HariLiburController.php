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

// Digunakan untuk mengelola data Hari Libur, meliputi daftar, tambah, ubah, dan hapus aturan libur baik pola Tanggal Tertentu maupun Hari Mingguan.
class HariLiburController extends Controller
{
    // Menentukan daftar jenis libur yang dapat dipilih.
    private const JENIS = ['Nasional', 'Operasional', 'Khusus', 'Rutin', 'Lainnya'];

    // Menentukan daftar pola libur yang dapat dipilih beserta labelnya.
    private const POLA = [
        'tanggal_tertentu' => 'Tanggal Tertentu',
        'hari_mingguan' => 'Berdasarkan Hari',
    ];

    // Menentukan daftar kolom yang diizinkan untuk pengurutan data pada halaman daftar Hari Libur.
    private const SORTABLE = ['tanggal_mulai', 'jenis_libur', 'karyawan'];

    // Menentukan nama bulan dalam Bahasa Indonesia (1-12), dipakai untuk pencocokan pencarian "q" berdasarkan nama bulan.
    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    // Menampilkan daftar Hari Libur dengan dukungan pencarian multi-kriteria (keterangan, nama karyawan, nama hari, nama bulan, tahun, tanggal, dan frasa "Semua Karyawan"), filter jenis libur, pengurutan, dan pagination.
    public function index(Request $request): View
    {
        // Menentukan kolom dan arah pengurutan berdasarkan input pengguna, dengan nilai default tanggal_mulai menurun.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'tanggal_mulai';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        // Mengambil data Hari Libur beserta relasi karyawan, disaring berdasarkan kata kunci pencarian dan jenis libur jika diisi.
        $query = HariLibur::with('karyawan.user')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                // Karakter wildcard LIKE ('%' dan '_') di-escape lebih dulu lewat SearchTerm::like() agar
                // diperlakukan sebagai karakter literal, bukan wildcard SQL (lihat Temuan #4 laporan pengujian).
                $likeTerm = SearchTerm::like($term);
                $q->where(function ($q2) use ($term, $likeTerm) {
                    $q2->where('keterangan', 'like', $likeTerm)
                        ->orWhereHas('karyawan.user', fn ($q3) => $q3->where('nama', 'like', $likeTerm));

                    // Menangani pencocokan kata kunci terhadap frasa "Semua Karyawan", untuk baris libur yang
                    // berlaku umum (id_karyawan kosong). Panjang kata kunci dibatasi minimal 3 karakter untuk
                    // mengurangi false-positive: sebelumnya str_contains() dijalankan tanpa batas panjang,
                    // sehingga kata kunci pendek generik (mis. huruf tunggal "a"/"u"/"s") ikut mencocokkan SEMUA
                    // baris libur umum meski tidak relevan dengan yang dicari admin (lihat Temuan W4 laporan
                    // pengujian).
                    if (mb_strlen($term) >= 3 && str_contains('semua karyawan', mb_strtolower($term))) {
                        $q2->orWhereNull('id_karyawan');
                    }

                    // Menangani pencocokan kata kunci terhadap nama hari (pola Hari Mingguan) yang mengandung kata kunci tsb.
                    $hariCocok = collect(HariLibur::HARI)->filter(fn ($label) => stripos($label, $term) !== false)->keys();
                    foreach ($hariCocok as $slug) {
                        $q2->orWhereJsonContains('daftar_hari_mingguan', $slug);
                    }

                    // Menangani pencocokan kata kunci terhadap nama bulan, dicek pada tanggal_mulai maupun tanggal_selesai.
                    $bulanCocok = collect(self::BULAN)->filter(fn ($label) => stripos($label, $term) !== false)->keys();
                    foreach ($bulanCocok as $bulanNum) {
                        $q2->orWhereMonth('tanggal_mulai', $bulanNum)
                            ->orWhereMonth('tanggal_selesai', $bulanNum);
                    }

                    // Menangani pencocokan kata kunci berupa angka, dicek sebagai tahun (4 digit) atau tanggal dalam bulan (1-31).
                    if (ctype_digit($term) && $term !== '') {
                        if (strlen($term) === 4) {
                            $q2->orWhereYear('tanggal_mulai', $term)
                                ->orWhereYear('tanggal_selesai', $term);
                        } elseif (strlen($term) <= 2) {
                            $q2->orWhereDay('tanggal_mulai', $term)
                                ->orWhereDay('tanggal_selesai', $term);
                        }
                    }

                    // Menangani pencocokan kata kunci terhadap beberapa format tanggal lengkap yang mungkin diketik pengguna.
                    $q2->orWhereRaw("DATE_FORMAT(tanggal_mulai, '%d-%m-%Y') LIKE ?", [$likeTerm])
                        ->orWhereRaw("DATE_FORMAT(tanggal_mulai, '%d/%m/%Y') LIKE ?", [$likeTerm])
                        ->orWhereRaw("DATE_FORMAT(tanggal_selesai, '%d-%m-%Y') LIKE ?", [$likeTerm])
                        ->orWhereRaw("DATE_FORMAT(tanggal_selesai, '%d/%m/%Y') LIKE ?", [$likeTerm]);
                });
            })
            ->when($request->filled('jenis_libur'), fn ($q) => $q->where('jenis_libur', $request->jenis_libur));

        // Menentukan cara pengurutan berdasarkan kolom yang dipilih: kolom "karyawan" diurutkan lewat subquery karena namanya berasal dari tabel relasi, kolom lain diurutkan langsung.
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
        // Menambahkan pengurutan tanggal_mulai menurun sebagai kriteria kedua ketika pengurutan utama bukan berdasarkan tanggal_mulai.
        if ($sort !== 'tanggal_mulai') {
            $query->orderByDesc('tanggal_mulai');
        }
        $query->orderByDesc('id_libur');

        /** @var \Illuminate\Pagination\LengthAwarePaginator $hariLibur */
        $hariLibur = $query->paginate(10);
        $hariLibur = $hariLibur->withQueryString();

        return view('presensi.hari-libur', ['hariLibur' => $hariLibur, 'jenisList' => self::JENIS, 'sort' => $sort, 'dir' => $dir]);
    }

    // Menampilkan halaman detail satu aturan Hari Libur beserta tombol Edit/Hapus, yang hanya ditampilkan
    // apabila hari libur ini belum sepenuhnya terjadi (lihat HariLibur::sudahTerjadi()).
    public function show(HariLibur $hari_libur): View
    {
        $hari_libur->load('karyawan.user');

        return view('presensi.hari-libur-detail', [
            'item' => $hari_libur,
            'polaList' => self::POLA,
            'hariList' => HariLibur::HARI,
        ]);
    }

    // Menampilkan halaman form tambah Hari Libur beserta daftar jenis, pola, hari, dan daftar karyawan aktif.
    public function create(): View
    {
        return view('presensi.hari-libur-create', [
            'jenisList' => self::JENIS,
            'polaList' => self::POLA,
            'hariList' => HariLibur::HARI,
            'karyawan' => $this->daftarKaryawan(),
        ]);
    }

    // Menangani proses penyimpanan data Hari Libur baru setelah data tervalidasi, termasuk pengecekan duplikat dan riwayat data yang pernah dihapus.
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validasi($request);

        // Menyimpan data Hari Libur baru ke dalam database.
        $baru = HariLibur::create($data);

        // Memberi peringatan dini (bukan penolakan) apabila Hari Libur yang baru saja disimpan akan sepenuhnya
        // "tertutupi" oleh Hari Libur lain yang prioritasnya lebih tinggi (lihat HariLibur::tertutupiJenisLain()
        // dan CATATAN PERUBAHAN ATURAN di atas model HariLibur) - sebelumnya method ini sudah ditulis namun
        // tidak pernah benar-benar dipanggil dari mana pun (perbaikan kode tidak terpakai).
        $tertutupi = $baru->tertutupiJenisLain();

        // Menampilkan pesan sukses; apabila tanggal ini pernah dipakai lalu dihapus, gabungkan dengan info riwayat tsb (lihat validasi()).
        $riwayat = session()->pull('info_riwayat_libur');
        $pesan = 'Hari libur berhasil ditambahkan.';
        if ($riwayat) {
            $pesan .= ' ' . $riwayat;
        }
        if ($tertutupi) {
            $pesan .= " Perhatian: pada tanggal-tanggal yang beririsan, Hari Libur berjenis \"{$tertutupi}\" akan lebih diprioritaskan tampil di Rekap Presensi.";
        }
        ($riwayat || $tertutupi) ? Toast::info($pesan) : Toast::success($pesan);

        return redirect()->route('hari-libur.index');
    }

    // Menampilkan halaman form edit Hari Libur beserta daftar jenis, pola, hari, dan daftar karyawan aktif. Ditolak apabila hari libur ini sudah sepenuhnya terjadi (hanya bisa dilihat detailnya).
    public function edit(HariLibur $hari_libur): View
    {
        abort_if($hari_libur->sudahTerjadi(), 403, 'Data hari libur yang sudah terjadi tidak dapat diubah.');

        return view('presensi.hari-libur-edit', [
            'item' => $hari_libur,
            'jenisList' => self::JENIS,
            'polaList' => self::POLA,
            'hariList' => HariLibur::HARI,
            'karyawan' => $this->daftarKaryawan(),
        ]);
    }

    // Menangani proses pembaruan data Hari Libur setelah data tervalidasi, termasuk pengecekan duplikat (mengecualikan baris ini sendiri) dan riwayat data yang pernah dihapus. Ditolak apabila hari libur ini sudah sepenuhnya terjadi (hanya bisa dilihat detailnya).
    // Untuk aturan yang periodenya sudah mulai berjalan (lihat HariLibur::sedangBerjalan()) - berlaku untuk kedua
    // pola - hanya Jenis Libur, Keterangan, dan tanggal akhirnya saja (Tanggal Selesai untuk pola Tanggal
    // Tertentu, Sampai Tanggal untuk pola Hari Mingguan) yang boleh diubah; field lain (Karyawan, Pola Libur,
    // Hari Libur, Mulai Berlaku/Tanggal Mulai) diabaikan sepenuhnya di sisi server (bukan sekadar disembunyikan
    // di form) karena sebagian tanggal dalam periode ini sudah terekap di Rekap Presensi.
    // Tanggal akhir yang baru wajib mulai dari hari ini ke depan (tidak boleh mundur ke masa lalu, supaya bagian
    // periode yang sudah lewat dan sudah terekap tidak ikut berubah), dan tetap dicek terhadap aturan aktif lain
    // yang beririsan agar tidak menimbulkan duplikat/ambiguitas jenis libur pada Rekap Presensi.
    public function update(Request $request, HariLibur $hari_libur): RedirectResponse
    {
        abort_if($hari_libur->sudahTerjadi(), 403, 'Data hari libur yang sudah terjadi tidak dapat diubah.');

        if ($hari_libur->sedangBerjalan()) {
            return $this->updateSedangBerjalan($request, $hari_libur);
        }

        $data = $this->validasi($request, $hari_libur);

        // Memperbarui data Hari Libur dengan data yang sudah divalidasi.
        $hari_libur->update($data);

        // Peringatan dini yang sama seperti pada store() - lihat penjelasan lengkap di sana.
        $tertutupi = $hari_libur->fresh()->tertutupiJenisLain();

        // Menampilkan pesan sukses; apabila tanggal ini pernah dipakai lalu dihapus, gabungkan dengan info riwayat tsb (lihat validasi()).
        $riwayat = session()->pull('info_riwayat_libur');
        $pesan = 'Hari libur berhasil diperbarui.';
        if ($riwayat) {
            $pesan .= ' ' . $riwayat;
        }
        if ($tertutupi) {
            $pesan .= " Perhatian: pada tanggal-tanggal yang beririsan, Hari Libur berjenis \"{$tertutupi}\" akan lebih diprioritaskan tampil di Rekap Presensi.";
        }
        ($riwayat || $tertutupi) ? Toast::info($pesan) : Toast::success($pesan);

        return redirect()->route('hari-libur.index');
    }

    // Menangani pembaruan KHUSUS untuk aturan Hari Libur yang periodenya sudah sedang berjalan (lihat
    // HariLibur::sedangBerjalan()): hanya Jenis Libur, Keterangan, dan tanggal akhirnya yang boleh diubah,
    // dengan batas bawah hari ini (bukan tanggal_mulai) khusus untuk tanggal akhir, supaya bagian periode yang
    // sudah lewat dan sudah terekap di Rekap Presensi tidak ikut berubah, dan tetap dicek terhadap aturan aktif
    // lain yang beririsan agar tidak menimbulkan duplikat/ambiguitas jenis libur. Field-field lain (karyawan,
    // pola libur, hari, tanggal mulai/mulai berlaku) TIDAK diproses sama sekali di sini, apa pun isi
    // request-nya, sehingga tidak bisa diubah lewat jalur mana pun selama kondisi ini.
    private function updateSedangBerjalan(Request $request, HariLibur $hariLibur): RedirectResponse
    {
        $hariIni = Carbon::today()->toDateString();

        // Menangani pola Hari Mingguan: field akhirnya "Sampai Tanggal", bersifat opsional (kosong berarti
        // pola berlaku terus-menerus tanpa batas akhir).
        if ($hariLibur->isHariMingguan()) {
            $validated = $request->validate([
                'jenis_libur' => ['required', Rule::in(self::JENIS)],
                'keterangan' => ['nullable', 'string', 'max:255'],
                'sampai_tanggal' => ['nullable', 'date', "after_or_equal:{$hariIni}"],
            ]);
            $tanggalAkhirBaru = $validated['sampai_tanggal'] ?? null;

            // Menolak apabila periode hasil perpanjangan/pemendekan ini beririsan dengan aturan Hari Mingguan
            // aktif lain (hari yang sama, cakupan karyawan yang sama/silang) - lihat Temuan #2 laporan pengujian
            // sebelumnya, agar tidak muncul ambiguitas jenis libur baru akibat perubahan ini.
            $duplikat = HariLibur::duplikatHariAktif(
                $hariLibur->id_karyawan,
                $hariLibur->daftar_hari_mingguan ?? [],
                $hariLibur->tanggal_mulai->toDateString(),
                $tanggalAkhirBaru,
                $hariLibur->id_libur
            );
            if ($duplikat) {
                throw ValidationException::withMessages([
                    'sampai_tanggal' => [$this->pesanDuplikatHari($duplikat, $hariLibur->tanggal_mulai->toDateString(), $tanggalAkhirBaru)],
                ]);
            }

            $hariLibur->update([
                'jenis_libur' => $validated['jenis_libur'],
                'keterangan' => $validated['keterangan'] ?? null,
                'tanggal_selesai' => $tanggalAkhirBaru,
                'tipe_akhir_berulang' => $tanggalAkhirBaru ? 'pilih_tanggal' : 'tidak_ditentukan',
            ]);

            Toast::success('Hari libur berhasil diperbarui.');

            return redirect()->route('hari-libur.index');
        }

        // Menangani pola Tanggal Tertentu: field akhirnya "Tanggal Selesai", bersifat wajib diisi (pola ini
        // selalu memiliki rentang tanggal yang jelas, tidak mengenal "berlaku terus-menerus").
        $validated = $request->validate([
            'jenis_libur' => ['required', Rule::in(self::JENIS)],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'tanggal_selesai' => ['required', 'date', "after_or_equal:{$hariIni}"],
        ]);
        $tanggalSelesaiBaru = $validated['tanggal_selesai'];

        // Menolak apabila rentang hasil perpanjangan/pemendekan ini beririsan dengan aturan Tanggal Tertentu
        // aktif lain (cakupan karyawan yang sama/silang), dengan alasan yang sama seperti di atas.
        $duplikatAktif = HariLibur::duplikatTanggalAktif(
            $hariLibur->id_karyawan,
            $hariLibur->tanggal_mulai->toDateString(),
            $tanggalSelesaiBaru,
            $hariLibur->id_libur
        );
        if ($duplikatAktif) {
            $keteranganCakupan = $duplikatAktif->id_karyawan === null
                ? 'berlaku untuk semua karyawan'
                : 'khusus untuk karyawan ini';

            throw ValidationException::withMessages([
                'tanggal_selesai' => ["Data hari libur dengan jenis {$duplikatAktif->jenis_libur} ({$keteranganCakupan}) pada tanggal tersebut sudah ada."],
            ]);
        }

        $hariLibur->update([
            'jenis_libur' => $validated['jenis_libur'],
            'keterangan' => $validated['keterangan'] ?? null,
            'tanggal_selesai' => $tanggalSelesaiBaru,
        ]);

        Toast::success('Hari libur berhasil diperbarui.');

        return redirect()->route('hari-libur.index');
    }

    // Menghapus satu aturan Hari Libur. HANYA BOLEH dihapus selama BELUM TERJADI SAMA SEKALI (belum mulai
    // berjalan - lihat HariLibur::bisaDihapus()); ditolak baik untuk yang sudah sepenuhnya terjadi maupun yang
    // sedang berjalan. Penghapusan ini soft delete (data tidak benar-benar hilang dari database, sehingga
    // riwayatnya masih bisa dideteksi lewat HariLibur::riwayatTanggalTerhapus() apabila admin menambahkan lagi
    // hari libur pada tanggal yang sama nantinya), NAMUN karena baris ini belum pernah mulai berjalan sama
    // sekali, penghapusannya bersih: tidak ada satu pun tanggalnya yang sudah terekap sebagai Libur di Rekap
    // Presensi, sehingga begitu dihapus, Rekap Presensi bulan terkait langsung tidak lagi menampilkan status
    // Libur untuk tanggal-tanggal tsb (lihat HariLibur::cariCocokDenganTanggal(), yang selalu mengabaikan data
    // yang sudah dihapus tanpa pengecualian).
    public function destroy(HariLibur $hari_libur): RedirectResponse
    {
        abort_if($hari_libur->sudahTerjadi(), 403, 'Data hari libur yang sudah terjadi tidak dapat dihapus.');
        abort_if($hari_libur->sedangBerjalan(), 403, 'Periode hari libur yang sudah berjalan tidak dapat dihapus. Ubah tanggal akhirnya (Tanggal Selesai/Sampai Tanggal) apabila ingin mengakhirinya lebih awal.');

        // Menghapus (soft delete) data Hari Libur dari database.
        $hari_libur->delete();

        // Menampilkan pesan sukses sekaligus menegaskan bahwa rekap presensi bulanan kini bersih (tidak ada status Libur untuk periode ini).
        Toast::success('Hari libur berhasil dihapus. Rekap Presensi bulanan tidak lagi menampilkan status Libur untuk periode ini.');

        // Mengarahkan kembali ke halaman daftar Hari Libur (bukan back()), supaya admin selalu kembali ke
        // halaman navbar Hari Libur setelah penghapusan berhasil, terlepas dari halaman asal request ini.
        return redirect()->route('hari-libur.index');
    }

    // Memvalidasi data form Hari Libur sesuai pola yang dipilih (Tanggal Tertentu atau Hari Mingguan), mengecek duplikat/irisan
    // periode sesuai, lalu menyusun data akhir yang siap disimpan. $hariLibur diisi saat proses ubah
    // (edit) agar baris itu sendiri dikecualikan dari pengecekan duplikat.
    private function validasi(Request $request, ?HariLibur $hariLibur = null): array
    {
        // Memastikan data valid sesuai pola libur yang dipilih: pola Tanggal Tertentu mewajibkan rentang tanggal, pola Hari Mingguan mewajibkan karyawan, daftar hari, dan tanggal mulai berlaku. Sampai Tanggal untuk pola Hari Mingguan bersifat opsional: jika kosong, pola berlaku terus-menerus tanpa batas akhir.
        // Tanggal Mulai/Mulai Berlaku WAJIB setelah hari ini ('after:today'): validasi ini dipakai bersama oleh
        // store() (data baru) dan update() untuk baris yang masih "belum terjadi" (lihat HariLibur::validasi()
        // hanya dipanggil pada kedua jalur tsb, TIDAK pada updateSedangBerjalan()), sehingga sebuah Hari Libur
        // tidak akan pernah bisa dibuat/diedit langsung menjadi berstatus "sedang terjadi" atau "sudah terjadi" -
        // begitu tersimpan, baris itu terjamin masih "belum terjadi" dan karenanya masih bisa diedit/dihapus
        // penuh. Tanpa batas ini, admin bisa salah ketik tanggal mulai ke masa lalu dan baris tsb langsung
        // terkunci permanen (tidak bisa diedit/dihapus lagi - lihat HariLiburController::edit()/update()/destroy()).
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

        $idKaryawan = $validated['id_karyawan'] ?? null;
        $kecuali = $hariLibur?->id_libur;

        // Menyusun data akhir untuk pola Hari Mingguan, memetakan field form ke kolom tanggal_mulai/tanggal_selesai dan daftar_hari_mingguan. Tipe akhir berulang ditentukan otomatis dari terisi/tidaknya Sampai Tanggal.
        if ($validated['pola_libur'] === 'hari_mingguan') {
            $daftarHari = array_values($validated['hari_libur']);
            $mulaiBerlaku = $validated['mulai_berlaku'];
            $sampaiTanggal = $validated['sampai_tanggal'] ?? null;
            $tipeAkhirBerulang = $sampaiTanggal ? 'pilih_tanggal' : 'tidak_ditentukan';

            // Menolak apabila karyawan (atau "Semua Karyawan") dan salah satu harinya sama dengan data aktif lain yang
            // periode berlakunya beririsan. Pengecekan ini kini MELIPUTI CAKUPAN SILANG (umum vs spesifik dan
            // sebaliknya), bukan hanya cakupan yang sama persis - lihat HariLibur::terapkanCakupanKaryawan()
            // dan Temuan #2 laporan pengujian.
            $duplikat = HariLibur::duplikatHariAktif($idKaryawan, $daftarHari, $mulaiBerlaku, $sampaiTanggal, $kecuali);
            if ($duplikat) {
                throw ValidationException::withMessages([
                    'hari_libur' => [$this->pesanDuplikatHari($duplikat, $mulaiBerlaku, $sampaiTanggal)],
                ]);
            }

            // Menolak apabila periode ini (pada hari-hari yang dipilih) akan menindih data presensi kehadiran
            // yang sudah terjadi (tanggal sudah lewat atau hari ini) - Hari Libur tidak boleh menimpa riwayat
            // presensi yang sudah tercatat menjadi status Libur secara retroaktif.
            $presensiTertindih = HariLibur::presensiTertindihHari($idKaryawan, $daftarHari, $mulaiBerlaku, $sampaiTanggal);
            if ($presensiTertindih) {
                throw ValidationException::withMessages([
                    'mulai_berlaku' => ["Tidak dapat disimpan: sudah ada data presensi kehadiran pada {$presensiTertindih->tanggal->translatedFormat('d M Y')} yang akan tertindih oleh hari libur ini."],
                ]);
            }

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

        // Menyusun data akhir untuk pola Tanggal Tertentu, dengan kolom khusus pola Hari Mingguan dikosongkan.
        $mulai = $validated['tanggal_mulai'];
        $selesai = $validated['tanggal_selesai'];

        // Menolak apabila tanggal ini beririsan dengan data aktif lain, MELIPUTI CAKUPAN SILANG (mis. Hari Libur
        // umum untuk semua karyawan dibandingkan juga terhadap Hari Libur spesifik milik karyawan tertentu pada
        // tanggal yang sama, dan sebaliknya) - lihat HariLibur::terapkanCakupanKaryawan() dan Temuan #2 laporan
        // pengujian. Sebelumnya kedua cakupan ini hanya dibandingkan secara eksklusif, sehingga duplikat lintas
        // cakupan tidak pernah terdeteksi dan menyebabkan jenis/nama libur yang tampil ke pengguna bisa
        // berubah-ubah tanpa alasan yang terlihat.
        $duplikatAktif = HariLibur::duplikatTanggalAktif($idKaryawan, $mulai, $selesai, $kecuali);
        if ($duplikatAktif) {
            // Hasil duplikatAktif hanya mungkin bercakupan umum (id_karyawan null) atau spesifik milik karyawan
            // yang sama persis dengan $idKaryawan (lihat filter pada terapkanCakupanKaryawan()), sehingga dua
            // kondisi berikut sudah mencakup seluruh kemungkinan.
            $keteranganCakupan = $duplikatAktif->id_karyawan === null
                ? 'berlaku untuk semua karyawan'
                : 'khusus untuk karyawan ini';

            throw ValidationException::withMessages([
                'tanggal_mulai' => ["Data hari libur dengan jenis {$duplikatAktif->jenis_libur} ({$keteranganCakupan}) pada tanggal tersebut sudah ada."],
            ]);
        }

        // Menolak apabila rentang ini akan menindih data presensi kehadiran yang sudah terjadi (tanggal sudah
        // lewat atau hari ini) - Hari Libur tidak boleh menimpa riwayat presensi yang sudah tercatat menjadi
        // status Libur secara retroaktif.
        $presensiTertindih = HariLibur::presensiTertindihTanggal($idKaryawan, $mulai, $selesai);
        if ($presensiTertindih) {
            throw ValidationException::withMessages([
                'tanggal_mulai' => ["Tidak dapat disimpan: sudah ada data presensi kehadiran pada {$presensiTertindih->tanggal->translatedFormat('d M Y')} yang akan tertindih oleh hari libur ini."],
            ]);
        }

        // Mengecek riwayat data yang pernah dipakai pada tanggal ini lalu dihapus. Sebelumnya penemuan ini hanya
        // ditampilkan sebagai info tanpa pernah benar-benar meminta konfirmasi admin (dialog "Tanggal ini pernah
        // digunakan" pada partial form sebelumnya adalah TAMPILAN MATI: tidak ada validasi server yang memicu
        // key error 'konfirmasi_tanggal' dan input 'konfirmasi_duplikat' tidak pernah dibaca - lihat Temuan W1
        // laporan pengujian). Sekarang benar-benar ditolak dulu (memicu dialog konfirmasi di sisi form) SELAMA
        // admin belum menekan "Ya, tetap simpan" (yang mengisi konfirmasi_duplikat='1' lalu mengirim ulang form);
        // begitu dikonfirmasi, penyimpanan tetap dilanjutkan disertai info riwayat tsb seperti semula.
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

    // Menyusun pesan penolakan untuk duplikat pola Hari Mingguan.
    // periode lama tanpa batas akhir atau sudah terlewat, periode identik, atau periode beririsan sebagian.
    private function pesanDuplikatHari(HariLibur $duplikat, string $mulaiBerlakuBaru, ?string $sampaiTanggalBaru): string
    {
        // Menangani kondisi data lama tanpa batas akhir (Sampai: Tidak Ditentukan) — periode baru pasti beririsan berapa pun isinya.
        if (! $duplikat->tanggal_selesai) {
            return 'Data hari libur karyawan pada hari tersebut sudah ada.';
        }

        // Menangani kondisi periode baru persis sama dengan periode data lama.
        $periodeSamaPersis = $duplikat->tanggal_mulai->toDateString() === $mulaiBerlakuBaru
            && $sampaiTanggalBaru === $duplikat->tanggal_selesai->toDateString();
        if ($periodeSamaPersis) {
            return 'Data hari libur karyawan pada periode tersebut sudah ada.';
        }

        // Menangani sisa kondisi: periode baru beririsan sebagian dengan periode data lama.
        return 'Data hari libur karyawan pada periode tersebut sudah ada atau beririsan dengan data sebelumnya.';
    }

    // Mengambil daftar karyawan berstatus aktif beserta data user-nya, diurutkan berdasarkan nama, dipakai untuk mengisi pilihan karyawan pada form Hari Libur.
    private function daftarKaryawan()
    {
        return Karyawan::with('user')
            ->whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            ->get()
            ->sortBy(fn ($k) => $k->user->nama)
            ->values();
    }
}