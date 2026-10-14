<?php

namespace App\Http\Controllers;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Shift;
use App\Support\SearchTerm;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

// Digunakan untuk mengelola pengajuan Izin/Sakit/Cuti/Lembur, meliputi daftar, tambah, ubah, hapus, serta proses persetujuan/penolakan oleh pihak yang berwenang.
class IzinController extends Controller
{
    // Menentukan daftar kolom yang diizinkan untuk pengurutan data pada halaman daftar pengajuan.
    private const SORTABLE = ['karyawan', 'jenis', 'tanggal_mulai', 'status'];

    // Menentukan nama bulan dalam Bahasa Indonesia (1-12), dipakai untuk pencocokan pencarian "q" berdasarkan nama bulan.
    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    // Menampilkan daftar pengajuan izin: admin melihat seluruh pengajuan, karyawan hanya melihat pengajuan miliknya sendiri (termasuk pengajuan Lembur yang ditujukan kepadanya), dengan dukungan pencarian, filter, pengurutan, dan pagination.
    public function index(Request $request): View
    {
        $role = session('auth_user')['role'];

        // Menentukan kolom dan arah pengurutan berdasarkan input pengguna, dengan nilai default tanggal_mulai menurun.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'tanggal_mulai';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        // Mengambil data pengajuan izin beserta relasi karyawan dan shift, disaring berdasarkan status dan jenis jika diisi.
        $query = Izin::with(['karyawan.user', 'shift'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis', $request->jenis));

        // Menentukan cara pengurutan berdasarkan kolom yang dipilih: kolom "karyawan" diurutkan lewat subquery karena namanya berasal dari tabel relasi, kolom lain diurutkan langsung.
        if ($sort === 'karyawan') {
            $query->orderBy(
                Karyawan::join('user', 'user.id_user', '=', 'karyawan.id_user')
                    ->select('user.nama')
                    ->whereColumn('karyawan.id_karyawan', 'izin.id_karyawan'),
                $dir
            );
        } else {
            $query->orderBy($sort, $dir);
        }
        // Menambahkan pengurutan tanggal_mulai menurun sebagai kriteria kedua ketika pengurutan utama bukan berdasarkan tanggal_mulai.
        if ($sort !== 'tanggal_mulai') {
            $query->orderByDesc('tanggal_mulai');
        }
        $query->orderByDesc('id_izin');

        // Menangani pencarian kata kunci "q" terhadap seluruh kolom yang tampil di tabel (nama untuk admin, jenis, tanggal, status, alasan), termasuk pencocokan tanggal, nama bulan, tahun, dan format tanggal lengkap.
        $query->when($request->filled('q'), function ($q) use ($request, $role) {
            $term = trim((string) $request->q);
            // Karakter wildcard LIKE ('%' dan '_') di-escape lebih dulu lewat SearchTerm::like() agar
            // diperlakukan sebagai karakter literal, bukan wildcard SQL (lihat Temuan #4 laporan pengujian).
            $likeTerm = SearchTerm::like($term);
            $q->where(function ($q2) use ($term, $likeTerm, $role) {
                $q2->where('jenis', 'like', $likeTerm)
                    ->orWhere('status', 'like', $likeTerm)
                    ->orWhere('alasan', 'like', $likeTerm);

                // Menangani pencocokan kata kunci terhadap nama karyawan, hanya berlaku untuk admin.
                if ($role === 'admin') {
                    $q2->orWhereHas('karyawan.user', fn ($q3) => $q3->where('nama', 'like', $likeTerm));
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
        });

        // Membatasi hasil hanya untuk pengajuan milik karyawan yang sedang login, apabila bukan admin.
        if ($role !== 'admin') {
            $query->where('id_karyawan', $this->currentKaryawan()->id_karyawan);
        }

        /** @var \Illuminate\Pagination\LengthAwarePaginator $izin */
        $izin = $query->paginate(10);
        $izin = $izin->withQueryString();

        return view('izin.izin', ['izin' => $izin, 'role' => $role, 'sort' => $sort, 'dir' => $dir]);
    }

    // Menampilkan halaman form tambah pengajuan Izin/Sakit/Cuti oleh karyawan.
    public function create(): View
    {
        return view('izin.izin-create');
    }

    // Menangani proses penyimpanan pengajuan Izin/Sakit/Cuti baru, termasuk validasi durasi "Jam", pengecekan tumpang tindih dengan pengajuan lain, dan penyimpanan file bukti.
    public function store(Request $request): RedirectResponse
    {
        // Memastikan data pengajuan valid, termasuk jenis, durasi, rentang tanggal, jam (untuk durasi Jam), dan file bukti.
        $data = $request->validate([
            'jenis' => ['required', 'in:Izin,Sakit,Cuti'],
            'durasi' => ['required', 'in:Hari,Jam'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai', $this->aturanRentangMaksimal()],
            'jam_mulai' => ['nullable', 'date_format:H:i', 'required_if:durasi,Jam'],
            'jam_selesai' => ['nullable', 'date_format:H:i', 'required_if:durasi,Jam', 'after:jam_mulai'],
            'alasan' => ['nullable', 'string', 'max:1000'],
            // Bukti hanya boleh berupa GAMBAR (JPG/PNG), maksimal 3 gambar, masing-masing maksimal 5MB.
            'bukti' => ['nullable', 'array', 'max:' . Izin::MAKS_BUKTI],
            'bukti.*' => ['file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:5120'],
        ], $this->pesanValidasiBukti());

        $karyawan = $this->currentKaryawan()->loadMissing('shift');

        // Memastikan tidak ada satu pun tanggal dalam rentang pengajuan yang bertabrakan dengan Hari Libur
        // (pola Tanggal Tertentu maupun Hari Mingguan) milik karyawan - pengajuan Izin/Sakit/Cuti tidak boleh
        // dilakukan pada tanggal yang sama dengan hari libur.
        if ($bertabrakan = $this->cariTanggalBertabrakanLibur($karyawan, $data['tanggal_mulai'], $data['tanggal_selesai'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => "Tanggal {$bertabrakan['tanggal']->translatedFormat('d M Y')} merupakan hari libur ({$bertabrakan['libur']->jenis_libur}), sehingga tidak dapat diajukan sebagai {$data['jenis']}. Pilih tanggal yang berbeda.",
            ]);
        }

        // Memastikan aturan tambahan durasi "Jam" terpenuhi (hanya untuk Izin/Sakit, satu tanggal saja, dan jam
        // mulai/selesai berada dalam rentang jam shift karyawan) sebelum data disimpan.
        if ($error = $this->validasiDurasiJam($data, $karyawan->shift)) {
            return back()->withInput()->with('toast', ['type' => 'error', 'message' => $error]);
        }

        // Memastikan pengajuan memenuhi kebijakan (batas mundur tanggal, alasan wajib, jatah Cuti) - lihat config/presensi.php.
        if ($error = $this->validasiKebijakan($data)) {
            return back()->withInput()->with('toast', ['type' => 'error', 'message' => $error]);
        }

        // Mengosongkan jam mulai/selesai apabila durasi yang dipilih adalah "Hari" (sehari penuh).
        if ($data['durasi'] === 'Hari') {
            $data['jam_mulai'] = null;
            $data['jam_selesai'] = null;
        }

        $data['id_karyawan'] = $karyawan->id_karyawan;

        // Memastikan tidak ada pengajuan Izin/Sakit/Cuti lain milik karyawan ini yang TANGGALNYA tumpang tindih
        // dengan periode yang diajukan. SENGAJA hanya membandingkan tanggal_mulai/tanggal_selesai tanpa melihat
        // jam_mulai/jam_selesai: dikonfirmasi sebagai aturan bisnis yang benar (lihat Temuan #1 laporan pengujian)
        // bahwa karyawan hanya boleh memiliki SATU pengajuan Izin/Sakit/Cuti per tanggal, terlepas dari jamnya,
        // sekalipun kedua pengajuan berdurasi "Jam" dengan rentang jam yang sama sekali tidak beririsan.
        $tumpangTindih = Izin::where('id_karyawan', $data['id_karyawan'])
            ->whereIn('status', ['Menunggu', 'Disetujui'])
            ->where('tanggal_mulai', '<=', $data['tanggal_selesai'])
            ->where('tanggal_selesai', '>=', $data['tanggal_mulai'])
            ->exists();

        if ($tumpangTindih) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Anda sudah memiliki pengajuan izin/sakit/cuti lain yang tanggalnya tumpang tindih dengan periode ini.',
            ]);
        }

        // Memastikan tidak ada pengajuan Lembur milik karyawan ini yang tanggalnya tumpang tindih dengan periode yang diajukan,
        // KECUALI pengajuan ini sendiri berupa Izin/Sakit durasi "Jam" yang berakhir sebelum jam pulang shift (kondisi
        // "Durasi jam dalam rentang shift" tetap mengizinkan Lembur berdampingan pada tanggal yang sama).
        if (! $this->izinJamBerakhirSebelumShift($data['jenis'], $data['durasi'], $data['jam_selesai'] ?? null, $karyawan->shift)
            && $this->tumpangTindihLembur($data['id_karyawan'], $data['tanggal_mulai'], $data['tanggal_selesai'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Anda sudah memiliki pengajuan lembur yang tanggalnya tumpang tindih dengan periode ini.',
            ]);
        }

        // Menyimpan file bukti ke storage privat (disk 'presensi_private', BUKAN 'public') dengan nama
        // file unik - disk ini tidak pernah ter-symlink ke public/storage (lihat config/filesystems.php),
        // sambil menyimpan nama file asli secara terpisah agar admin melihat nama yang sama seperti yang
        // dilampirkan karyawan.
        // Satu pengajuan boleh melampirkan hingga 3 gambar: path dan nama aslinya disimpan sebagai daftar (JSON).
        [$pathBukti, $namaBukti] = $this->simpanBuktiBaru($request->file('bukti', []));
        $data['bukti'] = Izin::susunDaftar($pathBukti);
        $data['bukti_nama_file'] = Izin::susunDaftar($namaBukti);
        $data['status'] = 'Menunggu';

        // Menyimpan data pengajuan izin baru ke dalam database; bila gagal, file bukti yang sudah terunggah dibersihkan agar tidak menjadi file yatim.
        try {
            Izin::create($data);
        } catch (\Throwable $e) {
            array_map(fn (string $path) => $this->hapusFileBukti($path), $pathBukti);

            throw $e;
        }

        // Menampilkan pesan sukses setelah pengajuan berhasil dikirim.
        Toast::success('Pengajuan izin berhasil dikirim, menunggu persetujuan admin.');

        return redirect()->route('izin.index');
    }

    // Menampilkan halaman form admin untuk mengajukan lembur kepada karyawan tertentu.
    public function createLembur(): View
    {
        return view('izin.izin-lembur-create', [
            'karyawan' => $this->daftarKaryawan(),
            'shiftList' => $this->daftarShift(),
        ]);
    }

    // Menangani proses penyimpanan pengajuan Lembur baru oleh admin, termasuk pengecekan tumpang tindih dengan pengajuan lembur atau izin lain.
    public function storeLembur(Request $request): RedirectResponse
    {
        // Memastikan data pengajuan lembur valid, termasuk karyawan, tanggal, shift, dan rentang jam lembur. Shift tidak lagi memiliki aturan rentang lembur sendiri, sehingga jam mulai dan selesai lembur selalu wajib diisi manual.
        $data = $request->validate([
            'id_karyawan' => ['required', 'integer', $this->aturanKaryawanAktif()],
            // Tanggal lembur tidak boleh lampau: lembur lampau langsung kedaluwarsa (karyawan tidak bisa lagi menyetujuinya, hanya menolak).
            'tanggal_lembur' => ['required', 'date', 'after_or_equal:today'],
            'id_shift' => ['required', 'integer', 'exists:shift,id_shift'],
            'mulai_lembur' => ['required', 'date_format:H:i'],
            'selesai_lembur' => ['required', 'date_format:H:i'],
            'alasan' => ['nullable', 'string', 'max:1000'],
        ], $this->pesanValidasiLembur());

        $karyawan = Karyawan::findOrFail($data['id_karyawan']);
        $tanggalLembur = Carbon::parse($data['tanggal_lembur']);

        // Memastikan jam mulai lembur lebih besar atau sama dengan jam pulang shift yang dipilih.
        $shift = Shift::findOrFail($data['id_shift']);
        $jamPulangShift = Carbon::parse($shift->jam_pulang)->format('H:i');
        if ($data['mulai_lembur'] < $jamPulangShift) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'mulai_lembur' => "Jam mulai lembur harus lebih besar atau sama dengan jam pulang shift ({$jamPulangShift}).",
            ]);
        }

        // Menolak validasi jam lembur yang ambigu (mis. mulai_lembur sama persis dengan selesai_lembur), yang
        // berpotensi terjadi akibat typo admin dan tanpa sengaja akan dihitung sebagai lembur 24 jam penuh (lihat temuan G10 pada laporan pengujian).
        $this->validasiRentangJamLembur($data['mulai_lembur'], $data['selesai_lembur'], $shift);

        // Memastikan tanggal lembur yang diajukan bukan Hari Libur (pola Tanggal Tertentu maupun Hari Mingguan) milik karyawan.
        if ($libur = $this->cariLiburUntukTanggal($karyawan, $tanggalLembur)) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => "Karyawan ini sedang libur ({$libur->jenis_libur}) pada tanggal tersebut. Pengajuan lembur tidak dapat dilakukan pada tanggal yang sama dengan hari libur, isi tanggal yang berbeda.",
            ]);
        }

        // Memastikan karyawan belum memiliki pengajuan lembur lain pada tanggal yang sama.
        $sudahAda = Izin::where('id_karyawan', $data['id_karyawan'])
            ->where('jenis', 'Lembur')
            ->whereIn('status', ['Menunggu', 'Disetujui'])
            ->whereDate('tanggal_mulai', $data['tanggal_lembur'])
            ->exists();

        if ($sudahAda) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Karyawan ini sudah memiliki pengajuan lembur lain pada tanggal tersebut.',
            ]);
        }

        // Memastikan karyawan tidak sedang memiliki pengajuan Izin/Sakit/Cuti yang SUDAH DISETUJUI pada tanggal lembur yang diajukan; pengajuan yang masih menunggu tidak menghalangi. Izin/Sakit durasi "Jam" yang berakhir sebelum jam pulang shift dikecualikan (lihat tumpangTindihIzin()).
        if ($this->tumpangTindihIzin($karyawan->loadMissing('shift'), $data['tanggal_lembur'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Karyawan ini sedang cuti/izin/sakit (telah disetujui) pada tanggal tersebut. Jika tetap ingin mengajukan lembur, isi tanggal yang berbeda (selain tanggal pengajuan yang telah disetujui).',
            ]);
        }

        // Menyimpan data pengajuan Lembur baru ke dalam database.
        Izin::create([
            'id_karyawan' => $data['id_karyawan'],
            'jenis' => 'Lembur',
            'tanggal_mulai' => $data['tanggal_lembur'],
            'tanggal_selesai' => $data['tanggal_lembur'],
            'id_shift' => $data['id_shift'],
            'jam_mulai' => $data['mulai_lembur'] ?? null,
            'jam_selesai' => $data['selesai_lembur'] ?? null,
            'alasan' => $data['alasan'] ?? null,
            'status' => 'Menunggu',
        ]);

        // Menampilkan pesan sukses setelah pengajuan berhasil dikirim.
        Toast::success('Pengajuan lembur berhasil dikirim, menunggu persetujuan karyawan.');

        return redirect()->route('izin.index');
    }

    // Menampilkan halaman detail satu pengajuan; admin boleh melihat seluruh pengajuan, karyawan hanya boleh melihat pengajuan miliknya sendiri termasuk Lembur yang ditujukan kepadanya.
    public function show(Izin $izin): View
    {
        // Membatasi akses halaman detail hanya untuk admin atau karyawan pemilik pengajuan tsb.
        $this->authorizeAkses($izin);

        // Menyusun informasi "Libur Mendadak" apabila pengajuan ini berpotensi terdampak, yaitu
        // sebagian tanggal dalam rentang pengajuan Izin/Sakit/Cuti sehari penuh yang sudah Disetujui
        // ini kini bertepatan dengan Hari Libur (lihat App\Support\LiburMendadak).
        $infoLiburMendadak = null;
        if (\App\Support\LiburMendadak::berpotensiTerdampak($izin)) {
            $daftarLibur = HariLibur::daftarUntuk($izin->karyawan);
            $infoLiburMendadak = \App\Support\LiburMendadak::pesanUntuk($izin, $daftarLibur);
        }

        return view('izin.izin-detail', [
            'item' => $izin,
            'role' => session('auth_user')['role'],
            'isPemilik' => $this->isPemilik($izin),
            'infoLiburMendadak' => $infoLiburMendadak,
        ]);
    }

    // Menampilkan halaman form edit pengajuan, dengan form khusus untuk jenis Lembur dan form umum untuk Izin/Sakit/Cuti.
    public function edit(Izin $izin): View
    {
        // Membatasi akses edit hanya untuk pihak pengaju dan hanya selagi status masih "Menunggu".
        $this->authorizeEdit($izin);

        // Menangani kondisi ketika pengajuan berjenis Lembur, menampilkan form edit khusus lembur.
        if ($izin->jenis === 'Lembur') {
            return view('izin.izin-lembur-edit', [
                'item' => $izin,
                'karyawan' => $this->daftarKaryawan(),
                'shiftList' => $this->daftarShift(),
            ]);
        }

        return view('izin.izin-edit', ['item' => $izin]);
    }

    // Menangani proses pembaruan pengajuan; mengalihkan ke pembaruan khusus untuk jenis Lembur, atau memproses Izin/Sakit/Cuti dengan validasi dan pengecekan tumpang tindih yang sama seperti saat pembuatan.
    public function update(Request $request, Izin $izin): RedirectResponse
    {
        // Membatasi akses pembaruan hanya untuk pihak pengaju dan hanya selagi status masih "Menunggu".
        $this->authorizeEdit($izin);

        // Menangani kondisi ketika pengajuan berjenis Lembur, diproses lewat method pembaruan khusus lembur.
        if ($izin->jenis === 'Lembur') {
            return $this->updateLembur($request, $izin);
        }

        // Memastikan data pengajuan valid, termasuk jenis, durasi, rentang tanggal, jam (untuk durasi Jam), dan file bukti.
        $data = $request->validate([
            'jenis' => ['required', 'in:Izin,Sakit,Cuti'],
            'durasi' => ['required', 'in:Hari,Jam'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai', $this->aturanRentangMaksimal()],
            'jam_mulai' => ['nullable', 'date_format:H:i', 'required_if:durasi,Jam'],
            'jam_selesai' => ['nullable', 'date_format:H:i', 'required_if:durasi,Jam', 'after:jam_mulai'],
            'alasan' => ['nullable', 'string', 'max:1000'],
            // Bukti baru (gambar JPG/PNG, masing-masing maks 5MB) ditambahkan ke bukti yang masih dipertahankan; total maksimal 3 gambar.
            'bukti' => ['nullable', 'array', 'max:' . Izin::MAKS_BUKTI],
            'bukti.*' => ['file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:5120'],
            // Daftar urutan (mulai 0) bukti lama yang ditandai untuk dihapus.
            'hapus_bukti' => ['nullable', 'array'],
            'hapus_bukti.*' => ['integer', 'min:0'],
        ], $this->pesanValidasiBukti());

        // Memuat data karyawan pemilik ajuan lebih awal (beserta relasi shift) untuk dipakai pada validasi Hari
        // Libur, durasi "Jam", maupun pengecekan tumpang tindih Lembur di bawah - menghindari query berulang
        // yang sama seperti sebelumnya (lihat $karyawanIzin).
        $karyawanIzin = $izin->karyawan()->with('shift')->first();

        // Memastikan tidak ada satu pun tanggal dalam rentang pengajuan yang bertabrakan dengan Hari Libur
        // (pola Tanggal Tertentu maupun Hari Mingguan) milik karyawan - pengajuan Izin/Sakit/Cuti tidak boleh
        // dilakukan pada tanggal yang sama dengan hari libur.
        if ($karyawanIzin && $bertabrakan = $this->cariTanggalBertabrakanLibur($karyawanIzin, $data['tanggal_mulai'], $data['tanggal_selesai'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => "Tanggal {$bertabrakan['tanggal']->translatedFormat('d M Y')} merupakan hari libur ({$bertabrakan['libur']->jenis_libur}), sehingga tidak dapat diajukan sebagai {$data['jenis']}. Pilih tanggal yang berbeda.",
            ]);
        }

        // Memastikan aturan tambahan durasi "Jam" terpenuhi (hanya untuk Izin/Sakit, satu tanggal saja, dan jam
        // mulai/selesai berada dalam rentang jam shift karyawan pemilik ajuan) sebelum data diperbarui.
        if ($error = $this->validasiDurasiJam($data, $karyawanIzin?->shift)) {
            return back()->withInput()->with('toast', ['type' => 'error', 'message' => $error]);
        }

        // Memastikan pengajuan memenuhi kebijakan (batas mundur tanggal, alasan wajib, jatah Cuti) - lihat config/presensi.php.
        if ($error = $this->validasiKebijakan($data, $izin)) {
            return back()->withInput()->with('toast', ['type' => 'error', 'message' => $error]);
        }

        // Mengosongkan jam mulai/selesai apabila durasi yang dipilih adalah "Hari" (sehari penuh).
        if ($data['durasi'] === 'Hari') {
            $data['jam_mulai'] = null;
            $data['jam_selesai'] = null;
        }

        // Memastikan tidak ada pengajuan Izin/Sakit/Cuti lain milik karyawan ini (di luar pengajuan yang sedang
        // diedit) yang TANGGALNYA tumpang tindih dengan periode ini. SENGAJA hanya membandingkan tanggal, bukan
        // jam — sama seperti pada store() di atas, dikonfirmasi sebagai aturan bisnis yang benar (lihat Temuan #1
        // laporan pengujian): satu tanggal hanya boleh punya satu pengajuan, terlepas dari jamnya.
        $tumpangTindih = Izin::where('id_karyawan', $izin->id_karyawan)
            ->where('id_izin', '!=', $izin->id_izin)
            ->whereIn('status', ['Menunggu', 'Disetujui'])
            ->where('tanggal_mulai', '<=', $data['tanggal_selesai'])
            ->where('tanggal_selesai', '>=', $data['tanggal_mulai'])
            ->exists();

        if ($tumpangTindih) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Anda sudah memiliki pengajuan izin/sakit/cuti lain yang tanggalnya tumpang tindih dengan periode ini.',
            ]);
        }

        // Memastikan tidak ada pengajuan Lembur milik karyawan ini yang tanggalnya tumpang tindih dengan periode ini,
        // KECUALI pengajuan ini sendiri berupa Izin/Sakit durasi "Jam" yang berakhir sebelum jam pulang shift (kondisi
        // "Durasi jam dalam rentang shift" tetap mengizinkan Lembur berdampingan pada tanggal yang sama).
        if (! $this->izinJamBerakhirSebelumShift($data['jenis'], $data['durasi'], $data['jam_selesai'] ?? null, $karyawanIzin?->shift)
            && $this->tumpangTindihLembur($izin->id_karyawan, $data['tanggal_mulai'], $data['tanggal_selesai'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Anda sudah memiliki pengajuan lembur yang tanggalnya tumpang tindih dengan periode ini.',
            ]);
        }

        // Menentukan bukti lama yang dipertahankan (yang tidak ditandai hapus) lalu memastikan total bukti
        // (dipertahankan + baru) tidak melebihi batas maksimal sebelum ada file yang disimpan.
        $buktiLama = $izin->daftarBukti();
        $urutanHapus = array_map('intval', (array) $request->input('hapus_bukti', []));
        $buktiDipertahankan = array_values(array_filter($buktiLama, fn ($b, $i) => ! in_array($i, $urutanHapus, true), ARRAY_FILTER_USE_BOTH));
        $buktiDihapus = array_values(array_filter($buktiLama, fn ($b, $i) => in_array($i, $urutanHapus, true), ARRAY_FILTER_USE_BOTH));
        $fileBaru = $request->file('bukti', []);

        if (count($buktiDipertahankan) + count($fileBaru) > Izin::MAKS_BUKTI) {
            return back()->withInput()->withErrors([
                'bukti' => 'Total bukti maksimal ' . Izin::MAKS_BUKTI . ' gambar. Hapus bukti lama terlebih dahulu bila ingin menambah gambar baru.',
            ]);
        }

        // Menyimpan gambar baru dan menyusun daftar akhir bukti (bukti yang dipertahankan lebih dulu, lalu yang baru).
        [$pathBaru, $namaBaru] = $this->simpanBuktiBaru($fileBaru);
        $data['bukti'] = Izin::susunDaftar(array_merge(array_column($buktiDipertahankan, 'path'), $pathBaru));
        $data['bukti_nama_file'] = Izin::susunDaftar(array_merge(array_column($buktiDipertahankan, 'nama'), $namaBaru));
        unset($data['hapus_bukti']);

        // Memperbarui data pengajuan dengan data yang sudah divalidasi; bila gagal, gambar baru yang sudah terunggah dibersihkan.
        try {
            $izin->update($data);
        } catch (\Throwable $e) {
            array_map(fn (string $path) => $this->hapusFileBukti($path), $pathBaru);

            throw $e;
        }

        // Menghapus dari storage file bukti lama yang ditandai hapus, hanya setelah data berhasil diperbarui.
        foreach ($buktiDihapus as $bukti) {
            $this->hapusFileBukti($bukti['path']);
        }

        // Menampilkan pesan sukses setelah pengajuan berhasil diperbarui.
        Toast::success('Pengajuan izin berhasil diperbarui.');

        return redirect()->route('izin.index');
    }

    // Menyimpan daftar gambar bukti ke storage privat (disk 'presensi_private', BUKAN 'public') dengan nama file unik,
    // dan mengembalikan [daftar path, daftar nama asli] dengan urutan sama.
    private function simpanBuktiBaru(array $files): array
    {
        $path = [];
        $nama = [];

        foreach ($files as $file) {
            $path[] = $file->store('izin/bukti', 'presensi_private');
            $nama[] = $file->getClientOriginalName();
        }

        return [$path, $nama];
    }

    // Menghapus satu file bukti dari storage, baik yang berada di disk 'presensi_private' maupun disk 'public' (file lama).
    private function hapusFileBukti(string $path): void
    {
        Storage::disk(Storage::disk('presensi_private')->exists($path) ? 'presensi_private' : 'public')->delete($path);
    }

    // Menyediakan pesan validasi berbahasa Indonesia untuk kolom bukti (jumlah, format, dan ukuran gambar).
    private function pesanValidasiBukti(): array
    {
        return [
            'bukti.array' => 'Bukti harus berupa gambar.',
            'bukti.max' => 'Bukti maksimal ' . Izin::MAKS_BUKTI . ' gambar.',
            'bukti.*.file' => 'Bukti harus berupa file gambar yang valid.',
            'bukti.*.mimes' => 'Bukti hanya boleh berformat gambar JPG, JPEG, atau PNG.',
            'bukti.*.mimetypes' => 'Bukti hanya boleh berformat gambar JPG, JPEG, atau PNG.',
            'bukti.*.max' => 'Ukuran setiap gambar bukti maksimal 5MB.',
            'bukti.*.uploaded' => 'Gambar bukti gagal diunggah karena melebihi batas server (maksimal ' . round(Izin::batasUnggahBukti()['per_file'] / 1048576, 1) . 'MB per gambar). Kecilkan ukuran gambar lalu coba lagi.',
        ];
    }

    // Memastikan aturan tambahan durasi "Jam" terpenuhi: hanya berlaku untuk jenis Izin/Sakit (bukan Cuti) dan hanya untuk satu tanggal yang sama; mengembalikan pesan error, atau null apabila valid.
    // Menolak jam mulai dan jam selesai lembur yang persis sama, karena nilai ini ambigu antara "typo admin" dengan
    // "lembur 24 jam penuh", sementara perhitungan durasi lembur (lihat keteranganLemburOtomatis()/rekapLemburKaryawan())
    // otomatis menganggap selesai<=mulai sebagai lintas tengah malam (lihat temuan G10 pada laporan pengujian).
    // Menolak jam mulai dan jam selesai lembur yang tidak wajar:
    // (1) sama persis - ambigu, berpotensi typo admin yang tanpa sengaja akan dihitung sebagai lembur 24 jam
    //     penuh (lihat temuan G10 pada laporan pengujian);
    // (2) jam selesai lembur jatuh DI DALAM rentang jam kerja shift (antara jam masuk dan jam pulang) - baik
    //     shift hari ini maupun shift berikutnya apabila lembur lintas tengah malam - karena itu berarti lembur
    //     tumpang tindih dengan jam kerja normal, bukan murni waktu tambahan di luar jam shift;
    // (3) total durasi lembur (dengan mempertimbangkan kemungkinan lintas tengah malam) melebihi 24 jam.
    private function validasiRentangJamLembur(string $mulaiLembur, string $selesaiLembur, \App\Models\Shift $shift): void
    {
        if ($mulaiLembur === $selesaiLembur) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'selesai_lembur' => 'Jam selesai lembur tidak boleh sama persis dengan jam mulai lembur.',
            ]);
        }

        $jamMasukShift = \Illuminate\Support\Carbon::parse($shift->jam_masuk)->format('H:i');
        $jamPulangShift = \Illuminate\Support\Carbon::parse($shift->jam_pulang)->format('H:i');

        // Menolak jam selesai lembur yang jatuh di dalam rentang jam kerja shift (inklusif jam masuk, eksklusif jam pulang).
        if ($selesaiLembur >= $jamMasukShift && $selesaiLembur < $jamPulangShift) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'selesai_lembur' => "Jam selesai lembur tidak boleh berada dalam rentang jam shift ({$jamMasukShift}-{$jamPulangShift}).",
            ]);
        }

        // Menghitung total durasi lembur, menggeser jam selesai ke hari berikutnya apabila lintas tengah malam.
        $mulai = \Illuminate\Support\Carbon::createFromFormat('H:i', $mulaiLembur);
        $selesai = \Illuminate\Support\Carbon::createFromFormat('H:i', $selesaiLembur);
        if ($selesai->lessThanOrEqualTo($mulai)) {
            $selesai->addDay();
        }

        if ($mulai->diffInMinutes($selesai) > 1440) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'selesai_lembur' => 'Jam selesai lembur tidak boleh melewati 24 jam dari jam mulai lembur.',
            ]);
        }
    }

    // Membatasi rentang tanggal_mulai s.d. tanggal_selesai pada SATU pengajuan Izin/Sakit/Cuti maksimal 31 hari
    // (inklusif). Tanpa batas ini, rentang yang sangat panjang (mis. bertahun-tahun, baik akibat kesalahan input
    // maupun disengaja) akan membuat tandaiPresensi() melakukan iterasi per-hari dalam jumlah besar begitu
    // pengajuan disetujui, berisiko lambat/timeout serta membanjiri tabel presensi dengan baris yang tidak wajar
    // (perbaikan bug, konsisten dengan temuan pengujian mengenai rentang pengajuan yang tidak dibatasi). Nilai
    // 31 hari dipilih agar tetap mengakomodasi cuti tahunan/cuti besar yang wajar.
    private function aturanRentangMaksimal(int $maksimalHari = 31): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($maksimalHari) {
            $mulai = request()->input('tanggal_mulai');
            if (! $mulai || ! $value) {
                return;
            }

            try {
                $jumlahHari = Carbon::parse($mulai)->diffInDays(Carbon::parse($value)) + 1;
            } catch (\Throwable) {
                return;
            }

            if ($jumlahHari > $maksimalHari) {
                $fail("Rentang tanggal pengajuan maksimal {$maksimalHari} hari (saat ini {$jumlahHari} hari). Ajukan secara bertahap untuk rentang yang lebih panjang.");
            }
        };
    }

    private function validasiDurasiJam(array $data, ?\App\Models\Shift $shift = null): ?string
    {
        if ($data['durasi'] !== 'Jam') {
            return null;
        }

        // Menangani kondisi ketika durasi "Jam" dipilih untuk jenis Cuti, yang tidak diperbolehkan.
        if ($data['jenis'] === 'Cuti') {
            return 'Durasi "Beberapa Jam" hanya berlaku untuk pengajuan Izin atau Sakit, bukan Cuti.';
        }

        // Menangani kondisi ketika tanggal mulai dan tanggal selesai berbeda pada durasi "Jam", yang tidak diperbolehkan.
        if ($data['tanggal_mulai'] !== $data['tanggal_selesai']) {
            return 'Untuk durasi "Beberapa Jam", Tanggal Mulai dan Tanggal Selesai harus tanggal yang sama.';
        }

        // Memastikan jam mulai tidak lebih awal dari jam masuk shift, dan jam selesai tidak lebih akhir dari jam
        // pulang shift. Dilempar sebagai ValidationException bertarget field jam_mulai/jam_selesai (bukan pesan
        // toast generik) agar pesan validasi merah tampil tepat di bawah masing-masing input, sesuai permintaan
        // revisi (form izin-create.blade.php/izin-edit.blade.php sudah menyediakan markup @error untuk ini).
        if ($shift && ! empty($data['jam_mulai']) && ! empty($data['jam_selesai'])) {
            $jamMasukShift = \Illuminate\Support\Carbon::parse($shift->jam_masuk)->format('H:i');
            $jamPulangShift = \Illuminate\Support\Carbon::parse($shift->jam_pulang)->format('H:i');

            $errors = [];
            if ($data['jam_mulai'] < $jamMasukShift) {
                $errors['jam_mulai'] = 'Jam mulai tidak boleh lebih awal dari jam masuk shift.';
            }
            if ($data['jam_selesai'] > $jamPulangShift) {
                $errors['jam_selesai'] = 'Jam selesai tidak boleh lebih akhir dari jam pulang shift.';
            }

            if ($errors) {
                throw \Illuminate\Validation\ValidationException::withMessages($errors);
            }
        }

        return null;
    }

    // Menangani proses pembaruan khusus pengajuan Lembur, termasuk validasi dan pengecekan tumpang tindih dengan pengajuan lembur atau izin lain.
    private function updateLembur(Request $request, Izin $izin): RedirectResponse
    {
        // Memastikan data pengajuan lembur valid, termasuk karyawan, tanggal, shift, dan rentang jam lembur. Shift tidak lagi memiliki aturan rentang lembur sendiri, sehingga jam mulai dan selesai lembur selalu wajib diisi manual.
        $data = $request->validate([
            'id_karyawan' => ['required', 'integer', $this->aturanKaryawanAktif($izin->id_karyawan)],
            // Batas "tidak boleh lampau" hanya berlaku bila tanggal lembur DIUBAH; pengajuan lama tetap bisa diedit tanpa mengganti tanggalnya.
            'tanggal_lembur' => array_merge(['required', 'date'], $request->input('tanggal_lembur') !== $izin->tanggal_mulai->toDateString() ? ['after_or_equal:today'] : []),
            'id_shift' => ['required', 'integer', 'exists:shift,id_shift'],
            'mulai_lembur' => ['required', 'date_format:H:i'],
            'selesai_lembur' => ['required', 'date_format:H:i'],
            'alasan' => ['nullable', 'string', 'max:1000'],
        ], $this->pesanValidasiLembur());

        $karyawan = Karyawan::findOrFail($data['id_karyawan']);
        $tanggalLembur = Carbon::parse($data['tanggal_lembur']);

        // Memastikan jam mulai lembur lebih besar atau sama dengan jam pulang shift yang dipilih.
        $shift = Shift::findOrFail($data['id_shift']);
        $jamPulangShift = Carbon::parse($shift->jam_pulang)->format('H:i');
        if ($data['mulai_lembur'] < $jamPulangShift) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'mulai_lembur' => "Jam mulai lembur harus lebih besar atau sama dengan jam pulang shift ({$jamPulangShift}).",
            ]);
        }

        // Menolak validasi jam lembur yang ambigu (mis. mulai_lembur sama persis dengan selesai_lembur), yang
        // berpotensi terjadi akibat typo admin dan tanpa sengaja akan dihitung sebagai lembur 24 jam penuh (lihat temuan G10 pada laporan pengujian).
        $this->validasiRentangJamLembur($data['mulai_lembur'], $data['selesai_lembur'], $shift);

        // Memastikan tanggal lembur yang diajukan bukan Hari Libur (pola Tanggal Tertentu maupun Hari Mingguan) milik karyawan.
        if ($libur = $this->cariLiburUntukTanggal($karyawan, $tanggalLembur)) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => "Karyawan ini sedang libur ({$libur->jenis_libur}) pada tanggal tersebut. Pengajuan lembur tidak dapat dilakukan pada tanggal yang sama dengan hari libur, isi tanggal yang berbeda.",
            ]);
        }

        // Memastikan karyawan belum memiliki pengajuan lembur lain (di luar pengajuan yang sedang diedit) pada tanggal yang sama.
        $sudahAda = Izin::where('id_karyawan', $data['id_karyawan'])
            ->where('jenis', 'Lembur')
            ->where('id_izin', '!=', $izin->id_izin)
            ->whereIn('status', ['Menunggu', 'Disetujui'])
            ->whereDate('tanggal_mulai', $data['tanggal_lembur'])
            ->exists();

        if ($sudahAda) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Karyawan ini sudah memiliki pengajuan lembur lain pada tanggal tersebut.',
            ]);
        }

        // Memastikan karyawan tidak sedang memiliki pengajuan Izin/Sakit/Cuti yang SUDAH DISETUJUI pada tanggal lembur yang diajukan; pengajuan yang masih menunggu tidak menghalangi. Izin/Sakit durasi "Jam" yang berakhir sebelum jam pulang shift dikecualikan (lihat tumpangTindihIzin()).
        if ($this->tumpangTindihIzin($karyawan->loadMissing('shift'), $data['tanggal_lembur'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Karyawan ini sedang cuti/izin/sakit (telah disetujui) pada tanggal tersebut. Jika tetap ingin mengajukan lembur, isi tanggal yang berbeda (selain tanggal pengajuan yang telah disetujui).',
            ]);
        }

        // Memperbarui data pengajuan Lembur dengan data yang sudah divalidasi.
        $izin->update([
            'id_karyawan' => $data['id_karyawan'],
            'tanggal_mulai' => $data['tanggal_lembur'],
            'tanggal_selesai' => $data['tanggal_lembur'],
            'id_shift' => $data['id_shift'],
            'jam_mulai' => $data['mulai_lembur'] ?? null,
            'jam_selesai' => $data['selesai_lembur'] ?? null,
            'alasan' => $data['alasan'] ?? null,
        ]);

        // Menampilkan pesan sukses setelah pengajuan berhasil diperbarui.
        Toast::success('Pengajuan lembur berhasil diperbarui.');

        return redirect()->route('izin.index');
    }

    // Menangani proses penghapusan pengajuan, hanya dapat dilakukan oleh pihak pengaju selagi status masih "Menunggu".
    public function destroy(Izin $izin): RedirectResponse
    {
        // Membatasi akses hapus hanya untuk pihak pengaju dan hanya selagi status masih "Menunggu".
        $this->authorizeEdit($izin);

        // Menghapus data pengajuan dari database, lalu seluruh file buktinya dari storage agar tidak menjadi file yatim.
        $daftarBukti = $izin->daftarBukti();
        $izin->delete();
        foreach ($daftarBukti as $bukti) {
            $this->hapusFileBukti($bukti['path']);
        }

        // Menampilkan pesan sukses setelah pengajuan berhasil dihapus.
        Toast::success('Pengajuan berhasil dihapus.');

        return redirect()->route('izin.index');
    }

    // Menangani proses persetujuan pengajuan oleh pihak yang berwenang.
    public function setujui(Izin $izin): RedirectResponse
    {
        // Memastikan pengguna yang sedang login berhak memutuskan pengajuan ini sebelum diproses.
        if (! $this->berhakMemutuskan($izin)) {
            Toast::error('Anda tidak berhak memproses pengajuan ini.');

            return back();
        }

        // Menangani kondisi khusus pengajuan Lembur: apabila pengajuan masih berstatus Menunggu namun sudah
        // melewati 24 jam sejak tanggal kejadian (tanggal lembur), karyawan tujuan pengajuan TIDAK BOLEH lagi
        // menyetujuinya - pengajuan lembur dianggap kedaluwarsa untuk disetujui. Penolakan (tolak()) tetap
        // diperbolehkan kapan saja agar pengajuan yang sudah kedaluwarsa tetap bisa diselesaikan statusnya.
        if ($izin->status === 'Menunggu' && $izin->lemburKedaluwarsaUntukDisetujui()) {
            Toast::error('Pengajuan lembur ini sudah melewati 24 jam dari tanggal kejadian sehingga tidak bisa disetujui lagi.');

            return back();
        }

        $this->putuskan($izin, 'Disetujui');

        return back();
    }

    // Menangani proses penolakan pengajuan oleh pihak yang berwenang.
    public function tolak(Izin $izin): RedirectResponse
    {
        // Memastikan pengguna yang sedang login berhak memutuskan pengajuan ini sebelum diproses.
        if (! $this->berhakMemutuskan($izin)) {
            Toast::error('Anda tidak berhak memproses pengajuan ini.');

            return back();
        }

        $this->putuskan($izin, 'Ditolak');

        return back();
    }

    // Menentukan pihak yang berhak memutuskan suatu pengajuan: Izin/Sakit/Cuti diputuskan oleh admin, sedangkan Lembur diputuskan oleh karyawan yang menjadi tujuan pengajuan tsb.
    private function berhakMemutuskan(Izin $izin): bool
    {
        $role = session('auth_user')['role'];

        // Menangani kondisi ketika pengajuan berjenis Lembur, hanya karyawan tujuan pengajuan yang berhak memutuskan.
        if ($izin->jenis === 'Lembur') {
            return $role === 'karyawan' && $izin->id_karyawan === $this->currentKaryawan()->id_karyawan;
        }

        return $role === 'admin';
    }

    // Membatasi akses halaman detail: admin boleh mengakses semua, karyawan hanya boleh mengakses pengajuan miliknya sendiri termasuk Lembur yang ditujukan kepadanya.
    private function authorizeAkses(Izin $izin): void
    {
        $role = session('auth_user')['role'];

        abort_unless(
            \App\Support\Akses::bolehLihatIzin($role, $role === 'admin' ? null : $this->currentKaryawan()->id_karyawan, $izin),
            403
        );
    }

    // Membatasi akses edit/hapus hanya untuk pihak yang mengajukan dan hanya selagi status masih "Menunggu".
    private function authorizeEdit(Izin $izin): void
    {
        abort_unless($izin->status === 'Menunggu' && $this->isPemilik($izin), 403);
    }

    // Menentukan apakah pengguna yang sedang login adalah pihak pengaju pengajuan ini: admin untuk pengajuan Lembur, atau karyawan pemilik untuk jenis pengajuan lainnya.
    // Logika kepemilikan disentralisasi lewat App\Support\Akses (lihat perbaikan I11 pada laporan pengujian).
    private function isPemilik(Izin $izin): bool
    {
        $role = session('auth_user')['role'];
        $idKaryawan = $role === 'karyawan' ? $this->currentKaryawan()->id_karyawan : null;

        return \App\Support\Akses::isPemilikIzin($role, $idKaryawan, $izin);
    }

    // Aturan validasi: karyawan yang dipilih harus berstatus akun aktif (atau karyawan yang sudah terpasang pada pengajuan ini saat edit).
    private function aturanKaryawanAktif(?int $idKaryawanSaatIni = null): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('karyawan', 'id_karyawan')->where(function ($q) use ($idKaryawanSaatIni) {
            $q->whereIn('id_user', \Illuminate\Support\Facades\DB::table('user')->where('status', 'aktif')->select('id_user'));
            if ($idKaryawanSaatIni !== null) {
                $q->orWhere('id_karyawan', $idKaryawanSaatIni);
            }
        });
    }

    // Pesan validasi khusus pengajuan lembur.
    private function pesanValidasiLembur(): array
    {
        return [
            'id_karyawan.exists' => 'Karyawan yang dipilih tidak ditemukan atau akunnya tidak aktif.',
            'tanggal_lembur.after_or_equal' => 'Tanggal lembur tidak boleh sebelum hari ini (lembur lampau tidak dapat lagi disetujui karyawan).',
            'alasan.max' => 'Alasan maksimal 1000 karakter.',
        ];
    }

    // Memeriksa kebijakan pengajuan Izin/Sakit/Cuti yang dapat diatur di config/presensi.php: batas mundur tanggal mulai, alasan wajib,
    // dan jatah Cuti tahunan. Mengembalikan pesan kesalahan, atau null bila pengajuan memenuhi kebijakan. $izinLama diisi saat edit agar
    // pengajuan itu sendiri tidak ikut terhitung dan tanggal mulai yang tidak diubah tidak dipersoalkan lagi.
    private function validasiKebijakan(array $data, ?Izin $izinLama = null): ?string
    {
        $jenis = $data['jenis'];
        $mulai = Carbon::parse($data['tanggal_mulai'])->startOfDay();

        // Batas mundur tanggal mulai (hanya dicek untuk pengajuan baru atau bila tanggal mulai diubah).
        $mundur = config('presensi.maks_mundur_hari.' . $jenis);
        $tanggalDiubah = ! $izinLama || $izinLama->tanggal_mulai->toDateString() !== $mulai->toDateString();
        if ($mundur !== null && $tanggalDiubah && $mulai->lt(Carbon::today()->subDays((int) $mundur))) {
            return $mundur > 0
                ? "Pengajuan {$jenis} hanya boleh untuk tanggal mulai paling lambat {$mundur} hari ke belakang dari hari ini."
                : "Pengajuan {$jenis} tidak boleh untuk tanggal yang sudah lewat. Pilih tanggal hari ini atau setelahnya.";
        }

        // Alasan wajib untuk jenis tertentu.
        if (in_array($jenis, (array) config('presensi.alasan_wajib', []), true) && ! filled($data['alasan'] ?? null)) {
            return "Alasan wajib diisi untuk pengajuan {$jenis}.";
        }

        // Jatah Cuti tahunan: hanya untuk Cuti berdurasi Hari. Hari yang dihitung dibatasi pada tahun kalender tanggal mulai.
        $jatah = (int) config('presensi.jatah_cuti_tahunan', 0);
        if ($jenis === 'Cuti' && ($data['durasi'] ?? 'Hari') === 'Hari' && $jatah > 0) {
            $tahun = $mulai->year;
            $awalTahun = Carbon::create($tahun, 1, 1)->startOfDay();
            $akhirTahun = Carbon::create($tahun, 12, 31)->startOfDay();
            $hitung = function (Carbon $dari, Carbon $sampai) use ($awalTahun, $akhirTahun): int {
                $dari = $dari->lt($awalTahun) ? $awalTahun : $dari;
                $sampai = $sampai->gt($akhirTahun) ? $akhirTahun : $sampai;

                return $sampai->lt($dari) ? 0 : $dari->diffInDays($sampai) + 1;
            };

            $baru = $hitung($mulai, Carbon::parse($data['tanggal_selesai'])->startOfDay());
            $idKaryawan = $izinLama?->id_karyawan ?? $this->currentKaryawan()->id_karyawan;

            $terpakai = Izin::where('id_karyawan', $idKaryawan)
                ->where('jenis', 'Cuti')
                ->where('durasi', 'Hari')
                ->whereIn('status', ['Menunggu', 'Disetujui'])
                ->when($izinLama, fn ($q) => $q->where('id_izin', '!=', $izinLama->id_izin))
                ->whereDate('tanggal_mulai', '<=', $akhirTahun->toDateString())
                ->whereDate('tanggal_selesai', '>=', $awalTahun->toDateString())
                ->get(['tanggal_mulai', 'tanggal_selesai'])
                ->sum(fn (Izin $i) => $hitung($i->tanggal_mulai->copy()->startOfDay(), $i->tanggal_selesai->copy()->startOfDay()));

            if ($terpakai + $baru > $jatah) {
                $sisa = max(0, $jatah - $terpakai);

                return "Jatah Cuti tahun {$tahun} tidak mencukupi: terpakai/menunggu {$terpakai} dari {$jatah} hari, sisa {$sisa} hari, sedangkan pengajuan ini {$baru} hari.";
            }
        }

        return null;
    }

    // Memproses keputusan atas suatu pengajuan (disetujui/ditolak), termasuk menandai baris presensi terkait apabila pengajuan Izin/Sakit/Cuti disetujui.
    private function putuskan(Izin $izin, string $status): void
    {
        // Dibungkus SATU transaksi + row lock (lockForUpdate) yang mencakup baik perubahan status pengajuan
        // MAUPUN penandaan baris presensi terkait (tandaiPresensi()/tandaiPresensiJam()), agar keduanya
        // selalu berhasil atau gagal bersama-sama. Sebelumnya tandaiPresensi() dijalankan DI LUAR transaksi
        // status: apabila terjadi kegagalan di tengah penandaan presensi (mis. galat basis data pada salah
        // satu tanggal dalam rentang), pengajuan sudah terlanjur berstatus "Disetujui" namun baris presensinya
        // tidak lengkap, dan tidak bisa diulang lagi karena status bukan "Menunggu" lagi (perbaikan bug,
        // konsisten dengan temuan pengujian mengenai konsistensi transaksi persetujuan).
        [$diproses, $terlewati] = \Illuminate\Support\Facades\DB::transaction(function () use ($izin, $status) {
            $terkini = Izin::whereKey($izin->getKey())->lockForUpdate()->first();

            if (! $terkini || $terkini->status !== 'Menunggu') {
                return [null, 0];
            }

            // Mencatat jejak audit (siapa dan kapan memutuskan) bila kolom auditnya sudah ada di database.
            $atributKeputusan = ['status' => $status];
            if (\App\Support\Skema::punya('izin', ['diputuskan_oleh', 'diputuskan_pada'])) {
                $atributKeputusan['diputuskan_oleh'] = session('auth_user.id_user');
                $atributKeputusan['diputuskan_pada'] = Carbon::now();
            }
            $terkini->update($atributKeputusan);

            // Menandai baris presensi sesuai rentang tanggal pengajuan apabila pengajuan Izin/Sakit/Cuti
            // disetujui, masih di dalam transaksi yang sama. Pengajuan Lembur tidak mengubah status presensi
            // kehadiran karena lembur adalah tambahan di luar shift normal.
            $terlewati = ($status === 'Disetujui' && $terkini->jenis !== 'Lembur')
                ? $this->tandaiPresensi($terkini)
                : 0;

            return [$terkini, $terlewati];
        });

        // Memastikan pengajuan masih berstatus "Menunggu" sebelum diproses, agar tidak diproses dua kali.
        if (! $diproses) {
            Toast::error('Pengajuan ini sudah diproses sebelumnya.');

            return;
        }

        $izin = $diproses;

        // Menangani kondisi ketika pengajuan berjenis Lembur, tidak ada perubahan status presensi kehadiran karena lembur adalah tambahan di luar shift normal.
        if ($izin->jenis === 'Lembur') {
            Toast::success($status === 'Disetujui' ? 'Pengajuan lembur disetujui.' : 'Pengajuan lembur ditolak.');

            return;
        }

        // Menampilkan pesan sukses, disertai jumlah hari yang dilewati apabila ada tanggal yang sudah memiliki kehadiran nyata sebelumnya.
        if ($status === 'Disetujui' && $terlewati > 0) {
            Toast::success("Pengajuan izin disetujui. {$terlewati} hari dilewati karena karyawan sudah tercatat hadir pada tanggal tersebut.");
        } else {
            Toast::success($status === 'Disetujui' ? 'Pengajuan izin disetujui.' : 'Pengajuan izin ditolak.');
        }
    }

    // Menyimpan atau memperbarui baris presensi berstatus Izin/Sakit/Cuti untuk setiap tanggal dalam rentang pengajuan yang disetujui, melewati tanggal yang sudah memiliki kehadiran nyata atau merupakan Hari Libur; mengembalikan jumlah hari yang dilewati.
    private function tandaiPresensi(Izin $izin): int
    {
        // Mengalihkan ke penanganan khusus durasi "Jam" apabila pengajuan bukan Cuti dan berdurasi Jam.
        if ($izin->jenis !== 'Cuti' && $izin->durasi === 'Jam') {
            return $this->tandaiPresensiJam($izin);
        }

        $karyawan = $izin->karyawan;
        // Menentukan status presensi yang akan dicatat berdasarkan jenis pengajuan.
        $statusPresensi = match ($izin->jenis) {
            'Sakit' => 'Sakit',
            'Cuti' => 'Cuti',
            default => 'Izin',
        };

        $daftarLibur = HariLibur::daftarUntuk($karyawan);
        $tanggal = Carbon::parse($izin->tanggal_mulai);
        $selesai = Carbon::parse($izin->tanggal_selesai);
        $dilewati = 0;

        // Memproses setiap tanggal dalam rentang pengajuan satu per satu, menyimpan baris presensi kecuali pada tanggal yang merupakan Hari Libur atau sudah memiliki presensi masuk nyata.
        while ($tanggal->lessThanOrEqualTo($selesai)) {
            // Menangani kondisi ketika tanggal ini merupakan Hari Libur bagi karyawan, dilewati tanpa membuat baris presensi.
            if (HariLibur::cocokDenganTanggal($tanggal, $daftarLibur)) {
                $tanggal->addDay();

                continue;
            }

            $existing = Presensi::where('id_karyawan', $karyawan->id_karyawan)
                ->whereDate('tanggal', $tanggal->toDateString())
                ->first();

            // Menyimpan atau memperbarui baris presensi berstatus Izin/Sakit/Cuti apabila belum ada kehadiran nyata (jam_masuk kosong) pada tanggal ini.
            if (! $existing || $existing->jam_masuk === null) {
                Presensi::updateOrCreate(
                    ['id_karyawan' => $karyawan->id_karyawan, 'tanggal' => $tanggal->toDateString()],
                    [
                        'id_shift' => $karyawan->id_shift,
                        'status' => $statusPresensi,
                        'keterangan' => "{$izin->jenis}: {$izin->alasan}",
                        // Mengosongkan kolom sisi "pulang" apabila baris yang ditimpa sebelumnya berupa baris
                        // "TM" (jam_pulang terisi tanpa jam_masuk, mis. dari presensiPulang() tanpa presensi
                        // masuk) - tanpa ini, baris hasil timpaan tetap kontradiktif: berstatus Izin/Sakit/Cuti
                        // namun masih memiliki jam_pulang/foto_pulang peninggalan (perbaikan bug, konsisten
                        // dengan temuan pengujian mengenai baris TM yang tertimpa persetujuan izin).
                        'jam_pulang' => null,
                        'foto_pulang' => null,
                        'sumber_foto_pulang' => null,
                        'phash_foto_pulang' => null,
                        'foto_pulang_mirip_sebelumnya' => false,
                        'latitude_pulang' => null,
                        'longitude_pulang' => null,
                    ]
                );
            } else {
                $dilewati++;
            }

            $tanggal->addDay();
        }

        return $dilewati;
    }

    // Menandai presensi untuk pengajuan Izin/Sakit durasi "Jam" yang disetujui: baris presensi yang sudah memiliki kehadiran nyata tidak diubah sama sekali, sedangkan yang belum presensi masuk dibuatkan baris berstatus Izin/Sakit sebagai jaga-jaga; selalu mengembalikan 0.
    private function tandaiPresensiJam(Izin $izin): int
    {
        $karyawan = $izin->karyawan;
        $tanggal = $izin->tanggal_mulai->toDateString();

        $existing = Presensi::where('id_karyawan', $karyawan->id_karyawan)
            ->whereDate('tanggal', $tanggal)
            ->first();

        // Memastikan baris presensi dengan kehadiran nyata (jam_masuk terisi) tidak diubah sama sekali, agar status Hadir/Terlambat yang sebenarnya tidak hilang.
        if ($existing && $existing->jam_masuk !== null) {
            return 0;
        }

        // Menyimpan atau memperbarui baris presensi berstatus Izin/Sakit sebagai jaga-jaga, untuk kasus karyawan
        // belum presensi masuk sama sekali pada tanggal ini. Kolom 'keterangan' SENGAJA TIDAK diisi di sini -
        // kolom itu hanya untuk koreksi manual admin (lihat PresensiController::dataDetailPresensi()); kalimat
        // keterangan gabungan (masuk/pulang + kalimat izin) selalu dihitung otomatis saat ditampilkan, baik
        // sebelum maupun sesudah karyawan benar-benar presensi (perbaikan bug: sebelumnya kalimat statis di sini
        // tersimpan permanen dan menimpa kalimat otomatis begitu karyawan presensi masuk/pulang).
        Presensi::updateOrCreate(
            ['id_karyawan' => $karyawan->id_karyawan, 'tanggal' => $tanggal],
            [
                'id_shift' => $karyawan->id_shift,
                'status' => $izin->jenis === 'Sakit' ? 'Sakit' : 'Izin',
                // Lihat catatan yang sama pada tandaiPresensi(): mengosongkan sisa kolom "pulang" apabila baris
                // yang ditimpa sebelumnya berupa baris "TM" peninggalan presensiPulang() tanpa presensi masuk.
                'jam_pulang' => null,
                'foto_pulang' => null,
                'sumber_foto_pulang' => null,
                'phash_foto_pulang' => null,
                'foto_pulang_mirip_sebelumnya' => false,
                'latitude_pulang' => null,
                'longitude_pulang' => null,
            ]
        );

        return 0;
    }

    // Menentukan apakah karyawan sudah memiliki pengajuan Lembur (Menunggu/Disetujui) yang tanggalnya jatuh di dalam rentang periode Izin/Sakit/Cuti yang sedang diajukan/diedit.
    private function tumpangTindihLembur(int $idKaryawan, string $mulai, string $selesai): bool
    {
        return Izin::where('id_karyawan', $idKaryawan)
            ->where('jenis', 'Lembur')
            ->whereIn('status', ['Menunggu', 'Disetujui'])
            ->whereBetween('tanggal_mulai', [$mulai, $selesai])
            ->exists();
    }

    // Menentukan apakah karyawan sedang memiliki pengajuan Izin/Sakit/Cuti yang SUDAH DISETUJUI dan periodenya mencakup tanggal lembur yang diajukan/diedit, KECUALI pengajuan Izin/Sakit durasi "Jam" yang berakhir SEBELUM jam pulang shift karyawan (KONSEP AJUAN SAKIT/IZIN, kondisi "Durasi jam dalam rentang shift" tetap mengizinkan Ajuan Lembur). Pengajuan yang masih berstatus Menunggu sengaja tidak dihitung sebagai penghalang.
    private function tumpangTindihIzin(Karyawan $karyawan, string $tanggalLembur): bool
    {
        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', '<=', $tanggalLembur)
            ->whereDate('tanggal_selesai', '>=', $tanggalLembur)
            ->get()
            ->contains(fn (Izin $izin) => ! $this->izinJamBerakhirSebelumShift($izin->jenis, $izin->durasi, $izin->jam_selesai, $karyawan->shift));
    }

    // Menentukan apakah suatu pengajuan Izin/Sakit berdurasi "Jam" berakhir SEBELUM jam pulang shift karyawan (kondisi
    // "Durasi jam dalam rentang shift" pada KONSEP AJUAN SAKIT/IZIN), yang berarti karyawan kembali bekerja
    // sampai akhir shift sehingga tetap boleh diajukan/menerima Lembur pada tanggal yang sama. Bernilai false untuk
    // durasi "Hari" (sehari penuh) maupun izin "Jam" yang berakhir tepat di jam pulang shift, karena keduanya
    // TIDAK mengizinkan Ajuan Lembur menurut konsep tsb.
    private function izinJamBerakhirSebelumShift(string $jenis, string $durasi, ?string $jamSelesai, ?Shift $shift): bool
    {
        if ($durasi !== 'Jam' || ! in_array($jenis, ['Izin', 'Sakit'], true) || ! $jamSelesai || ! $shift || ! $shift->jam_pulang) {
            return false;
        }

        return Carbon::parse($jamSelesai)->format('H:i:s') < Carbon::parse($shift->jam_pulang)->format('H:i:s');
    }

    // Mencari data Hari Libur (baik pola Tanggal Tertentu maupun Hari Mingguan) milik karyawan yang bertabrakan
    // dengan suatu tanggal, atau null apabila tidak bertabrakan; dipakai untuk validasi pengajuan/pembaruan
    // Lembur - Lembur tidak boleh diajukan pada tanggal yang sama dengan Hari Libur apa pun jenisnya.
    private function cariLiburUntukTanggal(Karyawan $karyawan, Carbon $tanggal): ?HariLibur
    {
        return HariLibur::cariCocokDenganTanggal($tanggal, HariLibur::daftarUntuk($karyawan));
    }

    // Mencari tanggal PERTAMA dalam suatu rentang yang bertabrakan dengan Hari Libur milik karyawan (baik pola
    // Tanggal Tertentu maupun Hari Mingguan), beserta data Hari Libur yang cocok, atau null apabila tidak ada
    // satu pun tanggal dalam rentang yang bertabrakan. Dipakai untuk validasi pengajuan/pembaruan Izin/Sakit/
    // Cuti - pengajuan tsb tidak boleh mencakup tanggal yang sama dengan Hari Libur apa pun jenisnya.
    private function cariTanggalBertabrakanLibur(Karyawan $karyawan, string $mulai, string $selesai): ?array
    {
        $daftarLibur = HariLibur::daftarUntuk($karyawan);
        $tanggal = Carbon::parse($mulai);
        $akhir = Carbon::parse($selesai);

        while ($tanggal->lessThanOrEqualTo($akhir)) {
            $libur = HariLibur::cariCocokDenganTanggal($tanggal, $daftarLibur);
            if ($libur) {
                return ['tanggal' => $tanggal->copy(), 'libur' => $libur];
            }

            $tanggal->addDay();
        }

        return null;
    }

    // Mengambil daftar karyawan berstatus aktif beserta data user-nya, diurutkan berdasarkan nama, dipakai untuk mengisi pilihan karyawan pada form pengajuan.
    private function daftarKaryawan()
    {
        return Karyawan::with('user')
            ->whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            ->get()
            ->sortBy(fn ($k) => $k->user->nama)
            ->values();
    }

    // Mengambil daftar shift berstatus aktif, diurutkan berdasarkan nama, dipakai untuk mengisi pilihan shift pada form pengajuan Lembur.
    private function daftarShift()
    {
        return Shift::where('status', 'aktif')
            ->orderBy('nama_shift')
            ->get();
    }

    // Mengambil data karyawan milik akun user yang sedang login.
    private function currentKaryawan(): Karyawan
    {
        return Karyawan::where('id_user', $this->currentUserId())->firstOrFail();
    }

    // Mengambil id_user milik akun yang sedang login dari data sesi.
    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}