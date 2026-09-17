<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use App\Models\Presensi;

class HariLibur extends Model
{
    use SoftDeletes;

    protected $table = 'hari_libur';
    protected $primaryKey = 'id_libur';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan daftar slug dan label hari untuk pola libur "Hari Mingguan" (berulang tiap minggu).
    const HARI = [
        'senin' => 'Senin',
        'selasa' => 'Selasa',
        'rabu' => 'Rabu',
        'kamis' => 'Kamis',
        'jumat' => 'Jumat',
        'sabtu' => 'Sabtu',
        'minggu' => 'Minggu',
    ];

    // Menentukan pemetaan nomor hari ISO (1=Senin s.d. 7=Minggu) ke slug yang dipakai pada kolom daftar_hari_mingguan.
    private const HARI_ISO_SLUG = [
        1 => 'senin', 2 => 'selasa', 3 => 'rabu', 4 => 'kamis',
        5 => 'jumat', 6 => 'sabtu', 7 => 'minggu',
    ];

    // Menentukan kolom yang boleh diisi secara massal untuk data Hari Libur.
    protected $fillable = [
        'tanggal_mulai', 'tanggal_selesai', 'jenis_libur', 'id_karyawan', 'keterangan',
        'pola_libur', 'daftar_hari_mingguan', 'tipe_akhir_berulang',
    ];

