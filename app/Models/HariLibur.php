<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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

    // Mengambil daftar Hari Libur untuk karyawan tertentu TERMASUK yang sudah dihapus (soft delete).
    // Dipakai khusus oleh Rekap Presensi, agar rekap bulan yang sudah berlalu tidak berubah walau
    // data Hari Libur yang menandainya kemudian terhapus (disengaja maupun tidak sengaja).
    public static function daftarUntukTermasukTerhapus(Karyawan $karyawan): Collection
    {
        return static::withTrashed()
            ->where(fn ($q) => $q->whereNull('id_karyawan')->orWhere('id_karyawan', $karyawan->id_karyawan))
            ->get();
    }

    // Menentukan apakah suatu tanggal termasuk hari libur, baik berdasarkan pola Tanggal Tertentu maupun pola Hari Mingguan, dari daftar libur yang berlaku.
    public static function cocokDenganTanggal(Carbon $tanggal, Collection $daftarLibur): bool
    {
        return self::cariCocokDenganTanggal($tanggal, $daftarLibur) !== null;
    }

    // Mencari data Hari Libur (baik pola Tanggal Tertentu maupun Hari Mingguan) dari daftar libur yang berlaku, yang cocok dengan
    // tanggal yang diberikan, atau null apabila tidak ada yang cocok. Dipakai ketika detail hari libur yang cocok perlu ditampilkan
    // (mis. jenis libur untuk tooltip Rekap Presensi), bukan sekadar status cocok/tidaknya seperti cocokDenganTanggal().
    // Apabila pada tanggal yang sama terdapat lebih dari satu jenis libur yang cocok, pola Tanggal Tertentu SELALU
    // diprioritaskan atas pola Hari Mingguan (mis. libur nasional pada tanggal tertentu mengalahkan libur rutin mingguan
    // yang kebetulan jatuh di tanggal yang sama) - karena itu, pola Tanggal Tertentu diperiksa lebih dulu di seluruh
    // daftar sebelum pola Hari Mingguan diperiksa, terlepas dari urutan aslinya di $daftarLibur.
    public static function cariCocokDenganTanggal(Carbon $tanggal, Collection $daftarLibur): ?self
    {
        // Tahap pertama: mencari kecocokan pola Tanggal Tertentu terlebih dahulu, karena pola ini lebih prioritas.
        foreach ($daftarLibur as $lib) {
            if ($lib->pola_libur === 'hari_mingguan') {
                continue;
            }

            // Menangani kondisi ketika pola libur yang diperiksa berupa rentang Tanggal Tertentu.
            if ($lib->tanggal_mulai && $lib->tanggal_selesai
                && $tanggal->betweenIncluded($lib->tanggal_mulai, $lib->tanggal_selesai)) {
                return $lib;
            }
        }

        // Tahap kedua: baru mencari kecocokan pola Hari Mingguan apabila tidak ada pola Tanggal Tertentu yang cocok.
        foreach ($daftarLibur as $lib) {
            if ($lib->pola_libur !== 'hari_mingguan') {
                continue;
            }

            $slug = self::HARI_ISO_SLUG[$tanggal->dayOfWeekIso] ?? null;
            // Memastikan hari pada tanggal yang diperiksa termasuk dalam daftar hari mingguan yang dipilih sebelum dianggap cocok.
            if (! $slug || ! in_array($slug, $lib->daftar_hari_mingguan ?? [], true)) {
                continue;
            }
            // Memastikan tanggal yang diperiksa sudah melewati tanggal mulai berlakunya pola mingguan ini.
            if ($lib->tanggal_mulai && $tanggal->lt($lib->tanggal_mulai)) {
                continue;
            }
            // Memastikan tanggal yang diperiksa belum melewati batas akhir berulang, khusus untuk tipe akhir "pilih_tanggal".
            if ($lib->tipe_akhir_berulang === 'pilih_tanggal' && $lib->tanggal_selesai && $tanggal->gt($lib->tanggal_selesai)) {
                continue;
            }

            return $lib;
        }

        return null;
    }

    // Menentukan apakah pola libur pada baris ini berjenis Hari Mingguan.
    public function isHariMingguan(): bool
    {
        return $this->pola_libur === 'hari_mingguan';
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
    // diberikan dalam cakupan karyawan yang sama, dipakai untuk menampilkan informasi
    // riwayat kepada admin tanpa menolak penyimpanan data baru.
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
}