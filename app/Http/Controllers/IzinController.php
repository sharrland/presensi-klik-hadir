<?php

namespace App\Http\Controllers;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Shift;
use App\Support\KompresiGambar;
use App\Support\SearchTerm;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

// Digunakan untuk mengelola pengajuan izin, sakit, cuti, dan lembur, meliputi pengajuan, perubahan, persetujuan, penolakan, pembatalan, dan penghapusan beserta bukti lampirannya.
class IzinController extends Controller
{
    // Menentukan kolom yang diizinkan sebagai dasar pengurutan agar parameter sort dari pengguna tidak dapat memakai kolom di luar daftar.
    private const SORTABLE = ['karyawan', 'jenis', 'tanggal_mulai', 'status'];

    // Menentukan nama bulan yang digunakan pada pencarian berdasarkan nama bulan.
    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    // Menampilkan daftar pengajuan dalam bentuk tabel dengan fitur pencarian, filter status dan jenis, pengurutan, serta navigasi halaman; karyawan hanya melihat data miliknya.
    public function index(Request $request): View
    {
        // Mengambil role pengguna dari sesi login.
        $role = session('auth_user')['role'];

        // Menentukan kolom dan arah pengurutan berdasarkan parameter permintaan, dengan nilai bawaan tanggal mulai terbaru.
        $sort = in_array($request->input('sort'), self::SORTABLE, true) ? $request->input('sort') : 'tanggal_mulai';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        // Mengambil data pengajuan beserta informasi karyawan, user, dan shift.
        $query = Izin::with(['karyawan.user', 'shift'])
            // Menyediakan filter berdasarkan status dan jenis pengajuan.
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('jenis'), fn ($q) => $q->where('jenis', $request->jenis));

        // Mengurutkan berdasarkan nama karyawan melalui subquery pada tabel user, atau berdasarkan kolom lain secara langsung.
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
        // Menambahkan pengurutan tanggal mulai terbaru dan ID izin sebagai pengurutan lanjutan agar hasil konsisten.
        if ($sort !== 'tanggal_mulai') {
            $query->orderByDesc('tanggal_mulai');
        }
        $query->orderByDesc('id_izin');

