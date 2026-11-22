<?php

namespace App\Services;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Shift;
use Illuminate\Support\Carbon;

// Digunakan untuk menampung seluruh aturan bisnis presensi masuk dan pulang berdasarkan pengaturan shift, yaitu buffer awal, buffer akhir, dan toleransi keterlambatan.
class PresensiService
{
    // Menghitung jam masuk dan jam pulang target shift pada suatu tanggal, beserta waktu mulai tampil tombol Presensi Masuk dan Presensi Pulang.
    public function jadwal(Shift $shift, Carbon $tanggal): array
    {
        $jamMasuk = $tanggal->copy()->setTimeFromTimeString($shift->jam_masuk);
        $jamPulang = $tanggal->copy()->setTimeFromTimeString($shift->jam_pulang);

        // Menentukan waktu mulai tampil tombol Presensi Masuk berdasarkan buffer_awal, yang selalu berlaku untuk semua shift (kosong atau 0 berarti tombol tampil sejak jam masuk itu sendiri).
        $mulaiTampil = $jamMasuk->copy()->subMinutes($shift->buffer_awal ?? 0);

        // Menentukan waktu mulai tampil tombol Presensi Pulang berdasarkan buffer_akhir, yang selalu berlaku untuk semua shift (kosong atau 0 berarti tombol tampil sejak jam pulang itu sendiri).
        $mulaiTampilPulang = $jamPulang->copy()->subMinutes($shift->buffer_akhir ?? 0);

        return [
            'mulai_tampil' => $mulaiTampil,
            'jam_masuk_target' => $jamMasuk,
            'jam_pulang_target' => $jamPulang,
            'mulai_tampil_pulang' => $mulaiTampilPulang,
        ];
    }

    // Menentukan tanggal acuan (shift-day) yang berlaku untuk suatu momen waktu. Karena shift tidak dapat lintas hari, tanggal acuan selalu sama dengan tanggal kalender pada momen tersebut.
    public function tanggalAcuan(Shift $shift, Carbon $now): Carbon
    {
        return $now->copy()->startOfDay();
    }

    // Mengambil data presensi karyawan untuk shift-day yang sedang berlaku berdasarkan tanggalAcuan(), bukan sekadar tanggal kalender hari ini.
    // Menangani lembur lintas tengah malam: apabila belum ada baris presensi untuk tanggal acuan, tetapi baris shift-day sebelumnya sudah presensi masuk, belum presensi pulang, dan memiliki lembur Disetujui yang jam selesainya (lihat jamSelesaiLemburDisetujuiUntuk()) menembus tanggal acuan sekarang, maka baris shift-day sebelumnya itulah yang dikembalikan.
    // Dengan demikian karyawan tetap dapat menyelesaikan presensi pulang untuk shift kemarin setelah tanggal kalender berganti, dan tidak dianggap belum presensi sama sekali pada tanggal baru.
    public function presensiHariIni(Karyawan $karyawan, ?Carbon $tanggal = null): ?Presensi
    {
        $tanggal ??= Carbon::now();
        $acuan = $this->tanggalAcuan($karyawan->shift, $tanggal);

        $presensi = Presensi::where('id_karyawan', $karyawan->id_karyawan)
            ->whereDate('tanggal', $acuan->toDateString())
            ->first();

        return $presensi ?? $this->presensiKemarinYangMasihLembur($karyawan, $acuan);
    }

    // Mencari baris presensi shift-day kemarin (relatif terhadap $acuan) yang masih dianggap berlaku karena lembur lintas tengah malamnya belum berakhir; lihat penjelasan pada presensiHariIni().
    // Dipakai oleh presensiHariIni() untuk tampilan dan penentuan tombol, serta oleh presensiPulang() agar baris yang diperbarui adalah baris kemarin tersebut, bukan baris baru untuk tanggal acuan sekarang.
    private function presensiKemarinYangMasihLembur(Karyawan $karyawan, Carbon $acuan): ?Presensi
    {
        $kemarin = $acuan->copy()->subDay();
        $presensiKemarin = Presensi::where('id_karyawan', $karyawan->id_karyawan)
            ->whereDate('tanggal', $kemarin->toDateString())
            ->whereNotNull('jam_masuk')
            ->whereNull('jam_pulang')
            ->first();

        if (! $presensiKemarin) {
            return null;
        }

        $jamSelesaiLembur = $this->jamSelesaiLemburDisetujuiUntuk($presensiKemarin);

        return ($jamSelesaiLembur && $jamSelesaiLembur->isFuture()) ? $presensiKemarin : null;
    }

    // Menentukan apakah karyawan sudah melakukan presensi masuk berdasarkan terisinya kolom jam_masuk pada baris presensi.
    public function sudahMasuk(?Presensi $presensi): bool
    {
        return $presensi !== null && $presensi->jam_masuk !== null;
    }

    // Menentukan apakah karyawan sudah melakukan presensi pulang berdasarkan terisinya kolom jam_pulang pada baris presensi.
    public function sudahPulang(?Presensi $presensi): bool
    {
        return $presensi !== null && $presensi->jam_pulang !== null;
    }

    // Menentukan apakah status presensi hari ini sudah final (Izin/Sakit/Cuti) sehingga karyawan tidak boleh menekan tombol presensi dan menimpa status tersebut, kecuali untuk pengajuan berdurasi "Jam".
    // Status 'Alpha' sengaja tidak dianggap final: Alpha hanyalah penanda otomatis sementara (lihat tandaiAlphaTanggal()) yang sudah dapat tercatat sejak jam masuk shift terlewati, sehingga karyawan tetap dapat presensi masuk (walau terlambat) maupun presensi pulang selama tanggal belum berganti.
    // Hal ini berbeda dari Izin/Sakit/Cuti yang merupakan keputusan admin dan harus dihormati; lihat juga bisaPresensiMasuk() dan bisaPresensiPulang().
    public function statusSudahDitentukan(?Presensi $presensi, Karyawan $karyawan): bool
    {
        // Memastikan baris presensi ada dan berstatus salah satu dari status final (Izin/Sakit/Cuti) sebelum dianggap sudah ditentukan.
        if ($presensi === null || ! in_array($presensi->status, ['Izin', 'Sakit', 'Cuti'], true)) {
            return false;
        }

        // Menangani pengecualian: status Izin/Sakit yang berasal dari pengajuan berdurasi "Jam" tidak dianggap final, karena karyawan tetap wajib presensi masuk dan pulang seperti biasa.
        if (in_array($presensi->status, ['Izin', 'Sakit'], true)
            && $this->adaIzinJamDisetujuiUntukTanggal($karyawan, $presensi->tanggal)
        ) {
            return false;
        }

        return true;
    }

