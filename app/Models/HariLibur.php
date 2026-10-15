<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use App\Models\Presensi;

// Digunakan untuk mengelola data Hari Libur (nasional, operasional, khusus, dan rutin), baik pola Tanggal Tertentu maupun Hari Mingguan, beserta aturan pencocokan, prioritas, dan pengecekan dampaknya terhadap data presensi.
class HariLibur extends Model
{
    use SoftDeletes;

    protected $table = 'hari_libur';
    protected $primaryKey = 'id_libur';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan daftar slug dan label nama hari yang dipakai pada pola libur "Hari Mingguan" (berulang setiap minggu).
    const HARI = [
        'senin' => 'Senin',
        'selasa' => 'Selasa',
        'rabu' => 'Rabu',
        'kamis' => 'Kamis',
        'jumat' => 'Jumat',
        'sabtu' => 'Sabtu',
        'minggu' => 'Minggu',
    ];

    // Menentukan pemetaan nomor hari ISO (1 = Senin sampai 7 = Minggu) ke slug hari yang disimpan pada kolom daftar_hari_mingguan.
    private const HARI_ISO_SLUG = [
        1 => 'senin', 2 => 'selasa', 3 => 'rabu', 4 => 'kamis',
        5 => 'jumat', 6 => 'sabtu', 7 => 'minggu',
    ];

    // Menentukan kolom yang boleh diisi secara massal untuk data Hari Libur, meliputi periode tanggal, jenis libur, cakupan karyawan, keterangan, serta pengaturan pola berulang.
    protected $fillable = [
        'tanggal_mulai', 'tanggal_selesai', 'jenis_libur', 'id_karyawan', 'keterangan',
        'pola_libur', 'daftar_hari_mingguan', 'tipe_akhir_berulang',
    ];

    // Menentukan tipe data hasil casting untuk kolom tanggal mulai dan tanggal selesai, serta kolom daftar hari mingguan yang diubah menjadi array.
    protected $casts = [
        'tanggal_mulai' => 'date',
        'tanggal_selesai' => 'date',
        'daftar_hari_mingguan' => 'array',
    ];