        // Menyediakan pencarian berdasarkan jenis, status, alasan, nama karyawan (khusus admin), bulan, tahun, dan tanggal.
        $query->when($request->filled('q'), function ($q) use ($request, $role) {
            $term = trim((string) $request->q);
            $likeTerm = SearchTerm::like($term);
            $q->where(function ($q2) use ($term, $likeTerm, $role) {
                $q2->where('jenis', 'like', $likeTerm)
                    ->orWhere('status', 'like', $likeTerm)
                    ->orWhere('alasan', 'like', $likeTerm);

                // Membatasi pencarian nama karyawan hanya untuk admin.
                if ($role === 'admin') {
                    $q2->orWhereHas('karyawan.user', fn ($q3) => $q3->where('nama', 'like', $likeTerm));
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
        });

        // Membatasi tampilan data untuk non-admin hanya pada pengajuan milik karyawan yang sedang login.
        if ($role !== 'admin') {
            $query->where('id_karyawan', $this->currentKaryawan()->id_karyawan);
        }

        // Membagi data per 10 baris dan mempertahankan parameter pencarian serta pengurutan pada navigasi halaman.
        /** @var \Illuminate\Pagination\LengthAwarePaginator $izin */
        $izin = $query->paginate(10);
        $izin = $izin->withQueryString();

        // Menampilkan halaman daftar pengajuan beserta role dan kondisi pengurutan.
        return view('izin.izin', ['izin' => $izin, 'role' => $role, 'sort' => $sort, 'dir' => $dir]);
    }

    // Menampilkan halaman form pengajuan izin, sakit, atau cuti oleh karyawan.
    public function create(): View
    {
        return view('izin.izin-create');
    }

    // Menyimpan pengajuan izin, sakit, atau cuti milik karyawan yang sedang login setelah seluruh validasi terpenuhi.
    public function store(Request $request): RedirectResponse
    {
        // Memastikan jenis, durasi, tanggal, jam (jika durasi per jam), alasan, dan bukti gambar (JPG/PNG maksimal 5MB) valid sebelum diproses.
        $data = $request->validate([
            'jenis' => ['required', 'in:Izin,Sakit,Cuti'],
            'durasi' => ['required', 'in:Hari,Jam'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai', $this->aturanRentangMaksimal()],
            'jam_mulai' => ['nullable', 'date_format:H:i', 'required_if:durasi,Jam'],
            'jam_selesai' => ['nullable', 'date_format:H:i', 'required_if:durasi,Jam', 'after:jam_mulai'],
            'alasan' => ['nullable', 'string', 'max:1000'],
            'bukti' => ['nullable', 'array', 'max:' . Izin::MAKS_BUKTI],
            'bukti.*' => ['file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:5120'],
        ], $this->pesanValidasiBukti());

        // Mengambil data karyawan yang sedang login beserta shift-nya.
        $karyawan = $this->currentKaryawan()->loadMissing('shift');

        // Menangani kondisi ketika rentang tanggal bertabrakan dengan hari libur, sehingga pengajuan ditolak dengan pesan error.
        if ($bertabrakan = $this->cariTanggalBertabrakanLibur($karyawan, $data['tanggal_mulai'], $data['tanggal_selesai'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => "Tanggal {$bertabrakan['tanggal']->translatedFormat('d M Y')} merupakan hari libur ({$bertabrakan['libur']->jenis_libur}), sehingga tidak dapat diajukan sebagai {$data['jenis']}. Pilih tanggal yang berbeda.",
            ]);
        }

        // Memastikan durasi per jam sesuai dengan jam kerja shift karyawan.
        if ($error = $this->validasiDurasiJam($data, $karyawan->shift)) {
            return back()->withInput()->with('toast', ['type' => 'error', 'message' => $error]);
        }

        // Memastikan pengajuan sesuai dengan kebijakan yang berlaku.
        if ($error = $this->validasiKebijakan($data)) {
            return back()->withInput()->with('toast', ['type' => 'error', 'message' => $error]);
        }

        // Mengosongkan jam mulai dan jam selesai apabila durasi pengajuan berupa hari penuh.
        if ($data['durasi'] === 'Hari') {
            $data['jam_mulai'] = null;
            $data['jam_selesai'] = null;
        }

        // Menetapkan ID karyawan pada data pengajuan berdasarkan karyawan yang sedang login.
        $data['id_karyawan'] = $karyawan->id_karyawan;

        // Memastikan tidak ada pengajuan izin, sakit, atau cuti lain (menunggu atau disetujui) yang tanggalnya tumpang tindih.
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

        // Memastikan tidak ada pengajuan lembur yang tanggalnya tumpang tindih, kecuali izin per jam berakhir sebelum shift dimulai.
        if (! $this->izinJamBerakhirSebelumShift($data['jenis'], $data['durasi'], $data['jam_selesai'] ?? null, $karyawan->shift)
            && $this->tumpangTindihLembur($data['id_karyawan'], $data['tanggal_mulai'], $data['tanggal_selesai'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Anda sudah memiliki pengajuan lembur yang tanggalnya tumpang tindih dengan periode ini.',
            ]);
        }

        // Menyimpan file bukti ke storage dan menyusun daftar path serta nama file bukti sebagai data pengajuan; status awal adalah Menunggu.
        [$pathBukti, $namaBukti] = $this->simpanBuktiBaru($request->file('bukti', []));
        $data['bukti'] = Izin::susunDaftar($pathBukti);
        $data['bukti_nama_file'] = Izin::susunDaftar($namaBukti);
        $data['status'] = 'Menunggu';

        // Menyimpan pengajuan ke dalam tabel izin, dan menghapus file bukti yang telah diunggah apabila penyimpanan database gagal.
        try {
            Izin::create($data);
        } catch (\Throwable $e) {
            array_map(fn (string $path) => $this->hapusFileBukti($path), $pathBukti);

            throw $e;
        }

        // Menampilkan pesan sukses setelah pengajuan berhasil dikirim.
        Toast::success('Pengajuan izin berhasil dikirim, menunggu persetujuan admin.');

        // Mengarahkan pengguna ke halaman daftar pengajuan setelah proses penyimpanan.
        return redirect()->route('izin.index');
    }

    // Menampilkan halaman form pengajuan lembur untuk karyawan beserta daftar shift.
    public function createLembur(): View
    {
        return view('izin.izin-lembur-create', [
            'karyawan' => $this->daftarKaryawan(),
            'shiftList' => $this->daftarShift(),
        ]);
    }

    // Menyimpan pengajuan lembur untuk karyawan terpilih setelah seluruh validasi terpenuhi.
    public function storeLembur(Request $request): RedirectResponse
    {
        // Memastikan karyawan aktif, tanggal lembur (hari ini atau setelahnya), shift, jam mulai, jam selesai, dan alasan valid.
        $data = $request->validate([
            'id_karyawan' => ['required', 'integer', $this->aturanKaryawanAktif()],
            'tanggal_lembur' => ['required', 'date', 'after_or_equal:today'],
            'id_shift' => ['required', 'integer', 'exists:shift,id_shift'],
            'mulai_lembur' => ['required', 'date_format:H:i'],
            'selesai_lembur' => ['required', 'date_format:H:i'],
            'alasan' => ['nullable', 'string', 'max:1000'],
        ], $this->pesanValidasiLembur());

        // Mengambil data karyawan dan shift yang dipilih beserta tanggal lembur.
        $karyawan = Karyawan::findOrFail($data['id_karyawan']);
        $tanggalLembur = Carbon::parse($data['tanggal_lembur']);

        $shift = Shift::findOrFail($data['id_shift']);
        // Memastikan jam mulai lembur tidak lebih awal dari jam pulang shift, jika tidak proses ditolak dengan pesan validasi.
        $jamPulangShift = Carbon::parse($shift->jam_pulang)->format('H:i');
        if ($data['mulai_lembur'] < $jamPulangShift) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'mulai_lembur' => "Jam mulai lembur harus lebih besar atau sama dengan jam pulang shift ({$jamPulangShift}).",
            ]);
        }

        // Memastikan rentang jam lembur valid terhadap shift.
        $this->validasiRentangJamLembur($data['mulai_lembur'], $data['selesai_lembur'], $shift);

        // Menangani kondisi ketika karyawan sedang libur pada tanggal lembur, sehingga pengajuan ditolak dengan pesan error.
        if ($libur = $this->cariLiburUntukTanggal($karyawan, $tanggalLembur)) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => "Karyawan ini sedang libur ({$libur->jenis_libur}) pada tanggal tersebut. Pengajuan lembur tidak dapat dilakukan pada tanggal yang sama dengan hari libur, isi tanggal yang berbeda.",
            ]);
        }

        // Menangani kondisi ketika karyawan sudah memiliki pengajuan lembur lain (menunggu atau disetujui) pada tanggal yang sama.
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

        // Menangani kondisi ketika karyawan sedang cuti, izin, atau sakit yang telah disetujui pada tanggal lembur.
        if ($this->tumpangTindihIzin($karyawan->loadMissing('shift'), $data['tanggal_lembur'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Karyawan ini sedang cuti/izin/sakit (telah disetujui) pada tanggal tersebut. Jika tetap ingin mengajukan lembur, isi tanggal yang berbeda (selain tanggal pengajuan yang telah disetujui).',
            ]);
        }

        // Menyimpan pengajuan lembur ke dalam tabel izin dengan status Menunggu.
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

        // Menampilkan pesan sukses setelah pengajuan lembur berhasil dikirim.
        Toast::success('Pengajuan lembur berhasil dikirim, menunggu persetujuan karyawan.');

        // Mengarahkan pengguna ke halaman daftar pengajuan setelah proses penyimpanan.
        return redirect()->route('izin.index');
    }

    // Menampilkan halaman detail pengajuan untuk admin atau karyawan pemilik pengajuan.
    public function show(Izin $izin): View
    {
        // Membatasi akses detail hanya untuk admin atau karyawan pemilik pengajuan.
        $this->authorizeAkses($izin);

        // Menyiapkan informasi dampak libur mendadak apabila pengajuan berpotensi terpengaruh hari libur.
        $infoLiburMendadak = null;
        if (\App\Support\LiburMendadak::berpotensiTerdampak($izin)) {
            $daftarLibur = HariLibur::daftarUntuk($izin->karyawan);
            $infoLiburMendadak = \App\Support\LiburMendadak::pesanUntuk($izin, $daftarLibur);
        }

        // Menentukan hak memutuskan pengguna dan apakah pengajuan berstatus Menunggu sudah melewati tanggal pengajuannya sehingga hanya dapat ditolak.
        $bisaMemutuskan = $izin->status === 'Menunggu' && $this->berhakMemutuskan($izin);
        $terlewati = $izin->status === 'Menunggu' && $izin->terlewatiUntukDisetujui();

        // Menampilkan data pengajuan beserta role, status kepemilikan, hak memutuskan, status tanggal terlewati, dan informasi libur mendadak.
        return view('izin.izin-detail', [
            'item' => $izin,
            'role' => session('auth_user')['role'],
            'isPemilik' => $this->isPemilik($izin),
            'bisaMemutuskan' => $bisaMemutuskan,
            'terlewati' => $terlewati,
            'infoLiburMendadak' => $infoLiburMendadak,
        ]);
    }

    // Menampilkan halaman form ubah pengajuan; pengajuan lembur memakai form khusus lembur.
    public function edit(Izin $izin): View
    {
        // Membatasi akses ubah hanya untuk pengajuan yang boleh diubah oleh pengguna.
        $this->authorizeEdit($izin);

        // Menampilkan form ubah lembur beserta daftar karyawan dan shift untuk pengajuan berjenis lembur.
        if ($izin->jenis === 'Lembur') {
            return view('izin.izin-lembur-edit', [
                'item' => $izin,
                'karyawan' => $this->daftarKaryawan(),
                'shiftList' => $this->daftarShift(),
            ]);
        }

        // Menampilkan form ubah izin, sakit, atau cuti untuk pengajuan selain lembur.
        return view('izin.izin-edit', ['item' => $izin]);
    }

    // Memperbarui pengajuan izin, sakit, atau cuti; pengajuan lembur diarahkan ke proses pembaruan lembur.
    public function update(Request $request, Izin $izin): RedirectResponse
    {
        // Membatasi akses ubah hanya untuk pengajuan yang boleh diubah oleh pengguna.
        $this->authorizeEdit($izin);

        // Mengarahkan proses ke pembaruan lembur apabila pengajuan berjenis lembur.
        if ($izin->jenis === 'Lembur') {
            return $this->updateLembur($request, $izin);
        }

        // Memastikan jenis, durasi, tanggal, jam, alasan, bukti baru, dan daftar bukti yang akan dihapus valid sebelum diproses.
        $data = $request->validate([
            'jenis' => ['required', 'in:Izin,Sakit,Cuti'],
            'durasi' => ['required', 'in:Hari,Jam'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai', $this->aturanRentangMaksimal()],
            'jam_mulai' => ['nullable', 'date_format:H:i', 'required_if:durasi,Jam'],
            'jam_selesai' => ['nullable', 'date_format:H:i', 'required_if:durasi,Jam', 'after:jam_mulai'],
            'alasan' => ['nullable', 'string', 'max:1000'],
            'bukti' => ['nullable', 'array', 'max:' . Izin::MAKS_BUKTI],
            'bukti.*' => ['file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:5120'],
            'hapus_bukti' => ['nullable', 'array'],
            'hapus_bukti.*' => ['integer', 'min:0'],
        ], $this->pesanValidasiBukti());

        // Mengambil data karyawan pemilik pengajuan beserta shift-nya.
        $karyawanIzin = $izin->karyawan()->with('shift')->first();

        // Menangani kondisi ketika rentang tanggal bertabrakan dengan hari libur, sehingga perubahan ditolak dengan pesan error.
        if ($karyawanIzin && $bertabrakan = $this->cariTanggalBertabrakanLibur($karyawanIzin, $data['tanggal_mulai'], $data['tanggal_selesai'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => "Tanggal {$bertabrakan['tanggal']->translatedFormat('d M Y')} merupakan hari libur ({$bertabrakan['libur']->jenis_libur}), sehingga tidak dapat diajukan sebagai {$data['jenis']}. Pilih tanggal yang berbeda.",
            ]);
        }

        // Memastikan durasi per jam sesuai dengan jam kerja shift karyawan.
        if ($error = $this->validasiDurasiJam($data, $karyawanIzin?->shift)) {
            return back()->withInput()->with('toast', ['type' => 'error', 'message' => $error]);
        }

        // Memastikan perubahan sesuai dengan kebijakan yang berlaku.
        if ($error = $this->validasiKebijakan($data, $izin)) {
            return back()->withInput()->with('toast', ['type' => 'error', 'message' => $error]);
        }

        // Mengosongkan jam mulai dan jam selesai apabila durasi pengajuan berupa hari penuh.
        if ($data['durasi'] === 'Hari') {
            $data['jam_mulai'] = null;
            $data['jam_selesai'] = null;
        }

        // Memastikan tidak ada pengajuan izin, sakit, atau cuti lain (menunggu atau disetujui) yang tanggalnya tumpang tindih, dengan mengecualikan pengajuan ini.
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

        // Memastikan tidak ada pengajuan lembur yang tanggalnya tumpang tindih, kecuali izin per jam berakhir sebelum shift dimulai.
        if (! $this->izinJamBerakhirSebelumShift($data['jenis'], $data['durasi'], $data['jam_selesai'] ?? null, $karyawanIzin?->shift)
            && $this->tumpangTindihLembur($izin->id_karyawan, $data['tanggal_mulai'], $data['tanggal_selesai'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Anda sudah memiliki pengajuan lembur yang tanggalnya tumpang tindih dengan periode ini.',
            ]);
        }

        // Menentukan bukti lama yang dipertahankan dan yang dihapus berdasarkan pilihan pengguna, serta mengambil file bukti baru.
        $buktiLama = $izin->daftarBukti();
        $urutanHapus = array_map('intval', (array) $request->input('hapus_bukti', []));
        $buktiDipertahankan = array_values(array_filter($buktiLama, fn ($b, $i) => ! in_array($i, $urutanHapus, true), ARRAY_FILTER_USE_BOTH));
        $buktiDihapus = array_values(array_filter($buktiLama, fn ($b, $i) => in_array($i, $urutanHapus, true), ARRAY_FILTER_USE_BOTH));
        $fileBaru = $request->file('bukti', []);

        // Memastikan total bukti lama yang dipertahankan dan bukti baru tidak melebihi batas maksimal.
        if (count($buktiDipertahankan) + count($fileBaru) > Izin::MAKS_BUKTI) {
            return back()->withInput()->withErrors([
                'bukti' => 'Total bukti maksimal ' . Izin::MAKS_BUKTI . ' gambar. Hapus bukti lama terlebih dahulu bila ingin menambah gambar baru.',
            ]);
        }

        // Menyimpan file bukti baru lalu menyusun ulang daftar path dan nama file bukti sebagai data pengajuan.
        [$pathBaru, $namaBaru] = $this->simpanBuktiBaru($fileBaru);
        $data['bukti'] = Izin::susunDaftar(array_merge(array_column($buktiDipertahankan, 'path'), $pathBaru));
        $data['bukti_nama_file'] = Izin::susunDaftar(array_merge(array_column($buktiDipertahankan, 'nama'), $namaBaru));
        unset($data['hapus_bukti']);

        // Memperbarui pengajuan, dan menghapus file bukti baru yang telah diunggah apabila pembaruan database gagal.
        try {
            $izin->update($data);
        } catch (\Throwable $e) {
            array_map(fn (string $path) => $this->hapusFileBukti($path), $pathBaru);

            throw $e;
        }

        // Menghapus file bukti lama yang dipilih pengguna setelah pembaruan berhasil.
        foreach ($buktiDihapus as $bukti) {
            $this->hapusFileBukti($bukti['path']);
        }

        // Menampilkan pesan sukses setelah pengajuan berhasil diperbarui.
        Toast::success('Pengajuan izin berhasil diperbarui.');

        // Mengarahkan pengguna ke halaman daftar pengajuan setelah proses pembaruan.
        return redirect()->route('izin.index');
    }

    // Menyimpan file bukti ke storage privat dan mengembalikan daftar path serta nama asli file.
    private function simpanBuktiBaru(array $files): array
    {
        $path = [];
        $nama = [];

        foreach ($files as $file) {
            $tersimpan = $file->store('izin/bukti', 'presensi_private');
            $namaAsli = $file->getClientOriginalName();

            // Mengompres gambar bukti (sisi terpanjang dan ukuran target dari config/foto.php); bukti PNG diubah menjadi JPEG sehingga ekstensi nama file asli ikut disesuaikan.
            $tersimpanBaru = KompresiGambar::kompresBerkasTersimpan('presensi_private', $tersimpan, (int) config('foto.sisi_bukti', 1400), (int) config('foto.mutu_bukti', 78), (int) config('foto.target_bukti_kb', 700) * 1024);
            if ($tersimpanBaru !== $tersimpan) {
                $namaAsli = preg_replace('/\.[^.]+$/', '', $namaAsli) . '.jpg';
            }

            $path[] = $tersimpanBaru;
            $nama[] = $namaAsli;
        }

        return [$path, $nama];
    }

    // Menghapus file bukti dari storage privat, atau storage publik untuk data lama.
    private function hapusFileBukti(string $path): void
    {
        Storage::disk(Storage::disk('presensi_private')->exists($path) ? 'presensi_private' : 'public')->delete($path);
    }

    // Menyediakan pesan validasi untuk input bukti pengajuan.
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

    // Memvalidasi rentang jam lembur terhadap jam shift: jam tidak boleh sama, tidak boleh berada dalam jam shift, dan tidak boleh melebihi 24 jam.
    private function validasiRentangJamLembur(string $mulaiLembur, string $selesaiLembur, \App\Models\Shift $shift): void
    {
        // Memastikan jam selesai tidak sama dengan jam mulai lembur.
        if ($mulaiLembur === $selesaiLembur) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'selesai_lembur' => 'Jam selesai lembur tidak boleh sama persis dengan jam mulai lembur.',
            ]);
        }

        // Memastikan jam selesai lembur tidak berada dalam rentang jam kerja shift.
        $jamMasukShift = \Illuminate\Support\Carbon::parse($shift->jam_masuk)->format('H:i');
        $jamPulangShift = \Illuminate\Support\Carbon::parse($shift->jam_pulang)->format('H:i');

        if ($selesaiLembur >= $jamMasukShift && $selesaiLembur < $jamPulangShift) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'selesai_lembur' => "Jam selesai lembur tidak boleh berada dalam rentang jam shift ({$jamMasukShift}-{$jamPulangShift}).",
            ]);
        }

        // Menghitung durasi lembur (melewati tengah malam jika jam selesai lebih awal) dan memastikan tidak melebihi 24 jam.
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

    // Membuat aturan validasi kustom untuk membatasi rentang tanggal pengajuan maksimal 31 hari.
    private function aturanRentangMaksimal(int $maksimalHari = 31): \Closure
    {
        // Menghitung jumlah hari antara tanggal mulai dan tanggal selesai, lalu menolak jika melebihi batas maksimal.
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

    // Memvalidasi pengajuan per jam: hanya untuk izin atau sakit, pada tanggal yang sama, dan berada dalam rentang jam shift.
    private function validasiDurasiJam(array $data, ?\App\Models\Shift $shift = null): ?string
    {
        // Melewati pengecekan apabila durasi pengajuan bukan per jam.
        if ($data['durasi'] !== 'Jam') {
            return null;
        }

        // Menolak durasi per jam untuk pengajuan cuti.
        if ($data['jenis'] === 'Cuti') {
            return 'Durasi "Beberapa Jam" hanya berlaku untuk pengajuan Izin atau Sakit, bukan Cuti.';
        }

        // Memastikan tanggal mulai dan tanggal selesai sama untuk durasi per jam.
        if ($data['tanggal_mulai'] !== $data['tanggal_selesai']) {
            return 'Untuk durasi "Beberapa Jam", Tanggal Mulai dan Tanggal Selesai harus tanggal yang sama.';
        }

        // Memastikan jam mulai tidak lebih awal dari jam masuk shift dan jam selesai tidak lebih akhir dari jam pulang shift.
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

    // Memperbarui pengajuan lembur setelah seluruh validasi terpenuhi.
    private function updateLembur(Request $request, Izin $izin): RedirectResponse
    {
        // Memastikan karyawan aktif, tanggal lembur (wajib hari ini atau setelahnya jika tanggal diubah), shift, jam, dan alasan valid.
        $data = $request->validate([
            'id_karyawan' => ['required', 'integer', $this->aturanKaryawanAktif($izin->id_karyawan)],
            'tanggal_lembur' => array_merge(['required', 'date'], $request->input('tanggal_lembur') !== $izin->tanggal_mulai->toDateString() ? ['after_or_equal:today'] : []),
            'id_shift' => ['required', 'integer', 'exists:shift,id_shift'],
            'mulai_lembur' => ['required', 'date_format:H:i'],
            'selesai_lembur' => ['required', 'date_format:H:i'],
            'alasan' => ['nullable', 'string', 'max:1000'],
        ], $this->pesanValidasiLembur());

        // Mengambil data karyawan dan shift yang dipilih beserta tanggal lembur.
        $karyawan = Karyawan::findOrFail($data['id_karyawan']);
        $tanggalLembur = Carbon::parse($data['tanggal_lembur']);

        // Memastikan jam mulai lembur tidak lebih awal dari jam pulang shift, jika tidak proses ditolak dengan pesan validasi.
        $shift = Shift::findOrFail($data['id_shift']);
        $jamPulangShift = Carbon::parse($shift->jam_pulang)->format('H:i');
        if ($data['mulai_lembur'] < $jamPulangShift) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'mulai_lembur' => "Jam mulai lembur harus lebih besar atau sama dengan jam pulang shift ({$jamPulangShift}).",
            ]);
        }

        // Memastikan rentang jam lembur valid terhadap shift.
        $this->validasiRentangJamLembur($data['mulai_lembur'], $data['selesai_lembur'], $shift);

        // Menangani kondisi ketika karyawan sedang libur pada tanggal lembur, sehingga perubahan ditolak dengan pesan error.
        if ($libur = $this->cariLiburUntukTanggal($karyawan, $tanggalLembur)) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => "Karyawan ini sedang libur ({$libur->jenis_libur}) pada tanggal tersebut. Pengajuan lembur tidak dapat dilakukan pada tanggal yang sama dengan hari libur, isi tanggal yang berbeda.",
            ]);
        }

        // Menangani kondisi ketika karyawan sudah memiliki pengajuan lembur lain pada tanggal yang sama, dengan mengecualikan pengajuan ini.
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

        // Menangani kondisi ketika karyawan sedang cuti, izin, atau sakit yang telah disetujui pada tanggal lembur.
        if ($this->tumpangTindihIzin($karyawan->loadMissing('shift'), $data['tanggal_lembur'])) {
            return back()->withInput()->with('toast', [
                'type' => 'error',
                'message' => 'Karyawan ini sedang cuti/izin/sakit (telah disetujui) pada tanggal tersebut. Jika tetap ingin mengajukan lembur, isi tanggal yang berbeda (selain tanggal pengajuan yang telah disetujui).',
            ]);
        }

        // Memperbarui data lembur pada tabel izin berdasarkan hasil validasi.
        $izin->update([
            'id_karyawan' => $data['id_karyawan'],
            'tanggal_mulai' => $data['tanggal_lembur'],
            'tanggal_selesai' => $data['tanggal_lembur'],
            'id_shift' => $data['id_shift'],
            'jam_mulai' => $data['mulai_lembur'] ?? null,
            'jam_selesai' => $data['selesai_lembur'] ?? null,
            'alasan' => $data['alasan'] ?? null,
        ]);

        // Menampilkan pesan sukses setelah pengajuan lembur berhasil diperbarui.
        Toast::success('Pengajuan lembur berhasil diperbarui.');

        // Mengarahkan pengguna ke halaman daftar pengajuan setelah proses pembaruan.
        return redirect()->route('izin.index');
    }

    // Menghapus pengajuan beserta seluruh file bukti lampirannya.
    public function destroy(Izin $izin): RedirectResponse
    {
        // Membatasi akses hapus hanya untuk pengajuan yang boleh diubah oleh pengguna.
        $this->authorizeEdit($izin);

        // Menghapus data pengajuan lalu menghapus file bukti dari storage.
        $daftarBukti = $izin->daftarBukti();
        $izin->delete();
        foreach ($daftarBukti as $bukti) {
            $this->hapusFileBukti($bukti['path']);
        }

        // Menampilkan pesan sukses setelah pengajuan berhasil dihapus.
        Toast::success('Pengajuan berhasil dihapus.');

        return redirect()->route('izin.index');
    }

    // Menyetujui pengajuan oleh pihak yang berhak, kecuali lembur yang sudah melewati batas 24 jam dari tanggal kejadian dan izin yang sudah melewati tanggal pengajuan dengan karyawan yang sudah tercatat hadir.
    public function setujui(Izin $izin): RedirectResponse
    {
        // Menangani kondisi ketika pengguna tidak berhak memproses pengajuan ini.
        if (! $this->berhakMemutuskan($izin)) {
            Toast::error('Anda tidak berhak memproses pengajuan ini.');

            return back();
        }

        // Menangani kondisi ketika pengajuan lembur sudah kedaluwarsa sehingga tidak dapat disetujui lagi.
        if ($izin->status === 'Menunggu' && $izin->lemburKedaluwarsaUntukDisetujui()) {
            Toast::error('Pengajuan lembur ini sudah melewati 24 jam dari tanggal kejadian sehingga tidak bisa disetujui lagi.');

            return back();
        }

        // Menangani kondisi ketika pengajuan izin sudah melewati tanggal pengajuan dan karyawan sudah tercatat hadir sehingga tidak dapat disetujui lagi.
        if ($izin->status === 'Menunggu' && $izin->izinTerlewatiUntukDisetujui()) {
            Toast::error('Pengajuan ini sudah melewati tanggal izin dan karyawan sudah tercatat hadir sehingga tidak bisa disetujui lagi.');

            return back();
        }

        // Memproses keputusan persetujuan pengajuan.
        $this->putuskan($izin, 'Disetujui');

        return back();
    }

    // Menolak pengajuan oleh pihak yang berhak.
    public function tolak(Izin $izin): RedirectResponse
    {
        // Menangani kondisi ketika pengguna tidak berhak memproses pengajuan ini.
        if (! $this->berhakMemutuskan($izin)) {
            Toast::error('Anda tidak berhak memproses pengajuan ini.');

            return back();
        }

        // Memproses keputusan penolakan pengajuan.
        $this->putuskan($izin, 'Ditolak');

        return back();
    }

    // Menentukan hak memutuskan pengajuan: lembur diputuskan oleh karyawan pemilik, sedangkan izin, sakit, dan cuti diputuskan oleh admin.
    private function berhakMemutuskan(Izin $izin): bool
    {
        // Mengambil role pengguna dari sesi login.
        $role = session('auth_user')['role'];

        if ($izin->jenis === 'Lembur') {
            return $role === 'karyawan' && $izin->id_karyawan === $this->currentKaryawan()->id_karyawan;
        }

        return $role === 'admin';
    }

    // Membatasi akses lihat pengajuan berdasarkan role dan kepemilikan data.
    private function authorizeAkses(Izin $izin): void
    {
        // Mengambil role pengguna dari sesi login.
        $role = session('auth_user')['role'];

        // Menolak akses (403) apabila pengguna tidak berhak melihat pengajuan tersebut.
        abort_unless(
            \App\Support\Akses::bolehLihatIzin($role, $role === 'admin' ? null : $this->currentKaryawan()->id_karyawan, $izin),
            403
        );
    }

    // Membatasi akses ubah dan hapus hanya untuk pengajuan berstatus Menunggu milik pengguna yang bersangkutan.
    private function authorizeEdit(Izin $izin): void
    {
        abort_unless($izin->status === 'Menunggu' && $this->isPemilik($izin), 403);
    }

    // Menentukan apakah pengguna yang sedang login adalah pemilik pengajuan berdasarkan role dan ID karyawan.
    private function isPemilik(Izin $izin): bool
    {
        $role = session('auth_user')['role'];
        $idKaryawan = $role === 'karyawan' ? $this->currentKaryawan()->id_karyawan : null;

        return \App\Support\Akses::isPemilikIzin($role, $idKaryawan, $izin);
    }

    // Membuat aturan validasi agar karyawan yang dipilih berstatus aktif, dengan pengecualian karyawan yang sedang tercatat pada pengajuan.
    private function aturanKaryawanAktif(?int $idKaryawanSaatIni = null): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('karyawan', 'id_karyawan')->where(function ($q) use ($idKaryawanSaatIni) {
            $q->whereIn('id_user', \Illuminate\Support\Facades\DB::table('user')->where('status', 'aktif')->select('id_user'));
            if ($idKaryawanSaatIni !== null) {
                $q->orWhere('id_karyawan', $idKaryawanSaatIni);
            }
        });
    }

    // Menyediakan pesan validasi untuk input pengajuan lembur.
    private function pesanValidasiLembur(): array
    {
        return [
            'id_karyawan.exists' => 'Karyawan yang dipilih tidak ditemukan atau akunnya tidak aktif.',
            'tanggal_lembur.after_or_equal' => 'Tanggal lembur tidak boleh sebelum hari ini (lembur lampau tidak dapat lagi disetujui karyawan).',
            'alasan.max' => 'Alasan maksimal 1000 karakter.',
        ];
    }

    // Memvalidasi pengajuan berdasarkan kebijakan konfigurasi presensi: batas tanggal mundur, kewajiban alasan, dan jatah cuti tahunan.
    private function validasiKebijakan(array $data, ?Izin $izinLama = null): ?string
    {
        $jenis = $data['jenis'];
        $mulai = Carbon::parse($data['tanggal_mulai'])->startOfDay();

        // Memastikan tanggal mulai tidak melewati batas maksimal hari ke belakang sesuai jenis pengajuan.
        $mundur = config('presensi.maks_mundur_hari.' . $jenis);
        $tanggalDiubah = ! $izinLama || $izinLama->tanggal_mulai->toDateString() !== $mulai->toDateString();
        if ($mundur !== null && $tanggalDiubah && $mulai->lt(Carbon::today()->subDays((int) $mundur))) {
            return $mundur > 0
                ? "Pengajuan {$jenis} hanya boleh untuk tanggal mulai paling lambat {$mundur} hari ke belakang dari hari ini."
                : "Pengajuan {$jenis} tidak boleh untuk tanggal yang sudah lewat. Pilih tanggal hari ini atau setelahnya.";
        }

        // Memastikan alasan diisi untuk jenis pengajuan yang mewajibkan alasan.
        if (in_array($jenis, (array) config('presensi.alasan_wajib', []), true) && ! filled($data['alasan'] ?? null)) {
            return "Alasan wajib diisi untuk pengajuan {$jenis}.";
        }

        // Memastikan jatah cuti tahunan mencukupi dengan menghitung cuti yang sudah terpakai atau menunggu pada tahun yang sama.
        $jatah = (int) config('presensi.jatah_cuti_tahunan', 0);
        if ($jenis === 'Cuti' && ($data['durasi'] ?? 'Hari') === 'Hari' && $jatah > 0) {
            $tahun = $mulai->year;
            $awalTahun = Carbon::create($tahun, 1, 1)->startOfDay();
            $akhirTahun = Carbon::create($tahun, 12, 31)->startOfDay();
            // Menghitung jumlah hari cuti yang berada dalam batas tahun yang bersangkutan.
            $hitung = function (Carbon $dari, Carbon $sampai) use ($awalTahun, $akhirTahun): int {
                $dari = $dari->lt($awalTahun) ? $awalTahun : $dari;
                $sampai = $sampai->gt($akhirTahun) ? $akhirTahun : $sampai;

                return $sampai->lt($dari) ? 0 : $dari->diffInDays($sampai) + 1;
            };

            $baru = $hitung($mulai, Carbon::parse($data['tanggal_selesai'])->startOfDay());
            $idKaryawan = $izinLama?->id_karyawan ?? $this->currentKaryawan()->id_karyawan;

            // Menghitung total hari cuti terpakai atau menunggu pada tahun tersebut, tidak termasuk pengajuan yang sedang diubah.
            $terpakai = Izin::where('id_karyawan', $idKaryawan)
                ->where('jenis', 'Cuti')
                ->where('durasi', 'Hari')
                ->whereIn('status', ['Menunggu', 'Disetujui'])
                ->when($izinLama, fn ($q) => $q->where('id_izin', '!=', $izinLama->id_izin))
                ->whereDate('tanggal_mulai', '<=', $akhirTahun->toDateString())
                ->whereDate('tanggal_selesai', '>=', $awalTahun->toDateString())
                ->get(['tanggal_mulai', 'tanggal_selesai'])
                ->sum(fn (Izin $i) => $hitung($i->tanggal_mulai->copy()->startOfDay(), $i->tanggal_selesai->copy()->startOfDay()));

            // Menolak pengajuan dengan pesan rincian jatah apabila total cuti melebihi jatah tahunan.
            if ($terpakai + $baru > $jatah) {
                $sisa = max(0, $jatah - $terpakai);

                return "Jatah Cuti tahun {$tahun} tidak mencukupi: terpakai/menunggu {$terpakai} dari {$jatah} hari, sisa {$sisa} hari, sedangkan pengajuan ini {$baru} hari.";
            }
        }

        return null;
    }

    // Menyimpan keputusan (disetujui atau ditolak) pada pengajuan yang masih menunggu, dan menampilkan pesan hasilnya.
    private function putuskan(Izin $izin, string $status): void
    {
        // Memproses keputusan dalam satu transaksi dengan mengunci data pengajuan agar tidak diputuskan ganda secara bersamaan.
        [$diproses, $terlewati] = \Illuminate\Support\Facades\DB::transaction(function () use ($izin, $status) {
            // Mengambil data pengajuan terbaru dan menghentikan proses apabila statusnya sudah bukan Menunggu.
            $terkini = Izin::whereKey($izin->getKey())->lockForUpdate()->first();

            if (! $terkini || $terkini->status !== 'Menunggu') {
                return [null, 0];
            }

            // Menyimpan status keputusan beserta pemutus dan waktu keputusan apabila kolom jejak audit tersedia.
            $atributKeputusan = ['status' => $status];
            if (\App\Support\Skema::punya('izin', ['diputuskan_oleh', 'diputuskan_pada'])) {
                $atributKeputusan['diputuskan_oleh'] = session('auth_user.id_user');
                $atributKeputusan['diputuskan_pada'] = Carbon::now();
            }
            $terkini->update($atributKeputusan);

            // Menandai presensi karyawan hanya untuk izin, sakit, atau cuti yang disetujui (lembur tidak menandai presensi).
            $terlewati = ($status === 'Disetujui' && $terkini->jenis !== 'Lembur')
                ? $this->tandaiPresensi($terkini)
                : 0;

            return [$terkini, $terlewati];
        });

        // Menangani kondisi ketika pengajuan sudah diproses sebelumnya dengan menampilkan pesan error.
        if (! $diproses) {
            Toast::error('Pengajuan ini sudah diproses sebelumnya.');

            return;
        }

        $izin = $diproses;

        // Menampilkan pesan hasil keputusan untuk pengajuan lembur.
        if ($izin->jenis === 'Lembur') {
            Toast::success($status === 'Disetujui' ? 'Pengajuan lembur disetujui.' : 'Pengajuan lembur ditolak.');

            return;
        }

        // Menampilkan pesan hasil keputusan untuk pengajuan izin, termasuk jumlah hari yang dilewati karena karyawan sudah tercatat hadir.
        if ($status === 'Disetujui' && $terlewati > 0) {
            Toast::success("Pengajuan izin disetujui. {$terlewati} hari dilewati karena karyawan sudah tercatat hadir pada tanggal tersebut.");
        } else {
            Toast::success($status === 'Disetujui' ? 'Pengajuan izin disetujui.' : 'Pengajuan izin ditolak.');
        }
    }

    // Menandai data presensi karyawan sesuai jenis pengajuan yang disetujui pada setiap tanggal dalam rentang pengajuan, dan mengembalikan jumlah hari yang dilewati.
    private function tandaiPresensi(Izin $izin): int
    {
        // Mengarahkan pengajuan izin atau sakit per jam ke proses penandaan presensi per jam.
        if ($izin->jenis !== 'Cuti' && $izin->durasi === 'Jam') {
            return $this->tandaiPresensiJam($izin);
        }

        // Menentukan status presensi (Sakit, Cuti, atau Izin) berdasarkan jenis pengajuan.
        $karyawan = $izin->karyawan;
        $statusPresensi = match ($izin->jenis) {
            'Sakit' => 'Sakit',
            'Cuti' => 'Cuti',
            default => 'Izin',
        };

        // Mengambil daftar hari libur karyawan dan menyiapkan rentang tanggal pengajuan yang akan diproses.
        $daftarLibur = HariLibur::daftarUntuk($karyawan);
        $tanggal = Carbon::parse($izin->tanggal_mulai);
        $selesai = Carbon::parse($izin->tanggal_selesai);
        $dilewati = 0;

        // Memproses setiap tanggal dalam rentang pengajuan satu per satu.
        while ($tanggal->lessThanOrEqualTo($selesai)) {
            // Melewati tanggal yang bertepatan dengan hari libur karyawan.
            if (HariLibur::cocokDenganTanggal($tanggal, $daftarLibur)) {
                $tanggal->addDay();

                continue;
            }

            // Mengambil data presensi yang sudah ada pada tanggal tersebut.
            $existing = Presensi::where('id_karyawan', $karyawan->id_karyawan)
                ->whereDate('tanggal', $tanggal->toDateString())
                ->first();

            // Menyimpan status presensi pengajuan apabila karyawan belum tercatat hadir (belum ada jam masuk).
            if (! $existing || $existing->jam_masuk === null) {
                Presensi::updateOrCreate(
                    ['id_karyawan' => $karyawan->id_karyawan, 'tanggal' => $tanggal->toDateString()],
                    [
                        'id_shift' => $karyawan->id_shift,
                        'status' => $statusPresensi,
                        'keterangan' => "{$izin->jenis}: {$izin->alasan}",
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
                // Menghitung tanggal yang dilewati karena karyawan sudah tercatat hadir.
                $dilewati++;
            }

            $tanggal->addDay();
        }

        // Mengembalikan jumlah tanggal yang dilewati.
        return $dilewati;
    }

    // Menandai presensi karyawan pada tanggal izin atau sakit per jam sebagai data sementara apabila belum tercatat hadir.
    private function tandaiPresensiJam(Izin $izin): int
    {
        $karyawan = $izin->karyawan;
        $tanggal = $izin->tanggal_mulai->toDateString();

        // Mengambil data presensi yang sudah ada pada tanggal tersebut.
        $existing = Presensi::where('id_karyawan', $karyawan->id_karyawan)
            ->whereDate('tanggal', $tanggal)
            ->first();

        // Melewati proses apabila karyawan sudah tercatat hadir pada tanggal tersebut.
        if ($existing && $existing->jam_masuk !== null) {
            return 0;
        }

        // Menyimpan status presensi izin atau sakit dan mengosongkan data presensi pulang pada tanggal tersebut.
        Presensi::updateOrCreate(
            ['id_karyawan' => $karyawan->id_karyawan, 'tanggal' => $tanggal],
            [
                'id_shift' => $karyawan->id_shift,
                'status' => $izin->jenis === 'Sakit' ? 'Sakit' : 'Izin',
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

    // Memeriksa apakah terdapat pengajuan lembur (menunggu atau disetujui) yang tanggalnya berada dalam rentang yang diberikan.
    private function tumpangTindihLembur(int $idKaryawan, string $mulai, string $selesai): bool
    {
        return Izin::where('id_karyawan', $idKaryawan)
            ->where('jenis', 'Lembur')
            ->whereIn('status', ['Menunggu', 'Disetujui'])
            ->whereBetween('tanggal_mulai', [$mulai, $selesai])
            ->exists();
    }

    // Memeriksa apakah karyawan memiliki izin, sakit, atau cuti yang telah disetujui pada tanggal lembur, kecuali izin per jam yang berakhir sebelum jam pulang shift.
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

    // Menentukan apakah izin atau sakit per jam berakhir sebelum jam pulang shift.
    private function izinJamBerakhirSebelumShift(string $jenis, string $durasi, ?string $jamSelesai, ?Shift $shift): bool
    {
        if ($durasi !== 'Jam' || ! in_array($jenis, ['Izin', 'Sakit'], true) || ! $jamSelesai || ! $shift || ! $shift->jam_pulang) {
            return false;
        }

        return Carbon::parse($jamSelesai)->format('H:i:s') < Carbon::parse($shift->jam_pulang)->format('H:i:s');
    }

    // Mengambil data hari libur karyawan yang cocok dengan tanggal tertentu.
    private function cariLiburUntukTanggal(Karyawan $karyawan, Carbon $tanggal): ?HariLibur
    {
        return HariLibur::cariCocokDenganTanggal($tanggal, HariLibur::daftarUntuk($karyawan));
    }

    // Mencari tanggal pertama dalam rentang pengajuan yang bertabrakan dengan hari libur karyawan.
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

    // Mengambil daftar karyawan aktif beserta informasi user, diurutkan berdasarkan nama.
    private function daftarKaryawan()
    {
        return Karyawan::with('user')
            ->whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            ->get()
            ->sortBy(fn ($k) => $k->user->nama)
            ->values();
    }

    // Mengambil daftar shift aktif yang diurutkan berdasarkan nama shift.
    private function daftarShift()
    {
        return Shift::where('status', 'aktif')
            ->orderBy('nama_shift')
            ->get();
    }

    // Mengambil data karyawan milik pengguna yang sedang login.
    private function currentKaryawan(): Karyawan
    {
        return Karyawan::where('id_user', $this->currentUserId())->firstOrFail();
    }

    // Mengambil ID user yang sedang login dari data sesi.
    private function currentUserId(): int
    {
        return request()->session()->get('auth_user')['id_user'];
    }
}