    // Mengambil pengajuan Izin/Sakit berdurasi "Jam" yang sudah Disetujui untuk karyawan pada tanggal tertentu (atau null jika tidak ada), tanpa mempedulikan jam saat ini.
    // Digunakan untuk menampilkan badge kedua "Sebagian Hari" pada halaman Presensi milik karyawan, baik sebelum maupun sesudah presensi masuk tercatat, agar konsisten dengan badge yang sama pada halaman Riwayat dan Detail Presensi.
    public function izinJamDisetujuiUntukTanggal(Karyawan $karyawan, Carbon $tanggal): ?Izin
    {
        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit'])
            ->where('durasi', 'Jam')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $tanggal->toDateString())
            ->latest('id_izin')
            ->first();
    }

    // Menentukan apakah terdapat pengajuan Izin/Sakit berdurasi "Jam" yang sudah Disetujui untuk karyawan pada tanggal tertentu.
    public function adaIzinJamDisetujuiUntukTanggal(Karyawan $karyawan, Carbon $tanggal): bool
    {
        return $this->izinJamDisetujuiUntukTanggal($karyawan, $tanggal) !== null;
    }

    // Menentukan status "pratinjau" yang ditampilkan secara real-time pada halaman Presensi karyawan untuk kondisi: belum ada baris presensi hari ini, bukan hari libur atau izin/sakit/cuti sehari penuh yang disetujui, dan jam masuk shift sudah terlewati.
    // Tanpa status ini, karyawan yang belum presensi masuk padahal jam masuknya sudah lewat hanya melihat label generik "Belum Presensi", bukan status yang mencerminkan kondisi sebenarnya.
    // Method ini mengembalikan 'Alpha' agar badge status memakai pemetaan warna dan label yang sama dengan status final (label "Tidak Presensi", warna merah; lihat resources/views/components/status-presensi.blade.php), karena ini adalah pratinjau dari status final yang akan tercatat apabila karyawan tidak presensi masuk hingga shift berakhir.
    public function statusLiveBelumPresensi(Karyawan $karyawan, ?Presensi $presensi): ?string
    {
        // Memastikan pratinjau hanya dihitung ketika belum ada baris presensi sama sekali untuk hari ini.
        if ($presensi !== null) {
            return null;
        }

        // Melewati kondisi hari libur atau izin/sakit/cuti sehari penuh yang disetujui, karena kondisi tersebut sudah memiliki pesan atau status sendiri pada halaman ini.
        if ($this->sedangLiburAtauIzinDisetujui($karyawan)) {
            return null;
        }

        $shift = $karyawan->shift;
        $acuan = $this->tanggalAcuan($shift, Carbon::now());
        $jadwal = $this->jadwal($shift, $acuan);

        // Menandai "Tidak Presensi" hanya setelah jadwal jam masuk terlewati, agar status ini tidak muncul sebelum waktunya.
        if (Carbon::now()->lessThan($jadwal['jam_masuk_target'])) {
            return null;
        }

        return 'Alpha';
    }

    // Menentukan apakah shift-day yang sedang berlaku merupakan Hari Libur bagi karyawan ini, atau sudah tercakup pengajuan Izin/Sakit/Cuti berdurasi "Hari" yang disetujui.
    public function sedangLiburAtauIzinDisetujui(Karyawan $karyawan): bool
    {
        $acuan = $this->tanggalAcuan($karyawan->shift, Carbon::now());

        // Memastikan tanggal acuan bukan hari libur yang berlaku bagi karyawan sebelum memeriksa pengajuan izin.
        if (HariLibur::cocokDenganTanggal($acuan, HariLibur::daftarUntuk($karyawan))) {
            return true;
        }

        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
            ->where('durasi', 'Hari')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', '<=', $acuan->toDateString())
            ->whereDate('tanggal_selesai', '>=', $acuan->toDateString())
            ->exists();
    }

    // Menyusun pesan yang menjelaskan alasan presensi tidak diperlukan hari ini, dengan prioritas dan kondisi yang sama seperti sedangLiburAtauIzinDisetujui() (Hari Libur diutamakan atas Izin/Sakit/Cuti).
    // Dipakai pada halaman Presensi karyawan; bernilai null apabila sedangLiburAtauIzinDisetujui() bernilai false.
    public function pesanLiburAtauIzin(Karyawan $karyawan): ?string
    {
        $acuan = $this->tanggalAcuan($karyawan->shift, Carbon::now());

        // Menangani kondisi Hari Libur terlebih dahulu, dengan kalimat berbeda untuk pola Hari Mingguan (berulang) dan pola Tanggal Tertentu agar susunan kalimat terbaca wajar.
        $libur = HariLibur::cariCocokDenganTanggal($acuan, HariLibur::daftarUntuk($karyawan));
        if ($libur) {
            return $libur->isHariMingguan()
                ? "Hari ini adalah jadwal libur mingguan {$libur->jenis_libur}. Anda tidak perlu melakukan presensi."
                : "Hari ini adalah hari libur {$libur->jenis_libur}. Anda tidak perlu melakukan presensi.";
        }

        // Menangani kondisi pengajuan Izin/Sakit/Cuti berdurasi "Hari" yang sudah disetujui, dengan kalimat berbeda untuk setiap jenis pengajuan.
        $izin = Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
            ->where('durasi', 'Hari')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', '<=', $acuan->toDateString())
            ->whereDate('tanggal_selesai', '>=', $acuan->toDateString())
            ->first();

        return match ($izin?->jenis) {
            'Sakit' => 'Anda sedang dalam masa sakit yang telah disetujui. Presensi tidak diperlukan.',
            'Izin' => 'Anda sedang dalam masa izin yang telah disetujui. Presensi tidak diperlukan.',
            'Cuti' => 'Anda sedang dalam masa cuti yang telah disetujui. Presensi tidak diperlukan.',
            default => null,
        };
    }

    // Mengambil shift yang relevan untuk perhitungan jadwal presensi pulang, yaitu shift yang tercatat pada baris presensi saat presensi masuk hari ini (snapshot id_shift), atau shift karyawan saat ini apabila belum ada presensi masuk sama sekali.
    // Tujuannya agar jendela tombol Presensi Pulang dan pesan terkait tidak berubah mendadak apabila admin mengganti shift karyawan setelah presensi masuk dengan shift yang lama, sehingga penentuan tombol dan keterangan otomatis (yang memakai snapshot jadwal_masuk dan jadwal_pulang) memakai acuan yang sama.
    public function shiftEfektifUntuk(Karyawan $karyawan, ?Presensi $presensi): Shift
    {
        if ($presensi && $presensi->id_shift && $presensi->jam_masuk !== null) {
            return $presensi->shift ?: $karyawan->shift;
        }

        return $karyawan->shift;
    }

    // Menentukan apakah presensi pulang dapat dibuka mengikuti jadwal Izin/Sakit berdurasi "Jam" yang sudah Disetujui untuk shift-day ini, yaitu apabila waktu sekarang sudah mencapai jam_mulai pengajuan dikurangi buffer_akhir shift.
    // Hanya berlaku untuk kondisi jam selesai pengajuan sama dengan atau setelah jam pulang shift (karyawan tidak kembali bekerja pada hari itu), sehingga presensi pulang sudah dapat dibuka sejak jam_mulai izin tanpa menunggu mendekati jam pulang shift.
    // Untuk izin yang berakhir sebelum jam pulang shift (karyawan kembali bekerja), presensi pulang tidak dibuka lebih awal di sini dan tetap mengikuti jam pulang shift melalui bisaPresensiPulang().
    public function sedangDalamIzinJamDisetujui(Karyawan $karyawan, ?Presensi $presensi = null): bool
    {
        // Mengambil tanggal acuan dari tanggal baris presensi apabila tersedia, bukan selalu tanggal kalender hari ini.
        // Hal ini diperlukan untuk shift-day yang masih berjalan setelah tengah malam akibat lembur lintas hari (lihat presensiHariIni()), agar pengajuan yang tersimpan pada tanggal shift-day tersebut tetap ditemukan.
        $acuan = $presensi?->tanggal ?? $this->tanggalAcuan($karyawan->shift, Carbon::now());
        $now = Carbon::now();
        $shift = $this->shiftEfektifUntuk($karyawan, $presensi);
        $bufferAkhir = $shift->buffer_akhir ?? 0;
        $jamPulangShift = $shift->jam_pulang ? Carbon::parse($shift->jam_pulang)->format('H:i:s') : null;

        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit'])
            ->where('durasi', 'Jam')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $acuan->toDateString())
            ->get()
            ->contains(function (Izin $izin) use ($acuan, $now, $bufferAkhir, $jamPulangShift) {
                // Menangani kondisi data lama yang belum memiliki jam_selesai, yang dianggap berlaku sepanjang hari.
                if (! $izin->jam_selesai) {
                    return true;
                }

                // Melewati izin yang berakhir sebelum jam pulang shift (durasi jam dalam rentang shift), karena izin tersebut tidak boleh membuka tombol Presensi Pulang lebih awal dan karyawan tetap bekerja sampai jam pulang shift seperti biasa.
                if ($jamPulangShift && Carbon::parse($izin->jam_selesai)->format('H:i:s') < $jamPulangShift) {
                    return false;
                }

                // Menangani kondisi data lama yang belum memiliki jam_mulai, yang dianggap berlaku sepanjang hari.
                if (! $izin->jam_mulai) {
                    return true;
                }

                $jamMulai = $acuan->copy()->setTimeFromTimeString(
                    Carbon::parse($izin->jam_mulai)->format('H:i:s')
                );
                $mulaiTampilPulang = $jamMulai->copy()->subMinutes($bufferAkhir);

                return $now->greaterThanOrEqualTo($mulaiTampilPulang);
            });
    }

    // Menentukan apakah presensi pulang dapat dibuka mengikuti jadwal Lembur yang sudah Disetujui untuk shift-day ini, yaitu apabila waktu sekarang sudah mencapai jam selesai lembur dikurangi buffer_akhir shift.
    public function sedangDalamLemburDisetujui(Karyawan $karyawan, ?Presensi $presensi = null): bool
    {
        // Mengambil tanggal acuan dari tanggal baris presensi apabila tersedia, dengan alasan yang sama seperti pada sedangDalamIzinJamDisetujui().
        $acuan = $presensi?->tanggal ?? $this->tanggalAcuan($karyawan->shift, Carbon::now());
        $now = Carbon::now();
        $shift = $this->shiftEfektifUntuk($karyawan, $presensi);
        $bufferAkhir = $shift->buffer_akhir ?? 0;

        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->where('jenis', 'Lembur')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $acuan->toDateString())
            ->get()
            ->contains(function (Izin $izin) use ($acuan, $now, $bufferAkhir) {
                // Memastikan jam selesai lembur sudah terisi sebelum dipakai membuka presensi pulang lebih awal; lembur tanpa jam selesai tidak memengaruhi jendela presensi pulang.
                if (! $izin->jam_selesai) {
                    return false;
                }

                $jamSelesaiLembur = $acuan->copy()->setTimeFromTimeString(
                    Carbon::parse($izin->jam_selesai)->format('H:i:s')
                );

                // Menggeser jam selesai ke hari berikutnya apabila lebih kecil atau sama dengan jam mulai (lembur lintas tengah malam), agar konsisten dengan jamSelesaiLemburDisetujuiUntuk().
                // Tanpa penyesuaian ini, lembur seperti 22:00-00:30 dihitung selesai pukul 00:30 pada hari yang sama, sehingga jendela presensi pulang terbuka sepanjang hari dan bukan hanya menjelang tengah malam.
                if ($izin->jam_mulai) {
                    $jamMulai = Carbon::parse($izin->jam_mulai)->format('H:i:s');
                    if (Carbon::parse($izin->jam_selesai)->format('H:i:s') <= $jamMulai) {
                        $jamSelesaiLembur->addDay();
                    }
                }

                $mulaiTampilPulang = $jamSelesaiLembur->copy()->subMinutes($bufferAkhir);

                return $now->greaterThanOrEqualTo($mulaiTampilPulang);
            });
    }

    // Mengambil pengajuan Izin/Sakit berdurasi "Jam" yang sudah Disetujui untuk shift-day ini dengan jam selesai sama dengan atau setelah jam pulang shift.
    // Digunakan untuk menyusun pesan penantian presensi pulang (sebelum jendela buffer_akhir tercapai) yang mengacu pada jam_mulai izin dan konsisten dengan sedangDalamIzinJamDisetujui().
    public function izinJamSampaiAkhirShiftDisetujui(Karyawan $karyawan, ?Presensi $presensi = null): ?Izin
    {
        $acuan = $presensi?->tanggal ?? $this->tanggalAcuan($karyawan->shift, Carbon::now());
        $shift = $this->shiftEfektifUntuk($karyawan, $presensi);
        $jamPulangShift = $shift->jam_pulang ? Carbon::parse($shift->jam_pulang)->format('H:i:s') : null;

        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit'])
            ->where('durasi', 'Jam')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $acuan->toDateString())
            ->get()
            ->first(function (Izin $izin) use ($jamPulangShift) {
                // Menangani kondisi data lama yang belum memiliki jam_selesai, yang dianggap berlaku sampai akhir shift.
                if (! $izin->jam_selesai) {
                    return true;
                }

                return $jamPulangShift && Carbon::parse($izin->jam_selesai)->format('H:i:s') >= $jamPulangShift;
            });
    }

    // Mengambil pengajuan Lembur yang sudah Disetujui untuk shift-day ini, tanpa mempedulikan jam saat ini.
    // Digunakan untuk menyusun pesan penantian presensi pulang (sebelum jendela buffer_akhir tercapai), berbeda dari sedangDalamLemburDisetujui() yang baru bernilai true setelah jendela tersebut tercapai.
    public function lemburDisetujui(Karyawan $karyawan, ?Presensi $presensi = null): ?Izin
    {
        // Mengambil tanggal acuan dari tanggal baris presensi apabila tersedia, dengan alasan yang sama seperti pada sedangDalamIzinJamDisetujui() dan sedangDalamLemburDisetujui().
        $acuan = $presensi?->tanggal ?? $this->tanggalAcuan($karyawan->shift, Carbon::now());

        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->where('jenis', 'Lembur')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $acuan->toDateString())
            ->first();
    }

    // Menentukan apakah tombol Presensi Masuk boleh ditampilkan saat ini, yaitu ketika karyawan belum presensi masuk dan waktu sekarang berada dalam jendela buffer_awal hingga jam pulang target.
    public function bisaPresensiMasuk(Karyawan $karyawan, ?Presensi $presensi): bool
    {
        // Memastikan karyawan belum presensi masuk, status presensinya belum final, dan tidak sedang libur atau izin disetujui sebelum tombol ditampilkan.
        if ($this->sudahMasuk($presensi) || $this->statusSudahDitentukan($presensi, $karyawan) || $this->sedangLiburAtauIzinDisetujui($karyawan)) {
            return false;
        }

        $shift = $karyawan->shift;

        $now = Carbon::now();
        $acuan = $this->tanggalAcuan($shift, $now);
        $jadwal = $this->jadwal($shift, $acuan);

        // Menentukan visibilitas tombol berdasarkan apakah waktu sekarang berada dalam rentang mulai tampil hingga jam pulang target.
        return $now->greaterThanOrEqualTo($jadwal['mulai_tampil'])
            && $now->lessThanOrEqualTo($jadwal['jam_pulang_target']);
    }

    // Menentukan apakah shift yang sedang berlaku bagi karyawan sudah berakhir, yaitu waktu sekarang melewati jam pulang target.
    public function shiftSudahLewat(Karyawan $karyawan): bool
    {
        $shift = $karyawan->shift;

        $now = Carbon::now();
        $acuan = $this->tanggalAcuan($shift, $now);
        $jadwal = $this->jadwal($shift, $acuan);

        return $now->greaterThan($jadwal['jam_pulang_target']);
    }

    // Menentukan apakah tombol Presensi Pulang boleh ditampilkan saat ini, yaitu ketika karyawan belum presensi pulang, status presensinya belum final, dan sudah berada dalam jendela buffer_akhir (atau jendela izin atau lembur yang berlaku).
    public function bisaPresensiPulang(Karyawan $karyawan, ?Presensi $presensi): bool
    {
        // Memastikan karyawan belum presensi pulang, status presensinya belum final, dan tidak sedang libur atau izin disetujui sebelum tombol ditampilkan.
        if ($this->sudahPulang($presensi) || $this->statusSudahDitentukan($presensi, $karyawan) || $this->sedangLiburAtauIzinDisetujui($karyawan)) {
            return false;
        }

        // Menangani kondisi khusus Izin/Sakit berdurasi "Jam" yang sudah disetujui: presensi pulang mengikuti jam mulai izin dikurangi buffer_akhir shift (lihat sedangDalamIzinJamDisetujui()), bukan jam pulang shift biasa.
        if ($this->sedangDalamIzinJamDisetujui($karyawan, $presensi)) {
            return true;
        }

        // Menangani kondisi khusus pengajuan Lembur yang sudah disetujui: presensi pulang mengikuti jam selesai lembur dikurangi buffer_akhir shift, bukan jam pulang shift biasa.
        if ($this->sedangDalamLemburDisetujui($karyawan, $presensi)) {
            return true;
        }

        // Menangani kondisi ketika ada pengajuan Lembur yang sudah disetujui untuk hari ini namun jendelanya belum tercapai (pengecekan di atas bernilai false): presensi pulang belum boleh dibuka.
        // Jendela normal jam pulang shift tidak boleh dipakai di sini karena jendela tersebut selalu terbuka lebih awal daripada jendela lembur (jam pulang shift lebih awal daripada jam selesai lembur).
        // Tanpa pengecualian ini, karyawan dengan lembur yang sudah disetujui tetap dapat presensi pulang tepat pada jam pulang shift seolah tidak ada lembur.
        if ($this->lemburDisetujui($karyawan, $presensi)) {
            return false;
        }

        // Memakai shift efektif (snapshot shift saat presensi masuk, bila sudah ada) agar jendela presensi pulang tidak berubah mendadak akibat pergantian shift karyawan pada presensi yang sedang berlangsung.
        $shift = $this->shiftEfektifUntuk($karyawan, $presensi);

        $now = Carbon::now();
        $acuan = $this->tanggalAcuan($shift, $now);
        $jadwal = $this->jadwal($shift, $acuan);

        // Menentukan visibilitas tombol berdasarkan apakah waktu sekarang sudah mencapai waktu mulai tampil Presensi Pulang.
        return $now->greaterThanOrEqualTo($jadwal['mulai_tampil_pulang']);
    }

    // Menentukan status tampilan dan progres satu baris presensi (sedang berlangsung atau final), dipakai bersama oleh halaman Riwayat Presensi agar konsisten dengan Rekap Presensi.
    public function statusTampilan(Presensi $presensi): array
    {
        $shift = $presensi->shift;

        // Menentukan jam pulang target untuk baris ini, yang hanya diperlukan untuk menentukan status sedang berlangsung dan reklasifikasi Alpha (keduanya mensyaratkan jam_pulang masih kosong).
        // Untuk baris yang sudah memiliki jam_pulang (mayoritas data historis), perhitungan jadwal() yang relatif mahal dilewati karena hasilnya tidak dipakai, sehingga mengurangi beban saat menghitung Rekap Presensi untuk banyak karyawan sekaligus.
        $jamPulangTarget = $presensi->jadwal_pulang;
        if ($jamPulangTarget === null && $presensi->jam_pulang === null && $shift) {
            $jamPulangTarget = $this->jadwal($shift, $presensi->tanggal)['jam_pulang_target'];
        }

        // Menggeser batas akhir "sedang berlangsung" ke jam selesai Lembur yang sudah Disetujui untuk tanggal presensi ini, apabila lebih akhir daripada jam pulang shift.
        // Penyesuaian ini diperlukan karena tombol Presensi Pulang bagi karyawan dengan lembur disetujui baru aktif pada jam selesai lembur (lihat bisaPresensiPulang()); tanpa penyesuaian ini, baris karyawan yang masih lembur akan salah direklasifikasi menjadi 'Alpha' begitu jam pulang shift terlewati.
        if ($jamPulangTarget !== null && $presensi->jam_pulang === null) {
            $jamSelesaiLembur = $this->jamSelesaiLemburDisetujuiUntuk($presensi);
            if ($jamSelesaiLembur && $jamSelesaiLembur->greaterThan($jamPulangTarget)) {
                $jamPulangTarget = $jamSelesaiLembur;
            }
        }

        // Menentukan apakah presensi ini masih berlangsung, yaitu sudah presensi masuk, belum presensi pulang, dan shift (atau lembur, bila ada) belum berakhir.
        $sedangBerlangsung = ! $presensi->jam_pulang && $jamPulangTarget && $jamPulangTarget->isFuture();

        // Menentukan status tampilan akhir: dialihkan menjadi 'Alpha' apabila karyawan sudah presensi masuk namun tidak presensi pulang hingga shift berakhir.
        $status = (! $sedangBerlangsung && $presensi->jam_masuk && ! $presensi->jam_pulang)
            ? 'Alpha'
            : $presensi->status;

        return ['status' => $status, 'sedang_berlangsung' => $sedangBerlangsung];
    }

    // Mengambil himpunan tanggal (key "Y-m-d" => true) pengajuan Izin/Sakit berdurasi "Jam" yang sudah Disetujui milik satu karyawan, agar rekap tidak perlu menjalankan query berulang untuk setiap baris presensi.
    public function tanggalIzinJamDisetujui(Karyawan $karyawan): array
    {
        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->whereIn('jenis', ['Izin', 'Sakit'])
            ->where('durasi', 'Jam')
            ->where('status', 'Disetujui')
            ->get(['tanggal_mulai'])
            ->mapWithKeys(fn (Izin $i) => [$i->tanggal_mulai->toDateString() => true])
            ->all();
    }

    // Menentukan apakah satu baris presensi hanyalah baris "jaga-jaga" dari pengajuan Izin/Sakit berdurasi "Jam", yaitu berstatus mentah Izin/Sakit, karyawan belum presensi masuk, dan pada tanggal tersebut terdapat pengajuan jam yang disetujui.
    // Baris seperti ini bukan Izin/Sakit sehari penuh, sehingga rekap harus mengikuti status presensi final karyawan.
    public function barisJagaJagaIzinJam(Presensi $presensi, array $tanggalIzinJam): bool
    {
        return in_array($presensi->status, ['Izin', 'Sakit'], true)
            && $presensi->jam_masuk === null
            && isset($tanggalIzinJam[$presensi->tanggal->toDateString()]);
    }

    // Menentukan status presensi final untuk baris jaga-jaga di atas: 'Alpha' (Tidak Presensi) apabila karyawan hanya presensi pulang atau tidak presensi masuk sampai shift berakhir, atau null apabila presensi belum berjalan atau masih berjalan sesuai shift sehingga belum ada status final dan belum boleh dihitung sebagai status apa pun.
    public function statusFinalBarisJagaJaga(Presensi $presensi, Karyawan $karyawan): ?string
    {
        if ($presensi->jam_pulang !== null) {
            return 'Alpha';
        }

        $shift = $presensi->shift ?? $karyawan->shift;
        $sudahBerakhir = ! $shift || $this->jadwal($shift, $presensi->tanggal)['jam_pulang_target']->isPast();

        return $sudahBerakhir ? 'Alpha' : null;
    }

    // Menentukan apakah jam pulang yang tercatat pada satu baris presensi tergolong "Awal", yang ditandai pada kolom Jam Pulang tabel Riwayat Presensi dan Detail Presensi dashboard.
    // Dianggap awal apabila jam pulang lebih awal daripada jam pulang shift (tanpa lembur), atau, bila ada pengajuan Lembur Disetujui dengan jam selesai terisi pada tanggal presensi ini, apabila jam pulang tercatat sebelum jam selesai lembur tersebut (misalnya presensi pulang dibuka pada jendela buffer_akhir sebelum lembur benar-benar selesai).
    public function pulangAwal(Presensi $presensi): bool
    {
        if (! $presensi->jam_pulang) {
            return false;
        }

        // Menggunakan jam selesai lembur (tanggal dan jam lengkap) sebagai acuan utama apabila ada lembur disetujui: pulang sebelum jam tersebut dianggap awal, pulang pada atau sesudahnya dianggap tidak awal.
        // Perbandingan lengkap ini juga mencegah salah tandai pada lembur lintas tengah malam (misalnya pulang 00:35 setelah lembur selesai 00:30).
        $jamSelesaiLembur = $this->jamSelesaiLemburDisetujuiUntuk($presensi);
        if ($jamSelesaiLembur !== null) {
            return $presensi->jam_pulang->lessThan($jamSelesaiLembur);
        }

        // Membandingkan dengan jam pulang shift apabila tidak ada lembur.
        $jamPulangShift = $presensi->shift->jam_pulang ?? null;

        return $jamPulangShift !== null
            && $presensi->jam_pulang->format('H:i:s') < Carbon::parse($jamPulangShift)->format('H:i:s');
    }

    // Mengambil jam selesai Lembur yang sudah Disetujui untuk tanggal presensi ini dalam bentuk Carbon lengkap dengan tanggal (bukan hanya jam), agar dapat langsung dibandingkan dengan jam pulang target pada statusTampilan() maupun dipakai PresensiController untuk menyesuaikan target jam pulang saat menyusun keterangan presensi.
    // Method ini bersifat public agar dapat dipakai lintas kelas, dan menangani lembur lintas tengah malam dengan menggeser jam selesai ke hari berikutnya apabila lebih kecil atau sama dengan jam mulai lembur.
    public function jamSelesaiLemburDisetujuiUntuk(Presensi $presensi): ?Carbon
    {
        $izin = $this->lemburDisetujuiUntuk((int) $presensi->id_karyawan, $presensi->tanggal->toDateString());

        // Memastikan terdapat pengajuan lembur disetujui dengan jam selesai terisi sebelum dihitung.
        if (! $izin || ! $izin->jam_selesai) {
            return null;
        }

        $jamSelesai = Carbon::parse($izin->jam_selesai)->format('H:i:s');
        $selesai = $presensi->tanggal->copy()->setTimeFromTimeString($jamSelesai);

        // Menggeser ke hari berikutnya apabila jam selesai lembur lebih kecil atau sama dengan jam mulainya (lembur lintas tengah malam).
        if ($izin->jam_mulai) {
            $jamMulai = Carbon::parse($izin->jam_mulai)->format('H:i:s');
            if ($jamSelesai <= $jamMulai) {
                $selesai->addDay();
            }
        }

        return $selesai;
    }

    // Menyimpan cache pengajuan Lembur yang sudah Disetujui per karyawan (id_karyawan => [tanggal "Y-m-d" => Izin]).
    // Pengajuan lembur satu karyawan dimuat sekali lalu dipakai untuk seluruh baris presensinya, sehingga penghitungan status banyak baris (Riwayat Presensi, Dashboard, Rekap) tidak menjalankan satu query lembur per baris (N+1); lihat statusTampilan() dan pulangAwal().
    private array $cacheLembur = [];

    // Menyimpan penanda request dan waktu pembuatan cache lembur di atas; cache hanya berlaku singkat dan untuk satu request agar tidak menjadi basi.
    private ?int $cacheLemburRequestId = null;

    private float $cacheLemburWaktu = 0.0;

    // Mengosongkan cache lembur, dipanggil setelah pengajuan lembur disetujui, ditolak, atau diubah pada request yang sama agar data yang dipakai tetap terbaru.
    public function lupakanCacheLembur(): void
    {
        $this->cacheLembur = [];
        $this->cacheLemburRequestId = null;
    }

    // Mengambil pengajuan Lembur Disetujui milik satu karyawan pada satu tanggal (atau null) dengan memakai cache per karyawan.
    private function lemburDisetujuiUntuk(int $idKaryawan, string $tanggal): ?Izin
    {
        $idRequest = spl_object_id(request());
        if ($this->cacheLemburRequestId !== $idRequest || (microtime(true) - $this->cacheLemburWaktu) > 5.0) {
            $this->cacheLembur = [];
            $this->cacheLemburRequestId = $idRequest;
            $this->cacheLemburWaktu = microtime(true);
        }

        if (! array_key_exists($idKaryawan, $this->cacheLembur)) {
            $this->cacheLembur[$idKaryawan] = Izin::where('id_karyawan', $idKaryawan)
                ->where('jenis', 'Lembur')
                ->where('status', 'Disetujui')
                ->orderBy('id_izin')
                ->get()
                ->groupBy(fn (Izin $izin) => $izin->tanggal_mulai->toDateString())
                ->map(fn ($grup) => $grup->first())
                ->all();
        }

        return $this->cacheLembur[$idKaryawan][$tanggal] ?? null;
    }

    // Menghapus kolom hasil verifikasi wajah dan liveness dari atribut presensi apabila kolomnya belum ada di database (migrasi Face Recognition atau Liveness belum dijalankan), agar presensi masuk dan pulang tetap tersimpan dan tidak gagal dengan error "Unknown column".
    // Kedua kelompok kolom diperiksa terpisah sehingga migrasi Liveness yang belum dijalankan tidak ikut menghilangkan hasil Face Recognition.
    private function saringKolomWajah(array $atribut): array
    {
        $kolomWajah = ['status_wajah_masuk', 'jarak_wajah_masuk', 'status_wajah_pulang', 'jarak_wajah_pulang'];
        $kolomLiveness = ['status_liveness_masuk', 'tantangan_liveness_masuk', 'status_liveness_pulang', 'tantangan_liveness_pulang'];

        if (! \App\Support\Skema::punya('presensi', $kolomWajah)) {
            $atribut = array_diff_key($atribut, array_flip($kolomWajah));
        }

        if (! \App\Support\Skema::punya('presensi', $kolomLiveness)) {
            $atribut = array_diff_key($atribut, array_flip($kolomLiveness));
        }

        // Memeriksa kolom hash foto (migrasi arsip foto) secara terpisah agar kolom lain tidak ikut terbuang bila migrasi arsip belum dijalankan.
        $kolomHash = ['sha256_foto_masuk', 'sha256_foto_pulang'];
        if (! \App\Support\Skema::punya('presensi', $kolomHash)) {
            $atribut = array_diff_key($atribut, array_flip($kolomHash));
        }

        return $atribut;
    }

    // Menghitung hash SHA-256 berkas foto presensi pada storage privat; bernilai null bila tidak ada foto atau berkas tidak ditemukan.
    private function hashBerkasFoto(?string $foto): ?string
    {
        if (! $foto) {
            return null;
        }

        // Menegaskan bahwa disk adalah penyimpanan berkas lokal (FilesystemAdapter) yang memiliki metode path().
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = \Illuminate\Support\Facades\Storage::disk('presensi_private');

        return $disk->exists($foto) ? hash_file('sha256', $disk->path($foto)) : null;
    }

    // Menyimpan data Presensi Masuk karyawan pada waktu saat ini, sekaligus menentukan status Hadir atau Terlambat dan menghitung menit keterlambatan berdasarkan toleransi shift.
    // Proses dibungkus transaksi dengan row lock (lockForUpdate) agar dua permintaan presensi masuk yang terkirim hampir bersamaan (misalnya double-tap, atau bentrok dengan baris yang sudah ada untuk tanggal ini seperti baris 'Alpha' dari TandaiAlphaOtomatisJob) tidak saling menimpa data foto, lokasi, dan status sebelum salah satunya menyimpan.
    // Pendekatan ini konsisten dengan presensiPulang() dan mencegah kondisi balapan (race condition) yang dapat terjadi bila penyimpanan dilakukan tanpa kunci.
    public function presensiMasuk(Karyawan $karyawan, ?string $foto = null, ?float $lat = null, ?float $lon = null, ?string $sumberFoto = null, ?string $hashFoto = null, bool $fotoMirip = false, ?string $statusWajah = null, ?float $jarakWajah = null, ?string $statusLiveness = null, ?string $tantanganLiveness = null): Presensi
    {
        $now = Carbon::now();
        $shift = $karyawan->shift;
        $acuan = $this->tanggalAcuan($shift, $now);
        $jadwal = $this->jadwal($shift, $acuan);

        $terlambat = false;
        $menitTerlambat = 0;

        // Menghitung status keterlambatan dan menit terlambat berdasarkan jam masuk target ditambah toleransi shift.
        // Perhitungan dilewati (selalu Hadir) apabila toleransi tidak diisi atau 0, karena toleransi kosong atau 0 berarti pengecekan keterlambatan tidak dipakai, bukan toleransi 0 menit yang membuat keterlambatan 1 menit langsung dianggap Terlambat.
        // Hal ini konsisten dengan buffer_awal dan buffer_akhir yang bernilai 0, yang juga berarti aturannya tidak berlaku; toleransi selalu berlaku untuk semua shift.
        if (($shift->toleransi ?? 0) > 0) {
            $batasHadir = $jadwal['jam_masuk_target']->copy()->addMinutes($shift->toleransi);
            $terlambat = $now->greaterThan($batasHadir);
            // Menghitung menit terlambat mulai dari batas toleransi ($batasHadir), bukan dari jam masuk target shift, karena toleransi adalah masa tenggang yang tidak dihitung sebagai keterlambatan.
            // Hasil dibulatkan ke atas dengan minimum 1 menit apabila $terlambat bernilai true, agar keterlambatan kurang dari satu menit penuh (misalnya batas toleransi 08:15:00, masuk 08:15:30) tidak tersimpan sebagai status Terlambat dengan menit_terlambat 0 yang membuat keterangan otomatis salah menyebut "Masuk tepat waktu".
            $menitTerlambat = $terlambat ? max(1, (int) ceil($batasHadir->diffInSeconds($now) / 60)) : 0;
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($karyawan, $shift, $acuan, $now, $foto, $lat, $lon, $sumberFoto, $hashFoto, $fotoMirip, $statusWajah, $jarakWajah, $statusLiveness, $tantanganLiveness, $terlambat, $menitTerlambat, $jadwal) {
            // Mengunci baris presensi hari ini (jika ada) selama transaksi berlangsung, sehingga request lain yang bersamaan harus menunggu.
            $presensi = Presensi::where('id_karyawan', $karyawan->id_karyawan)
                ->whereDate('tanggal', $acuan->toDateString())
                ->lockForUpdate()
                ->first();

            // Memastikan ulang di dalam kunci bahwa baris ini belum memiliki jam_masuk; apabila sudah ada (dari request bersamaan atau presensi masuk sebelumnya), penulisan ulang dibatalkan agar foto, lokasi, status, dan menit terlambat milik penyimpanan pertama tidak tertimpa.
            if ($presensi && $presensi->jam_masuk !== null) {
                return $presensi;
            }

            $atribut = [
                'id_shift' => $shift->id_shift,
                'jam_masuk' => $now,
                'status' => $terlambat ? 'Terlambat' : 'Hadir',
                'menit_terlambat' => $menitTerlambat,
                'foto_masuk' => $foto,
                // Menyimpan asal foto ('kamera' hasil getUserMedia() secara langsung, atau 'galeri' hasil pilih file) sebagai jejak yang dapat ditinjau admin di Riwayat Presensi; hal ini tidak mencegah penyalahgunaan foto galeri.
                'sumber_foto_masuk' => $sumberFoto,
                // Menyimpan pHash dan penanda kemiripan foto (khusus foto dari galeri); lihat App\Support\ImageHash dan PresensiController::hitungKemiripanFoto().
                'phash_foto_masuk' => $hashFoto,
                'foto_masuk_mirip_sebelumnya' => $fotoMirip,
                // Menyimpan hasil verifikasi wajah (Face Recognition) foto masuk, bernilai null bila tidak ada foto; lihat App\Support\FaceRecognition.
                'status_wajah_masuk' => $statusWajah,
                'jarak_wajah_masuk' => $jarakWajah,
                // Menyimpan hasil Liveness Detection foto masuk beserta jenis tantangannya, bernilai null bila tidak ada foto; lihat App\Support\Liveness.
                'status_liveness_masuk' => $statusLiveness,
                'tantangan_liveness_masuk' => $tantanganLiveness,
                // Menyimpan hash SHA-256 berkas foto masuk sebagai jejak keaslian yang tetap ada walaupun berkas fotonya kelak diarsipkan; bernilai null bila tidak ada foto.
                'sha256_foto_masuk' => $this->hashBerkasFoto($foto),
                'latitude_masuk' => $lat,
                'longitude_masuk' => $lon,
                // Menyimpan salinan jadwal jam masuk dan pulang target shift pada saat presensi terjadi, agar keterangan otomatis pada riwayat lama tidak berubah apabila jadwal shift diubah admin di kemudian hari.
                'jadwal_masuk' => $jadwal['jam_masuk_target'],
                'jadwal_pulang' => $jadwal['jam_pulang_target'],
            ];

            // Memperbarui baris presensi yang sudah ada (misalnya baris 'Alpha' yang sudah tercatat lebih dulu untuk tanggal ini).
            if ($presensi) {
                $presensi->update($this->saringKolomWajah($atribut));

                return $presensi;
            }

            // Menyimpan baris Presensi baru untuk shift-day ini dengan jam masuk, status kehadiran, foto, dan koordinat lokasi.
            return Presensi::create($this->saringKolomWajah(array_merge($atribut, [
                'id_karyawan' => $karyawan->id_karyawan,
                'tanggal' => $acuan->toDateString(),
            ])));
        });
    }

    // Menyimpan data Presensi Pulang karyawan pada waktu saat ini, termasuk menangani kasus karyawan yang belum pernah presensi masuk.
    // Proses dibungkus transaksi dengan row lock (lockForUpdate) agar dua permintaan presensi pulang yang terkirim hampir bersamaan tidak sama-sama lolos pengecekan "belum pulang" sebelum salah satunya menyimpan.
    public function presensiPulang(Karyawan $karyawan, ?string $foto = null, ?float $lat = null, ?float $lon = null, ?string $sumberFoto = null, ?string $hashFoto = null, bool $fotoMirip = false, ?string $statusWajah = null, ?float $jarakWajah = null, ?string $statusLiveness = null, ?string $tantanganLiveness = null): Presensi
    {
        $now = Carbon::now();
        $shift = $karyawan->shift;
        $acuan = $this->tanggalAcuan($shift, $now);

        // Menentukan tanggal baris presensi yang akan diperbarui, yaitu tanggal acuan sekarang kecuali shift-day kemarin masih berlaku karena lembur lintas tengah malamnya belum berakhir (lihat presensiKemarinYangMasihLembur() dan presensiHariIni()).
        // Tanpa penentuan ini, presensi pulang yang terjadi setelah tengah malam akan membuat baris baru untuk tanggal hari ini, bukan memperbarui baris shift kemarin yang sebenarnya masih berjalan.
        $presensiKemarin = $this->presensiKemarinYangMasihLembur($karyawan, $acuan);
        $acuan = $presensiKemarin?->tanggal ?? $acuan;

        return \Illuminate\Support\Facades\DB::transaction(function () use ($karyawan, $shift, $acuan, $now, $foto, $lat, $lon, $sumberFoto, $hashFoto, $fotoMirip, $statusWajah, $jarakWajah, $statusLiveness, $tantanganLiveness) {
            // Mengunci baris presensi hari ini (jika ada) selama transaksi berlangsung, sehingga request lain yang bersamaan harus menunggu.
            $presensi = Presensi::where('id_karyawan', $karyawan->id_karyawan)
                ->whereDate('tanggal', $acuan->toDateString())
                ->lockForUpdate()
                ->first();

            // Memperbarui baris presensi yang sudah ada dengan jam pulang, foto, dan koordinat lokasi.
            if ($presensi) {
                // Memastikan ulang di dalam kunci bahwa jam_pulang belum terisi; apabila request bersamaan sudah lebih dulu menyimpan, penulisan ulang dibatalkan agar foto dan lokasi milik penyimpanan pertama tidak tertimpa.
                if ($presensi->jam_pulang !== null) {
                    return $presensi;
                }

                $presensi->update($this->saringKolomWajah([
                    'jam_pulang' => $now,
                    'foto_pulang' => $foto,
                    'sumber_foto_pulang' => $sumberFoto,
                    'phash_foto_pulang' => $hashFoto,
                    'foto_pulang_mirip_sebelumnya' => $fotoMirip,
                    // Menyimpan hasil verifikasi wajah (Face Recognition) foto pulang, bernilai null bila tidak ada foto; lihat App\Support\FaceRecognition.
                    'status_wajah_pulang' => $statusWajah,
                    'jarak_wajah_pulang' => $jarakWajah,
                    // Menyimpan hasil Liveness Detection foto pulang beserta jenis tantangannya, bernilai null bila tidak ada foto; lihat App\Support\Liveness.
                    'status_liveness_pulang' => $statusLiveness,
                    'tantangan_liveness_pulang' => $tantanganLiveness,
                    // Menyimpan hash SHA-256 berkas foto pulang sebagai jejak keaslian yang tetap ada walaupun berkas fotonya kelak diarsipkan; bernilai null bila tidak ada foto.
                    'sha256_foto_pulang' => $this->hashBerkasFoto($foto),
                    'latitude_pulang' => $lat,
                    'longitude_pulang' => $lon,
                ]));

                return $presensi;
            }

            // Menyimpan baris presensi baru berstatus 'Alpha' ketika karyawan presensi pulang tanpa pernah presensi masuk sebelumnya.
            return Presensi::create($this->saringKolomWajah([
                'id_karyawan' => $karyawan->id_karyawan,
                'id_shift' => $shift->id_shift,
                'tanggal' => $acuan->toDateString(),
                'status' => 'Alpha',
                'menit_terlambat' => 0,
                'jam_pulang' => $now,
                'foto_pulang' => $foto,
                'sumber_foto_pulang' => $sumberFoto,
                'phash_foto_pulang' => $hashFoto,
                'foto_pulang_mirip_sebelumnya' => $fotoMirip,
                // Menyimpan hasil verifikasi wajah (Face Recognition) foto pulang, bernilai null bila tidak ada foto; lihat App\Support\FaceRecognition.
                'status_wajah_pulang' => $statusWajah,
                'jarak_wajah_pulang' => $jarakWajah,
                // Menyimpan hasil Liveness Detection foto pulang beserta jenis tantangannya, bernilai null bila tidak ada foto; lihat App\Support\Liveness.
                'status_liveness_pulang' => $statusLiveness,
                'tantangan_liveness_pulang' => $tantanganLiveness,
                // Menyimpan hash SHA-256 berkas foto pulang sebagai jejak keaslian yang tetap ada walaupun berkas fotonya kelak diarsipkan; bernilai null bila tidak ada foto.
                'sha256_foto_pulang' => $this->hashBerkasFoto($foto),
                'latitude_pulang' => $lat,
                'longitude_pulang' => $lon,
            ]));
        });
    }

    // Menjalankan penandaan Alpha otomatis bagi karyawan aktif yang tidak presensi masuk, untuk satu tanggal tunggal atau rentang beberapa hari ke belakang termasuk hari ini; mengembalikan jumlah baris yang ditandai.
    // Nilai bawaan $jumlahHari adalah 14 hari sebagai jaring pengaman tambahan: nilai ini relevan ketika scheduler (cron) tidak berjalan sama sekali sehingga satu-satunya jalur yang tersisa adalah middleware TandaiAlphaOtomatis (dipicu oleh aktivitas login), atau ketika command dijalankan manual tanpa opsi --hari.
    // Selama scheduler per jam berjalan normal, jendela 3 hari sudah lebih dari cukup; 14 hari dipilih agar tetap menutup celah realistis seperti cron yang berhenti selama akhir pekan panjang atau libur beruntun tanpa ada admin atau karyawan yang login, dengan biaya tambahan yang masih murah.
    public function tandaiAlphaOtomatis(int $jumlahHari = 14, ?Carbon $tanggalTunggal = null): int
    {
        // Menentukan daftar tanggal yang akan diperiksa, yaitu satu tanggal tunggal apabila diisi, atau rentang beberapa hari ke belakang dari hari ini.
        $daftarTanggal = $tanggalTunggal
            ? [$tanggalTunggal->copy()->startOfDay()]
            : collect(range(0, max(1, $jumlahHari) - 1))
                ->map(fn ($mundur) => Carbon::today()->subDays($mundur))
                ->reverse()
                ->values()
                ->all();

        // Mengambil data karyawan berstatus aktif beserta relasi shift-nya.
        $karyawanAktif = Karyawan::whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            ->with('shift')
            ->get();

        $totalDitandai = 0;
        // Memproses penandaan Alpha untuk setiap tanggal pada daftar tanggal yang telah ditentukan.
        foreach ($daftarTanggal as $tanggal) {
            $totalDitandai += $this->tandaiAlphaTanggal($tanggal, $karyawanAktif);
        }

        return $totalDitandai;
    }

    // Memproses penandaan Alpha untuk satu tanggal shift terhadap seluruh karyawan aktif yang tanggal masuknya sudah lewat atau sama dengan tanggal ini; mengembalikan jumlah karyawan yang baru ditandai pada tanggal tersebut.
    // Baris 'Alpha' dibuat sejak jam masuk shift terlewati (tidak menunggu shift berakhir), sehingga karyawan yang belum presensi masuk langsung tercatat di Riwayat Presensi sebagai "sedang berlangsung" berstatus Tidak Presensi.
    // statusTampilan() menampilkan baris ini sebagai sedang berlangsung selama jam pulang target belum lewat, lalu beralih sendiri menjadi status final begitu shift berakhir tanpa memerlukan proses terpisah.
    private function tandaiAlphaTanggal(Carbon $tanggal, \Illuminate\Support\Collection $karyawanAktif): int
    {
        $ditandai = 0;

        // Mengambil sekali id karyawan yang sudah memiliki baris presensi pada tanggal ini (dari sumber mana pun), sebagai pengganti query exists() untuk setiap pasangan karyawan dan tanggal, sehingga jumlah query berkurang drastis.
        $sudahPunyaBaris = Presensi::whereDate('tanggal', $tanggal->toDateString())
            ->pluck('id_karyawan')
            ->flip();

        foreach ($karyawanAktif as $karyawan) {
            // Melewati karyawan yang tanggal presensinya masih sebelum tanggal masuk, karena riwayat presensi baru berjalan sejak tanggal masuk karyawan.
            if ($karyawan->tanggal_masuk && $tanggal->lt($karyawan->tanggal_masuk)) {
                continue;
            }

            $jadwal = $this->jadwal($karyawan->shift, $tanggal->copy()->startOfDay());

            // Memastikan jam masuk shift sudah terlewati sebelum menandai baris Alpha ini; begitu jam masuk tiba tanpa karyawan presensi masuk, baris langsung dicatat tanpa menunggu jam pulang target.
            if (Carbon::now()->lessThan($jadwal['jam_masuk_target'])) {
                continue;
            }

            // Memastikan belum ada baris presensi untuk karyawan pada tanggal ini, dari sumber mana pun.
            if ($sudahPunyaBaris->has($karyawan->id_karyawan)) {
                continue;
            }

            // Memastikan karyawan tidak sedang dalam pengajuan Izin/Sakit/Cuti yang disetujui dan mencakup tanggal ini; Lembur sengaja tidak diikutkan karena bukan pengganti kehadiran shift reguler.
            $sedangIzin = $karyawan->izin()
                ->whereIn('jenis', ['Izin', 'Sakit', 'Cuti'])
                ->where('status', 'Disetujui')
                ->whereDate('tanggal_mulai', '<=', $tanggal->toDateString())
                ->whereDate('tanggal_selesai', '>=', $tanggal->toDateString())
                ->exists();

            if ($sedangIzin) {
                continue;
            }

            // Memastikan tanggal ini bukan Hari Libur yang berlaku bagi karyawan, baik pola Tanggal Tertentu maupun Hari Mingguan.
            $daftarLibur = HariLibur::daftarUntuk($karyawan);
            if (HariLibur::cocokDenganTanggal($tanggal, $daftarLibur)) {
                continue;
            }

            // Menyimpan baris Presensi baru berstatus 'Alpha' ke dalam tabel presensi untuk karyawan yang tidak presensi pada tanggal ini.
            // Kolom keterangan sengaja dibiarkan kosong karena PresensiController menyusun kalimat keterangan secara otomatis sesuai kondisi baris (misalnya "Tidak presensi masuk." selagi berlangsung, atau "Tidak presensi." setelah final); kolom ini baru terisi apabila admin melakukan Koreksi Presensi manual.
            try {
                Presensi::create([
                    'id_karyawan' => $karyawan->id_karyawan,
                    'id_shift' => $karyawan->id_shift,
                    'tanggal' => $tanggal->toDateString(),
                    'status' => 'Alpha',
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // Menangani kondisi ketika karyawan baru saja presensi (request lain menyisipkan baris setelah pengecekan di atas): karyawan tidak perlu ditandai.
                continue;
            }

            $ditandai++;
        }

        return $ditandai;
    }

    // Menyusun keterangan presensi otomatis yang sama dengan "Keterangan Presensi" pada Detail Riwayat Presensi, agar Detail Rekap Presensi menampilkan keterangan yang konsisten.
    // Bernilai null untuk izin, sakit, atau cuti sehari penuh karena keterangannya berasal dari pengajuan, atau apabila shift tidak tersedia.
    public function keteranganPresensi(Presensi $presensi, Karyawan $karyawan, array $tanggalIzinJam): ?string
    {
        $shift = $presensi->shift ?? $karyawan->shift;
        if (! $shift) {
            return null;
        }

        // Mengambil izin atau sakit per jam yang disetujui pada tanggal presensi, hanya apabila tanggal tersebut tercatat memiliki pengajuan jam.
        $izinJam = isset($tanggalIzinJam[$presensi->tanggal->toDateString()])
            ? $this->izinJamDisetujuiUntukTanggal($karyawan, $presensi->tanggal)
            : null;

        // Melewati izin, sakit, atau cuti sehari penuh karena tidak memerlukan keterangan otomatis.
        $isIzinStatus = in_array($presensi->status, ['Izin', 'Sakit', 'Cuti'], true);
        $isIzinJamSebagianHari = $isIzinStatus && $izinJam !== null;
        if ($isIzinStatus && ! $isIzinJamSebagianHari) {
            return null;
        }

        // Memakai keterangan izin per jam apabila izin sebagian hari belum tiba; selain itu keterangan disusun otomatis.
        if ($isIzinJamSebagianHari && $presensi->tanggal->isFuture()) {
            return $this->kalimatIzinJam($izinJam);
        }

        $jadwal = $this->jadwal($shift, $presensi->tanggal);
        $jamMasukTarget = $presensi->jadwal_masuk ?? $jadwal['jam_masuk_target'];
        $jamPulangTarget = $this->jamPulangTargetEfektif($presensi, $presensi->jadwal_pulang ?? $jadwal['jam_pulang_target']);
        ['sedang_berlangsung' => $sedangBerlangsung] = $this->statusTampilan($presensi);

        return $this->keteranganPresensiOtomatis($presensi, $jamMasukTarget, $jamPulangTarget, $sedangBerlangsung, $izinJam);
    }

    // Menentukan target jam pulang efektif: jam selesai lembur yang disetujui apabila lebih akhir dari jam pulang shift.
    public function jamPulangTargetEfektif(Presensi $presensi, Carbon $jamPulangTarget): Carbon
    {
        $jamSelesaiLembur = $this->jamSelesaiLemburDisetujuiUntuk($presensi);

        return ($jamSelesaiLembur && $jamSelesaiLembur->greaterThan($jamPulangTarget))
            ? $jamSelesaiLembur
            : $jamPulangTarget;
    }

    // Menyusun keterangan otomatis presensi berdasarkan jam masuk, jam pulang, jadwal shift, dan izin per jam.
    public function keteranganPresensiOtomatis(Presensi $presensi, Carbon $jamMasukTarget, Carbon $jamPulangTarget, bool $sedangBerlangsung, ?Izin $izinJam = null): string
    {
        // Menyusun bagian keterangan jam masuk.
        $bagianMasuk = $this->bagianKeteranganMasuk($presensi, $jamMasukTarget);

        // Menangani presensi yang masih berlangsung dengan hanya menampilkan keterangan masuk.
        if ($sedangBerlangsung) {
            return $this->tambahkanKalimatIzinJam("{$bagianMasuk}.", $izinJam);
        }

        // Menangani kondisi ketika tidak ada presensi masuk maupun pulang.
        if (! $presensi->jam_masuk && ! $presensi->jam_pulang) {
            return $this->tambahkanKalimatIzinJam('Tidak presensi.', $izinJam);
        }

        // Menangani kondisi ketika presensi masuk normal namun tidak ada presensi pulang.
        if (! $presensi->jam_pulang && $this->masukNormal($presensi, $jamMasukTarget)) {
            return $this->tambahkanKalimatIzinJam('Tidak Presensi Pulang.', $izinJam);
        }

        $bagianPulang = $this->bagianKeteranganPulang($presensi, $jamPulangTarget);

        // Menangani kondisi ketika presensi pulang normal namun tidak ada presensi masuk.
        if (! $presensi->jam_masuk && $this->pulangNormal($presensi, $jamPulangTarget)) {
            return $this->tambahkanKalimatIzinJam('Tidak Presensi Masuk.', $izinJam);
        }

        // Menangani kondisi ketika presensi masuk dan pulang sama-sama normal (tepat waktu).
        if ($this->masukNormal($presensi, $jamMasukTarget) && $this->pulangNormal($presensi, $jamPulangTarget)) {
            return $this->tambahkanKalimatIzinJam('Tepat waktu.', $izinJam);
        }

        // Menampilkan keterangan masuk saja apabila presensi pulang normal.
        if ($presensi->jam_pulang && $this->pulangNormal($presensi, $jamPulangTarget)) {
            return $this->tambahkanKalimatIzinJam("{$bagianMasuk}.", $izinJam);
        }

        // Menampilkan keterangan masuk dan pulang apabila terdapat ketidaksesuaian pada keduanya.
        return $this->tambahkanKalimatIzinJam("{$bagianMasuk}, {$bagianPulang}.", $izinJam);
    }

    // Menentukan apakah presensi masuk normal, yaitu tidak lebih awal dari jadwal dan tidak terlambat.
    private function masukNormal(Presensi $presensi, Carbon $jamMasukTarget): bool
    {
        return $presensi->jam_masuk
            && ! $presensi->jam_masuk->lessThan($jamMasukTarget)
            && $presensi->menit_terlambat <= 0;
    }

    // Menentukan apakah presensi pulang normal, yaitu tidak lebih awal dari jadwal pulang.
    private function pulangNormal(Presensi $presensi, Carbon $jamPulangTarget): bool
    {
        return $presensi->jam_pulang && ! $presensi->jam_pulang->lessThan($jamPulangTarget);
    }

    // Menyusun kalimat keterangan izin per jam berupa rentang jam, atau alasan apabila rentang jam tidak tersedia.
    public function kalimatIzinJam(Izin $izinJam): string
    {
        $rentang = $izinJam->rentangJam();

        return $rentang
            ? "{$izinJam->jenis} mulai dari {$rentang['mulai']} WIB sampai {$rentang['selesai']} WIB"
            : "{$izinJam->jenis}: " . ($izinJam->alasan ?: 'tidak ada alasan yang dicantumkan');
    }

    // Menambahkan kalimat izin per jam pada keterangan dasar apabila terdapat izin per jam.
    private function tambahkanKalimatIzinJam(string $kalimatDasar, ?Izin $izinJam): string
    {
        if (! $izinJam) {
            return $kalimatDasar;
        }

        return "{$kalimatDasar}\n{$this->kalimatIzinJam($izinJam)}";
    }

    // Menyusun bagian keterangan masuk: tidak presensi, masuk lebih awal, terlambat, atau tepat waktu.
    private function bagianKeteranganMasuk(Presensi $presensi, Carbon $jamMasukTarget): string
    {
        if (! $presensi->jam_masuk) {
            return 'Tidak presensi masuk';
        }

        // Menghitung menit masuk lebih awal dari jadwal masuk.
        $menitLebihAwal = $presensi->jam_masuk->lessThan($jamMasukTarget)
            ? $presensi->jam_masuk->diffInMinutes($jamMasukTarget) : 0;
        if ($menitLebihAwal > 0) {
            return "Masuk lebih awal {$menitLebihAwal} menit";
        }

        if ($presensi->menit_terlambat > 0) {
            return "Terlambat {$presensi->menit_terlambat} menit";
        }

        return 'Masuk tepat waktu';
    }

    // Menyusun bagian keterangan pulang: tidak presensi, pulang lebih awal, atau jam pulang.
    private function bagianKeteranganPulang(Presensi $presensi, Carbon $jamPulangTarget): string
    {
        if (! $presensi->jam_pulang) {
            return 'Tidak presensi pulang';
        }

        // Menghitung menit pulang lebih awal dari jadwal pulang.
        $menitPulangLebihAwal = $presensi->jam_pulang->lessThan($jamPulangTarget)
            ? $presensi->jam_pulang->diffInMinutes($jamPulangTarget) : 0;
        if ($menitPulangLebihAwal > 0) {
            return "Pulang lebih awal {$menitPulangLebihAwal} menit";
        }

        return "Pulang pukul {$presensi->jam_pulang->format('H:i')} WIB";
    }
}