    // Mengambil data karyawan terkait hari libur ini; relasi bernilai null berarti hari libur berlaku untuk semua karyawan.
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'id_karyawan', 'id_karyawan');
    }

    // Mengambil daftar Hari Libur aktif yang berlaku untuk karyawan tertentu, yaitu libur umum (id_karyawan kosong) dan libur khusus karyawan tersebut.
    // Data yang sudah dihapus (soft delete) tidak disertakan; dipakai oleh logika presensi yang berjalan saat ini, misalnya untuk menentukan apakah hari ini libur.
    public static function daftarUntuk(Karyawan $karyawan): Collection
    {
        return static::where(fn ($q) => $q->whereNull('id_karyawan')->orWhere('id_karyawan', $karyawan->id_karyawan))->get();
    }

    // Menentukan apakah suatu tanggal termasuk hari libur berdasarkan pola Tanggal Tertentu maupun Hari Mingguan pada daftar libur yang diberikan.
    public static function cocokDenganTanggal(Carbon $tanggal, Collection $daftarLibur): bool
    {
        return self::cariCocokDenganTanggal($tanggal, $daftarLibur) !== null;
    }

    // Menentukan urutan prioritas jenis libur untuk kasus ketika satu tanggal cocok dengan lebih dari satu libur, baik dari pola yang sama maupun pola yang berbeda.
    // Nilai yang lebih kecil berarti lebih diprioritaskan, dengan urutan Nasional, Operasional, Khusus, Lainnya, lalu Rutin.
    // Pengecekan duplikat saat penyimpanan hanya dilakukan pada pola yang sama (sesama Tanggal Tertentu atau sesama Hari Mingguan), sehingga kedua pola dapat beririsan pada tanggal yang sama; prioritas ini menentukan satu jenis libur yang ditampilkan pada Rekap Presensi.
    private const PRIORITAS_JENIS = [
        'Nasional' => 1,
        'Operasional' => 2,
        'Khusus' => 3,
        'Lainnya' => 4,
        'Rutin' => 5,
    ];

    // Mencari data Hari Libur (pola Tanggal Tertentu maupun Hari Mingguan) yang cocok dengan tanggal tertentu, atau null apabila tidak ada yang cocok.
    // Dipakai ketika detail libur perlu ditampilkan, misalnya jenis libur pada tooltip Rekap Presensi, bukan sekadar status libur atau tidaknya seperti cocokDenganTanggal().
    // Apabila lebih dari satu libur cocok, dipilih yang jenisnya paling prioritas menurut PRIORITAS_JENIS, terlepas dari pola maupun urutan awalnya pada $daftarLibur.
    // Data yang sudah dihapus (soft delete) selalu diabaikan, karena Hari Libur hanya dapat dihapus selama belum mulai berjalan (lihat bisaDihapus()), sehingga tanggalnya harus langsung berhenti dianggap libur pada Rekap Presensi.
    public static function cariCocokDenganTanggal(Carbon $tanggal, Collection $daftarLibur): ?self
    {
        $daftarLibur = $daftarLibur->reject(fn (self $lib) => $lib->trashed())->values();

        // Mengumpulkan seluruh baris libur, dari pola apa pun, yang cocok dengan tanggal ini.
        $cocok = $daftarLibur->filter(fn (self $lib) => self::cocokTunggal($lib, $tanggal));

        if ($cocok->isEmpty()) {
            return null;
        }

        // Mengurutkan berdasarkan prioritas jenis libur lalu mengambil yang paling prioritas; urutan awal dipertahankan apabila jenisnya sama karena sortBy() bersifat stabil.
        return $cocok->sortBy(fn (self $lib) => self::PRIORITAS_JENIS[$lib->jenis_libur] ?? 99)->first();
    }

    // Menentukan apakah satu baris Hari Libur, dengan pola apa pun, cocok dengan tanggal tertentu.
    // Pola Hari Mingguan diperiksa melalui cocokHariMingguanTunggal(), sedangkan pola Tanggal Tertentu diperiksa berdasarkan rentang tanggal mulai dan selesai (inklusif).
    private static function cocokTunggal(self $lib, Carbon $tanggal): bool
    {
        if ($lib->pola_libur === 'hari_mingguan') {
            return self::cocokHariMingguanTunggal($lib, $tanggal);
        }

        return $lib->tanggal_mulai && $lib->tanggal_selesai
            && $tanggal->betweenIncluded($lib->tanggal_mulai, $lib->tanggal_selesai);
    }

    // Menentukan apakah satu baris Hari Libur pola Hari Mingguan cocok dengan tanggal tertentu.
    // Dipisahkan dari cocokTunggal() agar logika pencocokan pola mingguan berada pada satu tempat.
    private static function cocokHariMingguanTunggal(self $lib, Carbon $tanggal): bool
    {
        $slug = self::HARI_ISO_SLUG[$tanggal->dayOfWeekIso] ?? null;
        // Memastikan hari pada tanggal yang diperiksa termasuk dalam daftar hari mingguan yang dipilih sebelum dianggap cocok.
        if (! $slug || ! in_array($slug, $lib->daftar_hari_mingguan ?? [], true)) {
            return false;
        }
        // Memastikan tanggal yang diperiksa tidak lebih awal daripada tanggal mulai berlaku pola mingguan ini.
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

    // Memeriksa apakah sebagian tanggal yang dicakup baris ini tertutupi oleh Hari Libur aktif lain (pola dan cakupan karyawan apa pun) yang jenisnya lebih prioritas, sehingga "menang" pada Rekap Presensi (lihat cariCocokDenganTanggal() dan PRIORITAS_JENIS).
    // Digunakan untuk memberi peringatan kepada admin, karena dua libur berpola berbeda dapat aktif bersamaan pada tanggal yang sama tanpa ditolak saat disimpan. Mengembalikan jenis libur pemenang (string) apabila ditemukan, atau null apabila tidak ada tanggal yang tertutupi.
    // Pengecekan ini bersifat peringatan dini, bukan jaminan mutlak: seluruh cakupan karyawan diperlakukan sama, dan untuk pola Hari Mingguan tanpa batas akhir hanya diperiksa maksimal 90 hari sejak hari ini atau tanggal mulai (mana yang lebih akhir) agar tidak memindai tanpa batas ke masa depan.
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

    // Menampilkan label ringkas pola libur, berupa tanggal atau rentang tanggal untuk pola Tanggal Tertentu, atau daftar nama hari untuk pola Hari Mingguan.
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

    // Menampilkan keterangan rentang berlaku pola Hari Mingguan sebagai baris kedua pada halaman daftar; bernilai null untuk pola Tanggal Tertentu.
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

    // Menentukan apakah aturan Hari Libur ini sudah sepenuhnya berlalu, sehingga hanya dapat dilihat detailnya dan tidak dapat diubah atau dihapus lagi.
    // Pola Tanggal Tertentu dianggap sudah terjadi apabila tanggal selesai lebih awal daripada hari ini (hari terakhir libur belum dianggap berlalu karena masih berlangsung).
    // Pola Hari Mingguan hanya dianggap sudah terjadi apabila memiliki batas akhir "pilih_tanggal" yang sudah lewat; pola tanpa batas akhir ("Berlaku Terus") tidak pernah dianggap berlalu karena terus berulang.
    public function sudahTerjadi(): bool
    {
        if ($this->isHariMingguan()) {
            return $this->tipe_akhir_berulang === 'pilih_tanggal'
                && $this->tanggal_selesai
                && $this->tanggal_selesai->lt(Carbon::today());
        }

        return $this->tanggal_selesai !== null && $this->tanggal_selesai->lt(Carbon::today());
    }

    // Menentukan apakah aturan Hari Libur ini sudah mulai berjalan (tanggal mulai hari ini atau sebelumnya) namun belum sepenuhnya berakhir (lihat sudahTerjadi()), berlaku untuk kedua pola.
    // Pada kondisi ini sebagian tanggal sudah terekap di Rekap Presensi, sehingga hanya Tanggal Selesai atau Sampai Tanggal yang boleh diubah (lihat HariLiburController::update()) dan baris ini tidak boleh dihapus (lihat bisaDihapus()).
    public function sedangBerjalan(): bool
    {
        return $this->tanggal_mulai !== null
            && $this->tanggal_mulai->lte(Carbon::today())
            && ! $this->sudahTerjadi();
    }

    // Menentukan apakah aturan Hari Libur ini boleh dihapus, yaitu hanya selama belum dimulai sama sekali (tanggal mulai masih di masa depan atau kosong), berlaku untuk kedua pola.
    // Setelah periodenya berjalan (sedangBerjalan()) atau berakhir (sudahTerjadi()), baris ini tidak boleh dihapus karena sebagian tanggalnya sudah terekap di Rekap Presensi.
    public function bisaDihapus(): bool
    {
        return ! $this->sudahTerjadi() && ! $this->sedangBerjalan();
    }

    // Menerapkan filter cakupan karyawan pada pengecekan duplikat, termasuk lintas cakupan umum dan khusus.
    // Untuk Hari Libur umum ($idKaryawan null), pembanding adalah semua baris aktif lain (umum maupun khusus milik karyawan mana pun), karena libur umum yang beririsan dengan libur khusus karyawan mana pun tetap menimbulkan ambiguitas jenis atau nama libur bagi karyawan tersebut.
    // Untuk Hari Libur khusus ($idKaryawan terisi), pembanding adalah baris khusus milik karyawan yang sama atau baris umum, tetapi tidak baris khusus milik karyawan lain karena tidak relevan secara cakupan.
    private static function terapkanCakupanKaryawan(Builder $query, ?int $idKaryawan): Builder
    {
        if ($idKaryawan === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($idKaryawan) {
            $q->where('id_karyawan', $idKaryawan)->orWhereNull('id_karyawan');
        });
    }

    // Menerapkan filter irisan rentang tanggal (pola Tanggal Tertentu) pada query yang diberikan, dalam cakupan karyawan yang sama.
    private static function terapkanIrisanTanggal(Builder $query, ?int $idKaryawan, string $mulai, string $selesai): Builder
    {
        return self::terapkanCakupanKaryawan(
            $query->where('pola_libur', 'tanggal_tertentu'),
            $idKaryawan
        )
            ->where('tanggal_mulai', '<=', $selesai)
            ->where('tanggal_selesai', '>=', $mulai);
    }

    // Mencari data Hari Libur pola Tanggal Tertentu yang masih aktif dan tanggalnya beririsan dengan rentang yang diberikan, dalam cakupan karyawan yang sama.
    // Parameter $kecuali dipakai untuk mengecualikan baris itu sendiri saat proses ubah data.
    public static function duplikatTanggalAktif(?int $idKaryawan, string $mulai, string $selesai, ?int $kecuali = null): ?self
    {
        return self::terapkanIrisanTanggal(static::query(), $idKaryawan, $mulai, $selesai)
            ->when($kecuali, fn ($q) => $q->where('id_libur', '!=', $kecuali))
            ->first();
    }

    // Mencari riwayat Hari Libur pola Tanggal Tertentu yang sudah dihapus namun tanggalnya beririsan dengan rentang yang diberikan, dalam cakupan karyawan yang sama.
    // Dipakai untuk meminta konfirmasi admin (bukan penolakan permanen) sebelum menyimpan data baru pada tanggal yang sama; lihat HariLiburController::validasi().
    public static function riwayatTanggalTerhapus(?int $idKaryawan, string $mulai, string $selesai): ?self
    {
        return self::terapkanIrisanTanggal(static::onlyTrashed(), $idKaryawan, $mulai, $selesai)->first();
    }

    // Mencari data Hari Libur pola Hari Mingguan yang masih aktif, dalam cakupan karyawan yang sama, yang memiliki hari yang sama dengan daftar hari baru dan periode berlakunya beririsan dengan periode baru.
    // Tanggal selesai bernilai null berarti periode berlaku tanpa batas akhir; parameter $kecuali dipakai untuk mengecualikan baris itu sendiri saat proses ubah data.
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
                // Memastikan terdapat hari yang sama-sama dipilih pada kedua data sebelum periode dibandingkan.
                if (empty(array_intersect($daftarHari, $lib->daftar_hari_mingguan ?? []))) {
                    return false;
                }

                // Membandingkan irisan periode; tanggal selesai lama atau baru yang bernilai null berarti berlaku tanpa batas akhir.
                $mulaiBeririsan = ! $lib->tanggal_selesai || $baruMulai->lte($lib->tanggal_selesai);
                $selesaiBeririsan = ! $baruSelesai || $baruSelesai->gte($lib->tanggal_mulai);

                return $mulaiBeririsan && $selesaiBeririsan;
            });
    }

    // Mencari data Presensi yang sudah terjadi (tanggalnya hari ini atau sebelumnya) dan akan tertindih oleh periode Hari Libur pola Tanggal Tertentu yang diberikan.
    // Cakupan pengecekan mengikuti jenis libur: $idKaryawan null (libur umum) memeriksa presensi semua karyawan, sedangkan $idKaryawan terisi (libur khusus) hanya memeriksa presensi karyawan tersebut.
    // Dipakai untuk menolak penyimpanan atau pembaruan Hari Libur yang akan mengubah riwayat presensi yang sudah tercatat menjadi status Libur, karena tanggal tersebut sudah benar-benar terjadi.
    public static function presensiTertindihTanggal(?int $idKaryawan, string $mulai, string $selesai): ?Presensi
    {
        $hariIni = Carbon::today()->toDateString();

        return Presensi::whereBetween('tanggal', [$mulai, $selesai])
            ->where('tanggal', '<=', $hariIni)
            ->when($idKaryawan, fn (Builder $q) => $q->where('id_karyawan', $idKaryawan))
            ->orderBy('tanggal')
            ->first();
    }

    // Mencari data Presensi yang sudah terjadi dan akan tertindih oleh Hari Libur pola Hari Mingguan, sebagai padanan presensiTertindihTanggal() untuk pola mingguan.
    // Hanya tanggal yang harinya termasuk dalam $daftarHari dan berada pada rentang mulai berlaku hingga batas akhir (atau hari ini apabila tanpa batas akhir atau batas akhirnya masih di masa depan) yang diperiksa.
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