    // Menentukan tipe data hasil casting untuk kolom tanggal dan kolom array daftar hari mingguan.
    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'daftar_hari_mingguan' => 'array',
    ];

    // Mengambil data karyawan terkait hari libur ini; bernilai null pada relasi berarti hari libur berlaku untuk semua karyawan.
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'id_karyawan', 'id_karyawan');
    }

    // Mengambil daftar Hari Libur yang berlaku untuk karyawan tertentu, yaitu yang berlaku umum (id_karyawan kosong) maupun yang khusus untuk karyawan tsb.
    // Hanya menyertakan data yang masih aktif (belum dihapus); dipakai untuk logika bisnis presensi yang berjalan saat ini (mis. menentukan target jam kerja hari ini).
    public static function daftarUntuk(Karyawan $karyawan): Collection
    {
        return static::where(fn ($q) => $q->whereNull('id_karyawan')->orWhere('id_karyawan', $karyawan->id_karyawan))->get();
    }

    // Menentukan apakah suatu tanggal termasuk hari libur, baik berdasarkan pola Tanggal Tertentu maupun pola Hari Mingguan, dari daftar libur yang berlaku.
    public static function cocokDenganTanggal(Carbon $tanggal, Collection $daftarLibur): bool
    {
        return self::cariCocokDenganTanggal($tanggal, $daftarLibur) !== null;
    }

    // Menentukan urutan prioritas jenis libur, dipakai oleh cariCocokDenganTanggal() ketika pada tanggal yang
    // sama terdapat LEBIH DARI SATU jenis libur yang cocok (baik dari pola yang sama maupun pola berbeda).
    // Nilai lebih kecil = lebih diprioritaskan. Urutan: Nasional > Operasional > Khusus > Lainnya > Rutin.
    //
    // CATATAN PERUBAHAN ATURAN: sejak versi ini, pengecekan duplikat/irisan pada HariLiburController::validasi()
    // HANYA dilakukan pada masing-masing pola libur (sesama Tanggal Tertentu, atau sesama Hari Mingguan) - TIDAK
    // LAGI lintas pola. Akibatnya, aturan pola Tanggal Tertentu dan pola Hari Mingguan kini BISA beririsan pada
    // tanggal yang sama tanpa ditolak saat disimpan, sehingga Rekap Presensi bulanan memerlukan aturan prioritas
    // jenis untuk menentukan satu jenis libur mana yang ditampilkan.
    private const PRIORITAS_JENIS = [
        'Nasional' => 1,
        'Operasional' => 2,
        'Khusus' => 3,
        'Lainnya' => 4,
        'Rutin' => 5,
    ];

    // Mencari data Hari Libur (baik pola Tanggal Tertentu maupun Hari Mingguan) dari daftar libur yang berlaku, yang cocok dengan
    // tanggal yang diberikan, atau null apabila tidak ada yang cocok. Dipakai ketika detail hari libur yang cocok perlu ditampilkan
    // (mis. jenis libur untuk tooltip Rekap Presensi), bukan sekadar status cocok/tidaknya seperti cocokDenganTanggal().
    // Apabila pada tanggal yang sama terdapat lebih dari satu jenis libur yang cocok (dari pola apa pun, karena
    // duplikat/irisan kini hanya dicek pada masing-masing pola - lihat PRIORITAS_JENIS di atas), yang ditampilkan
    // adalah yang jenis liburnya PALING PRIORITAS menurut PRIORITAS_JENIS, terlepas dari pola maupun urutan
    // aslinya di $daftarLibur.
    //
    // CATATAN PERUBAHAN ATURAN: sebelumnya method ini (lewat HariLibur::daftarUntukTermasukTerhapus()) tetap
    // memakai data yang sudah dihapus (soft delete) untuk tanggal yang sudah lewat, supaya Rekap Presensi bulan
    // yang sudah berlalu "tetap tercatat" walau Hari Libur-nya kemudian dihapus. Aturan itu sudah DIHAPUS karena
    // tumpang tindih dengan aturan hapus/edit Hari Libur yang baru (lihat HariLibur::bisaDihapus() dan
    // HariLiburController): sebuah Hari Libur HANYA BISA dihapus selama BELUM TERJADI (belum mulai berjalan sama
    // sekali), sehingga tidak pernah ada tanggal yang sudah lewat/terekap yang perlu "diselamatkan". Begitu Hari
    // Libur yang belum terjadi dihapus, tanggal-tanggalnya harus langsung berhenti dianggap Libur di Rekap
    // Presensi (rekap bersih, tidak ada status Libur) - karena itu data yang sudah dihapus (trashed) di sini
    // SELALU diabaikan, tanpa pengecualian tanggal lewat/akan datang.
    public static function cariCocokDenganTanggal(Carbon $tanggal, Collection $daftarLibur): ?self
    {
        $daftarLibur = $daftarLibur->reject(fn (self $lib) => $lib->trashed())->values();

        // Mengumpulkan seluruh baris (pola apa pun) yang cocok dengan tanggal ini.
        $cocok = $daftarLibur->filter(fn (self $lib) => self::cocokTunggal($lib, $tanggal));

        if ($cocok->isEmpty()) {
            return null;
        }

        // Mengurutkan berdasarkan prioritas jenis lalu mengambil yang paling prioritas; sortBy() bersifat stabil
        // sehingga apabila jenisnya sama, urutan asli di $daftarLibur tetap dipertahankan.
        return $cocok->sortBy(fn (self $lib) => self::PRIORITAS_JENIS[$lib->jenis_libur] ?? 99)->first();
    }

    // Menentukan apakah satu baris Hari Libur ($lib), pola apa pun (Tanggal Tertentu maupun Hari Mingguan), cocok
    // dengan tanggal tertentu. Dipakai oleh cariCocokDenganTanggal() di atas.
    private static function cocokTunggal(self $lib, Carbon $tanggal): bool
    {
        if ($lib->pola_libur === 'hari_mingguan') {
            return self::cocokHariMingguanTunggal($lib, $tanggal);
        }

        return $lib->tanggal_mulai && $lib->tanggal_selesai
            && $tanggal->betweenIncluded($lib->tanggal_mulai, $lib->tanggal_selesai);
    }

    // Menentukan apakah satu baris Hari Libur pola Hari Mingguan ($lib) cocok dengan tanggal tertentu. Dipakai
    // oleh cocokTunggal() di atas, supaya logika pencocokan pola Hari Mingguan tetap satu sumber kebenaran.
    private static function cocokHariMingguanTunggal(self $lib, Carbon $tanggal): bool
    {
        $slug = self::HARI_ISO_SLUG[$tanggal->dayOfWeekIso] ?? null;
        // Memastikan hari pada tanggal yang diperiksa termasuk dalam daftar hari mingguan yang dipilih sebelum dianggap cocok.
        if (! $slug || ! in_array($slug, $lib->daftar_hari_mingguan ?? [], true)) {
            return false;
        }
        // Memastikan tanggal yang diperiksa sudah melewati tanggal mulai berlakunya pola mingguan ini.
        if ($lib->tanggal_mulai && $tanggal->lt($lib->tanggal_mulai)) {
            return false;
        }
        // Memastikan tanggal yang diperiksa belum melewati batas akhir berulang, khusus untuk tipe akhir "pilih_tanggal".
        if ($lib->tipe_akhir_berulang === 'pilih_tanggal' && $lib->tanggal_selesai && $tanggal->gt($lib->tanggal_selesai)) {
            return false;
        }

        return true;
    }

    // Menentukan apakah pola libur pada baris ini berjenis Hari Mingguan.
    public function isHariMingguan(): bool
    {
        return $this->pola_libur === 'hari_mingguan';
    }

    // Memeriksa apakah pada sebagian tanggal yang dicakup baris ini terdapat Hari Libur AKTIF lain (pola apa
    // pun, cakupan karyawan apa pun) yang jenisnya lebih prioritas sehingga "menang" pada Rekap Presensi (lihat
    // cariCocokDenganTanggal() dan PRIORITAS_JENIS di atas) - konsekuensi dari penghapusan pengecekan duplikat/
    // irisan LINTAS POLA (lihat Temuan W6 laporan pengujian): dua baris berpola berbeda kini bisa aktif
    // bersamaan pada tanggal yang sama tanpa ditolak saat disimpan, sehingga admin perlu diberi tahu apabila
    // baris ini ternyata "tertutupi" oleh jenis lain pada sebagian tanggalnya. Mengembalikan jenis libur
    // pemenangnya (string) bila ditemukan, atau null bila tidak ada yang tertutupi.
    //
    // CATATAN: ini adalah heuristik peringatan dini untuk membantu admin, BUKAN jaminan mutlak. Untuk
    // kesederhanaan, pengecekan menyamaratakan seluruh cakupan karyawan (tidak membedakan cakupan spesifik vs
    // umum secara ketat seperti terapkanCakupanKaryawan()) dan, untuk pola Hari Mingguan tanpa batas akhir,
    // hanya memeriksa maksimal 90 hari sejak hari ini/tanggal mulai (mana yang lebih akhir) agar tidak memindai
    // tanpa batas ke masa depan.
    public function tertutupiJenisLain(): ?string
    {
        if ($this->trashed() || ! $this->tanggal_mulai) {
            return null;
        }

        $awal = $this->tanggal_mulai->copy()->max(Carbon::today());
        $batasMaks = $awal->copy()->addDays(90);
        $akhir = $this->tanggal_selesai ? $this->tanggal_selesai->copy()->min($batasMaks) : $batasMaks;

        if ($awal->gt($akhir)) {
            return null;
        }

        $daftarLibur = static::where('id_libur', '!=', $this->id_libur)->get()->push($this);

        for ($tgl = $awal->copy(); $tgl->lte($akhir); $tgl->addDay()) {
            if (! self::cocokTunggal($this, $tgl)) {
                continue;
            }

            $pemenang = self::cariCocokDenganTanggal($tgl, $daftarLibur);
            if ($pemenang && $pemenang->id_libur !== $this->id_libur) {
                return $pemenang->jenis_libur;
            }
        }

        return null;
    }

    // Menampilkan label ringkas pola libur, berupa rentang tanggal untuk pola Tanggal Tertentu atau daftar nama hari untuk pola Hari Mingguan.
    public function labelPola(): string
    {
        // Menentukan format label untuk pola Tanggal Tertentu, berupa satu tanggal atau rentang tanggal.
        if (! $this->isHariMingguan()) {
            return $this->tanggal_mulai?->equalTo($this->tanggal_selesai)
                ? $this->tanggal_mulai?->translatedFormat('d M Y')
                : $this->tanggal_mulai?->translatedFormat('d M Y') . ' – ' . $this->tanggal_selesai?->translatedFormat('d M Y');
        }

        // Menyusun daftar nama hari terpilih untuk ditampilkan pada label pola Hari Mingguan.
        $hariTerpilih = collect($this->daftar_hari_mingguan ?? [])
            ->map(fn ($h) => self::HARI[$h] ?? $h)
            ->implode(', ');

        return 'Setiap ' . $hariTerpilih;
    }

    // Menampilkan keterangan rentang tanggal berlakunya pola Hari Mingguan sebagai baris kedua pada halaman daftar; null untuk pola Tanggal Tertentu.
    public function labelRentangMingguan(): ?string
    {
        // Memastikan keterangan ini hanya dibuat untuk pola Hari Mingguan.
        if (! $this->isHariMingguan()) {
            return null;
        }

        $mulai = 'Mulai ' . $this->tanggal_mulai?->translatedFormat('d M Y');

        // Menangani kondisi ketika pola berulang memiliki tanggal akhir tertentu yang dipilih admin.
        if ($this->tipe_akhir_berulang === 'pilih_tanggal' && $this->tanggal_selesai) {
            return $mulai . ' – ' . $this->tanggal_selesai->translatedFormat('d M Y');
        }

        return $mulai . ' · Berlaku Terus';
    }

    // Menentukan apakah aturan Hari Libur ini sudah sepenuhnya terjadi (tanggal berlakunya sudah lewat), sehingga
    // hanya bisa dilihat detailnya dan tidak lagi dapat diubah/dihapus. Pola Tanggal Tertentu dianggap sudah
    // terjadi apabila tanggal_selesai sudah lewat hari ini (hari terakhir libur itu sendiri belum dianggap
    // "sudah terjadi", karena hari itu masih sedang berlangsung). Pola Hari Mingguan hanya dianggap sudah
    // terjadi apabila memiliki batas akhir tertentu (tipe_akhir_berulang 'pilih_tanggal') yang sudah lewat;
    // pola tanpa batas akhir ("Berlaku Terus") tidak pernah dianggap sudah terjadi karena akan terus berulang.
    public function sudahTerjadi(): bool
    {
        if ($this->isHariMingguan()) {
            return $this->tipe_akhir_berulang === 'pilih_tanggal'
                && $this->tanggal_selesai
                && $this->tanggal_selesai->lt(Carbon::today());
        }

        return $this->tanggal_selesai !== null && $this->tanggal_selesai->lt(Carbon::today());
    }

    // Menentukan apakah aturan Hari Libur ini SUDAH MULAI BERJALAN (tanggal_mulai sudah lewat atau hari ini)
    // namun BELUM sepenuhnya berakhir (lihat sudahTerjadi()). Berlaku untuk KEDUA pola:
    // - Pola Tanggal Tertentu: kondisi ini terjadi saat hari ini berada di antara tanggal_mulai dan
    //   tanggal_selesai (mis. libur beberapa hari yang sedang berlangsung, atau hari terakhir libur satu-hari).
    // - Pola Hari Mingguan: kondisi ini terjadi saat mulai berlaku sudah lewat namun belum ada batas akhir
    //   yang sudah lewat pula.
    // Pada kondisi ini sebagian tanggal dalam periode ini sudah terekap di Rekap Presensi, sehingga hanya
    // Tanggal Selesai/Sampai Tanggal yang boleh diubah (lihat HariLiburController::update()) dan baris ini
    // tidak boleh dihapus (lihat bisaDihapus()).
    public function sedangBerjalan(): bool
    {
        return $this->tanggal_mulai !== null
            && $this->tanggal_mulai->lte(Carbon::today())
            && ! $this->sudahTerjadi();
    }

    // Menentukan apakah aturan Hari Libur ini boleh dihapus. Berlaku untuk kedua pola: baris ini boleh dihapus
    // selama BELUM DIMULAI SAMA SEKALI (tanggal_mulai masih di masa depan, atau kosong). Begitu periodenya
    // sudah mulai berjalan (sedangBerjalan()) atau sudah berakhir (sudahTerjadi()), baris ini tidak boleh
    // dihapus lagi karena sebagian tanggalnya sudah terekap di Rekap Presensi.
    public function bisaDihapus(): bool
    {
        return ! $this->sudahTerjadi() && ! $this->sedangBerjalan();
    }

    // Menerapkan filter cakupan karyawan untuk pengecekan DUPLIKAT, MELIPUTI cakupan silang (lihat Temuan #2
    // laporan pengujian - sebelumnya hanya membandingkan umum-vs-umum atau spesifik-vs-spesifik secara eksklusif,
    // sehingga duplikat lintas cakupan pada tanggal yang sama tidak pernah terdeteksi):
    // - Saat memeriksa Hari Libur UMUM baru ($idKaryawan null): dibandingkan terhadap SEMUA baris aktif lain
    //   (baik umum maupun spesifik milik karyawan mana pun), karena Hari Libur umum yang beririsan dengan Hari
    //   Libur spesifik milik karyawan mana pun tetap menimbulkan ambiguitas jenis/nama libur untuk karyawan tsb.
    // - Saat memeriksa Hari Libur SPESIFIK baru ($idKaryawan diisi): dibandingkan terhadap baris spesifik milik
    //   karyawan yang SAMA, ATAU baris umum, tapi TIDAK terhadap baris spesifik milik karyawan lain (yang
    //   memang tidak relevan/tidak beririsan secara cakupan).
    private static function terapkanCakupanKaryawan(Builder $query, ?int $idKaryawan): Builder
    {
        if ($idKaryawan === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($idKaryawan) {
            $q->where('id_karyawan', $idKaryawan)->orWhereNull('id_karyawan');
        });
    }

    // Menerapkan filter irisan rentang tanggal (pola Tanggal Tertentu) pada query builder yang diberikan, dalam cakupan karyawan yang sama.
    private static function terapkanIrisanTanggal(Builder $query, ?int $idKaryawan, string $mulai, string $selesai): Builder
    {
        return self::terapkanCakupanKaryawan(
            $query->where('pola_libur', 'tanggal_tertentu'),
            $idKaryawan
        )
            ->where('tanggal_mulai', '<=', $selesai)
            ->where('tanggal_selesai', '>=', $mulai);
    }

    // Mencari data Hari Libur pola Tanggal Tertentu yang MASIH AKTIF dan tanggalnya beririsan dengan rentang yang diberikan
    // dalam cakupan karyawan yang sama. $kecuali dipakai untuk mengecualikan baris
    // itu sendiri saat proses ubah (edit) data.
    public static function duplikatTanggalAktif(?int $idKaryawan, string $mulai, string $selesai, ?int $kecuali = null): ?self
    {
        return self::terapkanIrisanTanggal(static::query(), $idKaryawan, $mulai, $selesai)
            ->when($kecuali, fn ($q) => $q->where('id_libur', '!=', $kecuali))
            ->first();
    }

    // Mencari riwayat data Hari Libur pola Tanggal Tertentu yang SUDAH DIHAPUS namun tanggalnya beririsan dengan rentang yang
    // diberikan dalam cakupan karyawan yang sama, dipakai untuk meminta konfirmasi admin (bukan penolakan permanen)
    // sebelum menyimpan data baru pada tanggal yang sama - lihat HariLiburController::validasi().
    public static function riwayatTanggalTerhapus(?int $idKaryawan, string $mulai, string $selesai): ?self
    {
        return self::terapkanIrisanTanggal(static::onlyTrashed(), $idKaryawan, $mulai, $selesai)->first();
    }

    // Mencari data Hari Libur pola Hari Mingguan yang MASIH AKTIF, dalam cakupan karyawan yang sama, yang salah satu harinya
    // sama dengan daftar hari baru DAN periode berlakunya beririsan dengan periode baru. Tanggal selesai bernilai null berarti periode berlaku tanpa batas akhir.
    // $kecuali dipakai untuk mengecualikan baris itu sendiri saat proses ubah (edit) data.
    public static function duplikatHariAktif(?int $idKaryawan, array $daftarHari, string $mulaiBerlaku, ?string $sampaiTanggal, ?int $kecuali = null): ?self
    {
        $baruMulai = Carbon::parse($mulaiBerlaku);
        $baruSelesai = $sampaiTanggal ? Carbon::parse($sampaiTanggal) : null;

        return self::terapkanCakupanKaryawan(
            static::query()->where('pola_libur', 'hari_mingguan'),
            $idKaryawan
        )
            ->when($kecuali, fn ($q) => $q->where('id_libur', '!=', $kecuali))
            ->get()
            ->first(function (self $lib) use ($daftarHari, $baruMulai, $baruSelesai) {
                // Memastikan ada hari yang sama-sama dipilih pada kedua data sebelum periode dibandingkan.
                if (empty(array_intersect($daftarHari, $lib->daftar_hari_mingguan ?? []))) {
                    return false;
                }

                // Membandingkan irisan periode; tanggal_selesai lama atau baru bernilai null berarti berlaku tanpa batas akhir.
                $mulaiBeririsan = ! $lib->tanggal_selesai || $baruMulai->lte($lib->tanggal_selesai);
                $selesaiBeririsan = ! $baruSelesai || $baruSelesai->gte($lib->tanggal_mulai);

                return $mulaiBeririsan && $selesaiBeririsan;
            });
    }

    // Mencari data Presensi (kehadiran) yang SUDAH TERJADI (tanggalnya sudah lewat atau hari ini) yang akan
    // tertindih oleh periode Hari Libur pola Tanggal Tertentu yang diberikan, dalam cakupan karyawan yang sesuai
    // ($idKaryawan null berarti Hari Libur UMUM, sehingga dicek terhadap data presensi SEMUA karyawan; $idKaryawan
    // diisi berarti Hari Libur SPESIFIK, hanya dicek terhadap data presensi karyawan tsb). Dipakai untuk menolak
    // penyimpanan/pembaruan Hari Libur yang akan menimpa riwayat presensi yang sudah tercatat menjadi status
    // Libur, karena tanggal tsb sudah benar-benar terjadi (karyawan sudah/seharusnya presensi pada hari itu).
    public static function presensiTertindihTanggal(?int $idKaryawan, string $mulai, string $selesai): ?Presensi
    {
        $hariIni = Carbon::today()->toDateString();

        return Presensi::whereBetween('tanggal', [$mulai, $selesai])
            ->where('tanggal', '<=', $hariIni)
            ->when($idKaryawan, fn (Builder $q) => $q->where('id_karyawan', $idKaryawan))
            ->orderBy('tanggal')
            ->first();
    }

    // Versi presensiTertindihTanggal() di atas untuk pola Hari Mingguan: hanya tanggal yang harinya termasuk
    // $daftarHari, berada dalam rentang mulai berlaku s.d. sampai tanggal (atau hari ini apabila tanpa batas
    // akhir/batas akhirnya masih di masa depan), DAN sudah terjadi (sudah lewat atau hari ini) yang diperiksa.
    public static function presensiTertindihHari(?int $idKaryawan, array $daftarHari, string $mulaiBerlaku, ?string $sampaiTanggal): ?Presensi
    {
        $hariIni = Carbon::today()->toDateString();
        $batasAkhirDicek = ($sampaiTanggal && $sampaiTanggal < $hariIni) ? $sampaiTanggal : $hariIni;

        if ($mulaiBerlaku > $batasAkhirDicek) {
            return null;
        }

        $isoTerpilih = collect($daftarHari)
            ->map(fn ($slug) => array_search($slug, self::HARI_ISO_SLUG, true))
            ->filter()
            ->values()
            ->all();
        if (empty($isoTerpilih)) {
            return null;
        }

        return Presensi::whereBetween('tanggal', [$mulaiBerlaku, $batasAkhirDicek])
            ->when($idKaryawan, fn (Builder $q) => $q->where('id_karyawan', $idKaryawan))
            ->orderBy('tanggal')
            ->get()
            ->first(fn (Presensi $p) => in_array($p->tanggal->dayOfWeekIso, $isoTerpilih, true));
    }
}