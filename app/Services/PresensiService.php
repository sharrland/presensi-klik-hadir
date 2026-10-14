<?php

namespace App\Services;

use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Shift;
use Illuminate\Support\Carbon;

// Digunakan untuk menampung seluruh aturan bisnis presensi masuk/pulang yang mengacu pada pengaturan shift: buffer_awal, buffer_akhir, dan toleransi keterlambatan.
class PresensiService
{
    // Menghitung jadwal jam masuk dan jam pulang target shift pada suatu tanggal, beserta waktu mulai tampil tombol Presensi Masuk dan Presensi Pulang.
    public function jadwal(Shift $shift, Carbon $tanggal): array
    {
        $jamMasuk = $tanggal->copy()->setTimeFromTimeString($shift->jam_masuk);
        $jamPulang = $tanggal->copy()->setTimeFromTimeString($shift->jam_pulang);

        // Menentukan waktu mulai tampil tombol Presensi Masuk: buffer_awal SELALU berlaku untuk semua shift (kosong/0 berarti tombol tampil sejak jam masuk itu sendiri, tanpa jendela awal).
        $mulaiTampil = $jamMasuk->copy()->subMinutes($shift->buffer_awal ?? 0);

        // Menentukan waktu mulai tampil tombol Presensi Pulang: buffer_akhir SELALU berlaku untuk semua shift (kosong/0 berarti tombol tampil sejak jam pulang itu sendiri, tanpa jendela akhir).
        $mulaiTampilPulang = $jamPulang->copy()->subMinutes($shift->buffer_akhir ?? 0);

        return [
            'mulai_tampil' => $mulaiTampil,
            'jam_masuk_target' => $jamMasuk,
            'jam_pulang_target' => $jamPulang,
            'mulai_tampil_pulang' => $mulaiTampilPulang,
        ];
    }

    // Menentukan tanggal acuan (shift-day) yang berlaku untuk suatu momen waktu. Karena shift tidak lagi bisa lintas hari, tanggal acuan selalu sama dengan tanggal kalender saat ini.
    public function tanggalAcuan(Shift $shift, Carbon $now): Carbon
    {
        return $now->copy()->startOfDay();
    }

    // Mengambil data presensi karyawan untuk shift-day yang sedang berlaku berdasarkan tanggalAcuan(), bukan sekadar tanggal kalender hari ini.
    //
    // PENANGANAN LEMBUR LINTAS TENGAH MALAM: apabila belum ada baris presensi untuk tanggal kalender acuan
    // (biasanya hari ini), TETAPI shift-day SEBELUMNYA memiliki baris yang sudah presensi masuk namun belum
    // presensi pulang DAN baris tsb punya pengajuan Lembur Disetujui yang jam selesainya (dengan penyesuaian
    // lintas tengah malam, lihat jamSelesaiLemburDisetujuiUntuk()) menembus ke tanggal acuan sekarang, maka
    // baris shift-day SEBELUMNYA itulah yang masih dianggap "hari ini" - karyawan tetap diarahkan menyelesaikan
    // presensi pulang untuk baris tsb, alih-alih dianggap belum presensi sama sekali pada tanggal baru
    // (perbaikan bug: tanpa ini, begitu tanggal kalender berganti di tengah lembur, karyawan tidak bisa lagi
    // presensi pulang untuk shift kemarin sama sekali).
    public function presensiHariIni(Karyawan $karyawan, ?Carbon $tanggal = null): ?Presensi
    {
        $tanggal ??= Carbon::now();
        $acuan = $this->tanggalAcuan($karyawan->shift, $tanggal);

        $presensi = Presensi::where('id_karyawan', $karyawan->id_karyawan)
            ->whereDate('tanggal', $acuan->toDateString())
            ->first();

        return $presensi ?? $this->presensiKemarinYangMasihLembur($karyawan, $acuan);
    }

    // Mencari baris presensi shift-day KEMARIN (relatif terhadap $acuan) yang masih dianggap "berlaku" karena
    // lembur lintas tengah malamnya belum berakhir - lihat catatan lengkap pada presensiHariIni(). Dipakai baik
    // oleh presensiHariIni() (untuk keperluan tampilan/gating tombol) maupun presensiPulang() (agar baris yang
    // di-update benar-benar baris kemarin ini, bukan membuat baris baru untuk tanggal acuan sekarang).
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

    // Menentukan apakah karyawan sudah melakukan presensi masuk, berdasarkan terisinya kolom jam_masuk pada baris presensi.
    public function sudahMasuk(?Presensi $presensi): bool
    {
        return $presensi !== null && $presensi->jam_masuk !== null;
    }

    // Menentukan apakah karyawan sudah melakukan presensi pulang, berdasarkan terisinya kolom jam_pulang pada baris presensi.
    public function sudahPulang(?Presensi $presensi): bool
    {
        return $presensi !== null && $presensi->jam_pulang !== null;
    }

    // Menentukan apakah status presensi hari ini sudah final (Izin/Sakit/Cuti) sehingga karyawan tidak boleh menekan tombol presensi dan menimpa status tsb, kecuali untuk kasus izin berdurasi "Jam".
    // CATATAN: 'Alpha' SENGAJA TIDAK dimasukkan ke daftar status final di sini, berbeda dari Izin/Sakit/Cuti
    // yang merupakan keputusan admin yang harus dihormati. 'Alpha' hanyalah penanda otomatis sementara
    // ("belum/tidak presensi masuk", lihat tandaiAlphaTanggal()) yang kini SUDAH bisa tercatat sejak jam
    // masuk shift terlewati, SELAGI shift-day masih berjalan pada tanggal yang sama - karyawan tetap harus
    // bisa presensi masuk (walau terlambat) maupun presensi pulang (walau tanpa pernah presensi masuk)
    // sampai tanggal berganti, bukan langsung terkunci begitu baris 'Alpha' ini tercatat. Lihat juga
    // bisaPresensiMasuk()/bisaPresensiPulang() dan requirement "tetap bisa presensi pulang walau jam pulang
    // shift sudah terlewat, sampai tidak berganti hari" pada laporan pengujian.
    public function statusSudahDitentukan(?Presensi $presensi, Karyawan $karyawan): bool
    {
        // Memastikan baris presensi ada dan berstatus salah satu dari status final (Izin/Sakit/Cuti) sebelum dianggap sudah ditentukan.
        if ($presensi === null || ! in_array($presensi->status, ['Izin', 'Sakit', 'Cuti'], true)) {
            return false;
        }

        // Menangani pengecualian: status Izin/Sakit yang sebenarnya berasal dari pengajuan berdurasi "Jam" tidak dianggap final, karena karyawan tetap wajib presensi masuk/pulang seperti biasa.
        if (in_array($presensi->status, ['Izin', 'Sakit'], true)
            && $this->adaIzinJamDisetujuiUntukTanggal($karyawan, $presensi->tanggal)
        ) {
            return false;
        }

        return true;
    }

    // Mengambil status keberadaan pengajuan Izin/Sakit berdurasi "Jam" yang sudah berstatus Disetujui untuk tanggal tertentu, tanpa mempedulikan jam berapa sekarang.
    // Mengembalikan pengajuan Izin/Sakit durasi "Jam" yang SUDAH DISETUJUI untuk karyawan pada tanggal
    // tertentu (atau null jika tidak ada). Dipakai untuk menampilkan badge kedua "Sebagian Hari" pada halaman
    // Presensi milik karyawan, baik SEBELUM maupun SESUDAH presensi masuk tercatat, agar konsisten dengan
    // badge yang sama pada halaman Riwayat/Detail Presensi (lihat konfirmasi kondisi presensi pada laporan
    // pengujian).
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

    public function adaIzinJamDisetujuiUntukTanggal(Karyawan $karyawan, Carbon $tanggal): bool
    {
        return $this->izinJamDisetujuiUntukTanggal($karyawan, $tanggal) !== null;
    }

    // Menentukan status "pratinjau" yang ditampilkan secara real-time pada halaman Presensi milik karyawan,
    // KHUSUS untuk kondisi: belum ada baris presensi sama sekali hari ini (belum presensi masuk ataupun pulang),
    // bukan hari libur atau izin/sakit/cuti sehari penuh yang disetujui, DAN jadwal jam masuk shift sudah
    // terlewati. Tanpa ini, karyawan yang belum presensi masuk padahal jam masuknya sudah lewat hanya melihat
    // label generik "Belum Presensi" yang tidak informatif, alih-alih status yang mencerminkan kondisi
    // sebenarnya (konfirmasi kondisi presensi pada laporan pengujian).
    //
    // Mengembalikan 'Alpha' (bukan string literal "Tidak Presensi") agar badge status memakai pemetaan warna &
    // label yang SAMA dengan status final (lihat resources/views/components/status-presensi.blade.php: 'Alpha'
    // -> label "Tidak Presensi", warna merah) - status ini memang pratinjau dari status final yang akan
    // tercatat apabila karyawan tidak kunjung presensi masuk hingga shift berakhir.
    public function statusLiveBelumPresensi(Karyawan $karyawan, ?Presensi $presensi): ?string
    {
        // Hanya relevan ketika belum ada baris presensi sama sekali untuk hari ini.
        if ($presensi !== null) {
            return null;
        }

        // Melewati kondisi hari libur atau izin/sakit/cuti sehari penuh yang disetujui, karena kondisi tsb sudah punya pesan/status sendiri di halaman ini.
        if ($this->sedangLiburAtauIzinDisetujui($karyawan)) {
            return null;
        }

        $shift = $karyawan->shift;
        $acuan = $this->tanggalAcuan($shift, Carbon::now());
        $jadwal = $this->jadwal($shift, $acuan);

        // Menandai "Tidak Presensi" hanya setelah jadwal jam masuk benar-benar terlewati, bukan sebelum jam masuk tiba (agar status ini tidak muncul lebih awal dari waktunya).
        if (Carbon::now()->lessThan($jadwal['jam_masuk_target'])) {
            return null;
        }

        return 'Alpha';
    }

    // Menentukan apakah shift-day yang sedang berlaku merupakan Hari Libur bagi karyawan ini, atau sudah tercakup pengajuan Izin/Sakit/Cuti berdurasi "Hari" yang disetujui.
    public function sedangLiburAtauIzinDisetujui(Karyawan $karyawan): bool
    {
        $acuan = $this->tanggalAcuan($karyawan->shift, Carbon::now());

        // Memastikan tanggal acuan bukan hari libur yang berlaku untuk karyawan ini sebelum memeriksa pengajuan izin.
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

    // Menyusun pesan spesifik yang menjelaskan alasan presensi tidak diperlukan hari ini, mengikuti prioritas dan
    // kondisi yang sama dengan sedangLiburAtauIzinDisetujui() (Hari Libur diutamakan atas Izin/Sakit/Cuti).
    // Dipakai pada halaman Presensi karyawan; bernilai null apabila sedangLiburAtauIzinDisetujui() bernilai false.
    public function pesanLiburAtauIzin(Karyawan $karyawan): ?string
    {
        $acuan = $this->tanggalAcuan($karyawan->shift, Carbon::now());

        // Menangani kondisi Hari Libur terlebih dahulu, dengan kalimat berbeda untuk pola Hari Mingguan (berulang)
        // dan pola Tanggal Tertentu, karena keduanya butuh susunan kalimat yang berbeda agar terbaca wajar.
        $libur = HariLibur::cariCocokDenganTanggal($acuan, HariLibur::daftarUntuk($karyawan));
        if ($libur) {
            return $libur->isHariMingguan()
                ? "Hari ini adalah jadwal libur mingguan {$libur->jenis_libur}. Anda tidak perlu melakukan presensi."
                : "Hari ini adalah hari libur {$libur->jenis_libur}. Anda tidak perlu melakukan presensi.";
        }

        // Menangani kondisi pengajuan Izin/Sakit/Cuti berdurasi "Hari" yang sudah disetujui, dengan kalimat
        // berbeda per jenis pengajuan.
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

    // Mengembalikan shift yang relevan untuk perhitungan jadwal presensi PULANG: shift yang tercatat pada baris presensi
    // saat karyawan presensi masuk hari ini (id_shift snapshot), atau shift karyawan saat ini apabila belum ada presensi
    // masuk sama sekali. Tujuannya agar jendela tombol Presensi Pulang & pesan terkait TIDAK berubah mendadak apabila
    // admin mengganti shift karyawan setelah karyawan sudah presensi masuk memakai shift yang lama (lihat temuan D10
    // pada laporan pengujian: sebelumnya gating memakai shift karyawan yang live/terbaru sementara keterangan otomatis
    // memakai snapshot jadwal_masuk/jadwal_pulang, sehingga dua sumber tersebut bisa berbeda).
    public function shiftEfektifUntuk(Karyawan $karyawan, ?Presensi $presensi): Shift
    {
        if ($presensi && $presensi->id_shift && $presensi->jam_masuk !== null) {
            return $presensi->shift ?: $karyawan->shift;
        }

        return $karyawan->shift;
    }

    // Menentukan apakah karyawan memiliki pengajuan Izin/Sakit berdurasi "Jam" yang SUDAH DISETUJUI untuk shift-day ini, dan waktu sekarang sudah mencapai jam_mulai pengajuan tsb dikurangi buffer_akhir shift, sehingga presensi pulang dapat dibuka mengikuti jadwal izin (bukan jam pulang shift biasa).
    // Mengikuti KONSEP AJUAN SAKIT/IZIN: hanya berlaku untuk kondisi "Jam selesai ajuan = jam pulang shift"
    // (izin berlangsung sampai akhir shift, karyawan tidak kembali bekerja lagi hari itu), sehingga presensi pulang
    // sudah bisa dibuka sejak jam_mulai izin dikurangi buffer_akhir, tanpa perlu menunggu sampai mendekati
    // jam_selesai/jam pulang shift. Untuk kondisi "Durasi jam dalam rentang shift" (izin berakhir SEBELUM jam
    // pulang shift, mis. izin siang hari lalu karyawan kembali bekerja), presensi pulang TIDAK dibuka lebih awal
    // di sini - karyawan tetap mengikuti jam pulang shift seperti hari biasa lewat bisaPresensiPulang().
    public function sedangDalamIzinJamDisetujui(Karyawan $karyawan, ?Presensi $presensi = null): bool
    {
        // Memakai tanggal baris presensi ($presensi->tanggal) sebagai acuan apabila tersedia, bukan selalu
        // tanggal kalender "hari ini" - penting untuk shift-day yang masih berjalan tepat setelah tengah malam
        // akibat lembur lintas hari (lihat presensiHariIni()), agar pengajuan izin yang tersimpan di tanggal
        // shift-day tsb (bukan tanggal kalender baru) tetap ditemukan.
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
                // Menangani kondisi data lama yang belum memiliki jam_selesai tersimpan, dianggap berlaku sepanjang hari.
                if (! $izin->jam_selesai) {
                    return true;
                }

                // Melewati izin yang berakhir sebelum jam pulang shift (kondisi "Durasi jam dalam rentang shift"):
                // izin ini tidak boleh membuka tombol Presensi Pulang lebih awal, karyawan tetap bekerja sampai
                // jam pulang shift seperti biasa.
                if ($jamPulangShift && Carbon::parse($izin->jam_selesai)->format('H:i:s') < $jamPulangShift) {
                    return false;
                }

                // Menangani kondisi data lama yang belum memiliki jam_mulai tersimpan, dianggap berlaku sepanjang hari.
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

    // Menentukan apakah karyawan memiliki pengajuan Lembur yang SUDAH DISETUJUI untuk shift-day ini, dan waktu sekarang sudah mencapai jam akhir lembur dikurangi buffer_akhir shift, sehingga presensi pulang dapat dibuka mengikuti jadwal lembur (bukan jam pulang shift biasa).
    public function sedangDalamLemburDisetujui(Karyawan $karyawan, ?Presensi $presensi = null): bool
    {
        // Memakai tanggal baris presensi ($presensi->tanggal) sebagai acuan apabila tersedia - lihat catatan
        // yang sama pada sedangDalamIzinJamDisetujui().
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
                // Memastikan jam akhir lembur sudah ditentukan sebelum dipakai membuka presensi pulang lebih awal; lembur tanpa jam akhir tidak memengaruhi jendela presensi pulang.
                if (! $izin->jam_selesai) {
                    return false;
                }

                $jamSelesaiLembur = $acuan->copy()->setTimeFromTimeString(
                    Carbon::parse($izin->jam_selesai)->format('H:i:s')
                );

                // Menggeser ke hari berikutnya apabila jam selesai lembur lebih kecil atau sama dengan jam
                // mulainya (lembur lintas tengah malam) - HARUS konsisten dengan jamSelesaiLemburDisetujuiUntuk(),
                // yang sudah lebih dulu menangani kasus ini. Tanpa penyesuaian ini, lembur lintas tengah malam
                // (mis. 22:00-00:30) akan dihitung selesai pukul 00:30 PAGI HARI YANG SAMA (bukan esoknya),
                // membuat jendela presensi pulang seolah terbuka sepanjang hari alih-alih hanya menjelang
                // tengah malam (perbaikan bug, konsisten dengan T-01 pada laporan pengujian).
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

    // Mengambil pengajuan Izin/Sakit berdurasi "Jam" yang sudah Disetujui untuk shift-day ini dan jam_selesai-nya
    // sama dengan (atau setelah) jam pulang shift, yaitu kondisi "Jam selesai ajuan = jam pulang shift".
    // Dipakai untuk menyusun pesan penantian presensi pulang (sebelum jendela buffer_akhir tercapai) yang mengacu
    // pada jam_mulai izin (bukan jam_selesai), konsisten dengan sedangDalamIzinJamDisetujui() yang juga memakai
    // jam_mulai untuk menentukan kapan tombol Presensi Pulang mulai tampil pada kondisi ini.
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
                // Menangani kondisi data lama yang belum memiliki jam_selesai tersimpan, dianggap berlaku sampai akhir shift.
                if (! $izin->jam_selesai) {
                    return true;
                }

                return $jamPulangShift && Carbon::parse($izin->jam_selesai)->format('H:i:s') >= $jamPulangShift;
            });
    }

    // Mengambil pengajuan Lembur yang sudah Disetujui untuk shift-day ini, tanpa mempedulikan jam berapa sekarang.
    // Dipakai untuk menyusun pesan penantian presensi pulang (sebelum jendela buffer_akhir tercapai), berbeda
    // dengan sedangDalamLemburDisetujui() yang baru bernilai true setelah jendela buffer_akhir tercapai.
    public function lemburDisetujui(Karyawan $karyawan, ?Presensi $presensi = null): ?Izin
    {
        // Memakai tanggal baris presensi ($presensi->tanggal) sebagai acuan apabila tersedia - lihat catatan
        // yang sama pada sedangDalamIzinJamDisetujui()/sedangDalamLemburDisetujui().
        $acuan = $presensi?->tanggal ?? $this->tanggalAcuan($karyawan->shift, Carbon::now());

        return Izin::where('id_karyawan', $karyawan->id_karyawan)
            ->where('jenis', 'Lembur')
            ->where('status', 'Disetujui')
            ->whereDate('tanggal_mulai', $acuan->toDateString())
            ->first();
    }

    // Menentukan apakah tombol Presensi Masuk boleh ditampilkan saat ini, yaitu saat berada dalam jendela buffer_awal dan karyawan belum presensi masuk.
    public function bisaPresensiMasuk(Karyawan $karyawan, ?Presensi $presensi): bool
    {
        // Memastikan karyawan belum presensi masuk, status presensinya belum final, dan tidak sedang libur/izin disetujui sebelum tombol ditampilkan.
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

    // Menentukan apakah shift yang sedang berlaku bagi karyawan sudah sepenuhnya berakhir (melewati jam pulang target).
    public function shiftSudahLewat(Karyawan $karyawan): bool
    {
        $shift = $karyawan->shift;

        $now = Carbon::now();
        $acuan = $this->tanggalAcuan($shift, $now);
        $jadwal = $this->jadwal($shift, $acuan);

        return $now->greaterThan($jadwal['jam_pulang_target']);
    }

    // Menentukan apakah tombol Presensi Pulang boleh ditampilkan saat ini, yaitu saat karyawan belum presensi pulang, status presensinya belum final, dan sudah berada dalam jendela buffer_akhir.
    public function bisaPresensiPulang(Karyawan $karyawan, ?Presensi $presensi): bool
    {
        // Memastikan karyawan belum presensi pulang, status presensinya belum final, dan tidak sedang libur/izin disetujui sebelum tombol ditampilkan.
        if ($this->sudahPulang($presensi) || $this->statusSudahDitentukan($presensi, $karyawan) || $this->sedangLiburAtauIzinDisetujui($karyawan)) {
            return false;
        }

        // Menangani kondisi khusus Izin/Sakit berdurasi "Jam" yang sudah disetujui: presensi pulang mengikuti jam_selesai izin dikurangi buffer_akhir shift, bukan jam pulang shift biasa.
        if ($this->sedangDalamIzinJamDisetujui($karyawan, $presensi)) {
            return true;
        }

        // Menangani kondisi khusus pengajuan Lembur yang sudah disetujui: presensi pulang mengikuti jam akhir lembur dikurangi buffer_akhir shift, bukan jam pulang shift biasa.
        if ($this->sedangDalamLemburDisetujui($karyawan, $presensi)) {
            return true;
        }

        // Menangani kondisi ketika ADA pengajuan Lembur yang sudah disetujui untuk hari ini namun jendelanya
        // belum tercapai (baris di atas bernilai false): jendela normal jam pulang shift TIDAK BOLEH dipakai
        // sebagai jalan pintas di sini, karena jendela itu justru sudah terbuka SEBELUM jendela lembur (jam
        // pulang shift selalu lebih awal dari jam selesai lembur). Tanpa pengecualian ini, karyawan yang lemburnya
        // sudah disetujui admin tetap bisa presensi pulang tepat di jam pulang shift seolah tidak ada lembur -
        // perbaikan bug: tombol Presensi Pulang aktif prematur untuk karyawan dengan lembur disetujui.
        if ($this->lemburDisetujui($karyawan, $presensi)) {
            return false;
        }

        // Memakai shift efektif (snapshot shift saat presensi masuk terjadi, bila sudah ada) agar jendela presensi
        // pulang tidak berubah mendadak akibat pergantian shift karyawan di tengah presensi yang sedang berlangsung.
        $shift = $this->shiftEfektifUntuk($karyawan, $presensi);

        $now = Carbon::now();
        $acuan = $this->tanggalAcuan($shift, $now);
        $jadwal = $this->jadwal($shift, $acuan);

        // Menentukan visibilitas tombol berdasarkan apakah waktu sekarang sudah mencapai jendela mulai tampil pulang.
        return $now->greaterThanOrEqualTo($jadwal['mulai_tampil_pulang']);
    }

    // Menentukan status tampilan dan progres satu baris presensi (sedang berlangsung atau final), dipakai bersama oleh halaman Riwayat Presensi agar konsisten dengan Rekap Presensi.
    public function statusTampilan(Presensi $presensi): array
    {
        $shift = $presensi->shift;

        // Nilai jamPulangTarget hanya benar-benar dipakai untuk menentukan sedang_berlangsung dan reklasifikasi
        // Alpha, yang KEDUANYA mensyaratkan presensi->jam_pulang masih kosong. Untuk baris yang sudah punya
        // jam_pulang (mayoritas data historis), nilai ini tidak pernah dipakai sehingga komputasi jadwal() yang
        // relatif mahal (parsing Carbon dari jam shift) bisa dilewati tanpa mengubah hasil akhir - mengurangi
        // beban saat menghitung Rekap Presensi untuk banyak karyawan sekaligus (perbaikan performa, lihat temuan
        // H9 pada laporan pengujian).
        $jamPulangTarget = $presensi->jadwal_pulang;
        if ($jamPulangTarget === null && $presensi->jam_pulang === null && $shift) {
            $jamPulangTarget = $this->jadwal($shift, $presensi->tanggal)['jam_pulang_target'];
        }

        // Menggeser batas akhir "sedang berlangsung" ke jam selesai Lembur yang sudah Disetujui untuk tanggal
        // presensi ini, apabila lebih akhir dari jam pulang shift. Sejak perbaikan bisaPresensiPulang() (tombol
        // Presensi Pulang untuk karyawan dengan lembur disetujui baru aktif di jam selesai lembur, bukan lagi di
        // jam pulang shift biasa), status di sini WAJIB ikut digeser - tanpa ini, baris presensi karyawan yang
        // masih lembur akan salah direklasifikasi jadi 'Alpha' begitu jam pulang shift lewat, padahal karyawan
        // belum sempat diberi kesempatan presensi pulang.
        if ($jamPulangTarget !== null && $presensi->jam_pulang === null) {
            $jamSelesaiLembur = $this->jamSelesaiLemburDisetujuiUntuk($presensi);
            if ($jamSelesaiLembur && $jamSelesaiLembur->greaterThan($jamPulangTarget)) {
                $jamPulangTarget = $jamSelesaiLembur;
            }
        }

        // Menentukan apakah presensi ini masih berlangsung, yaitu sudah presensi masuk, belum presensi pulang, dan shift (atau lembur, bila ada) belum berakhir.
        $sedangBerlangsung = ! $presensi->jam_pulang && $jamPulangTarget && $jamPulangTarget->isFuture();

        // Menentukan status tampilan akhir: dialihkan menjadi 'Alpha' apabila shift sudah berakhir namun karyawan tidak pernah presensi pulang.
        $status = (! $sedangBerlangsung && $presensi->jam_masuk && ! $presensi->jam_pulang)
            ? 'Alpha'
            : $presensi->status;

        return ['status' => $status, 'sedang_berlangsung' => $sedangBerlangsung];
    }

    // Mengambil himpunan tanggal (key "Y-m-d" => true) pengajuan Izin/Sakit berdurasi "Jam" yang sudah Disetujui milik
    // satu karyawan, dipakai rekap agar tidak perlu query berulang per baris presensi.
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

    // Menentukan apakah satu baris presensi hanyalah baris "jaga-jaga" dari pengajuan Izin/Sakit berdurasi "Jam"
    // (status mentah Izin/Sakit, karyawan belum presensi masuk, dan pada tanggal itu ada ajuan jam yang disetujui).
    // Baris seperti ini BUKAN Izin/Sakit sehari penuh: rekap harus mengikuti status presensi final karyawan.
    public function barisJagaJagaIzinJam(Presensi $presensi, array $tanggalIzinJam): bool
    {
        return in_array($presensi->status, ['Izin', 'Sakit'], true)
            && $presensi->jam_masuk === null
            && isset($tanggalIzinJam[$presensi->tanggal->toDateString()]);
    }

    // Menentukan status presensi final untuk baris jaga-jaga di atas: 'Alpha' (Tidak Presensi) apabila karyawan tidak
    // presensi masuk sampai shift berakhir (atau hanya presensi pulang), atau null apabila presensi belum berjalan /
    // masih berjalan sesuai shift sehingga belum ada status final dan belum boleh dihitung sebagai apa pun.
    public function statusFinalBarisJagaJaga(Presensi $presensi, Karyawan $karyawan): ?string
    {
        if ($presensi->jam_pulang !== null) {
            return 'Alpha';
        }

        $shift = $presensi->shift ?? $karyawan->shift;
        $sudahBerakhir = ! $shift || $this->jadwal($shift, $presensi->tanggal)['jam_pulang_target']->isPast();

        return $sudahBerakhir ? 'Alpha' : null;
    }

    // Menentukan apakah jam pulang tercatat pada satu baris presensi tergolong "Awal" (ditandai pada kolom Jam Pulang
    // tabel Riwayat Presensi dan Detail Presensi dashboard). Dianggap awal apabila: (1) jam pulang lebih kecil dari jam
    // pulang shift (tanpa lembur), atau (2) bila ada pengajuan Lembur Disetujui dengan jam selesai terisi pada tanggal
    // presensi ini, jam pulang tercatat SEBELUM jam selesai lembur tsb (mis. presensi pulang dibuka dalam jendela
    // buffer_akhir sebelum lembur benar-benar selesai).
    public function pulangAwal(Presensi $presensi): bool
    {
        if (! $presensi->jam_pulang) {
            return false;
        }

        // Apabila ada lembur disetujui dengan jam selesai, jam selesai lembur (tanggal+jam lengkap) menjadi acuan
        // utama: pulang sebelum jam tsb = awal, pulang pada/sesudahnya = tidak awal. Perbandingan lengkap ini juga
        // mencegah salah tandai pada lembur lintas tengah malam (mis. pulang 00:35 setelah lembur selesai 00:30).
        $jamSelesaiLembur = $this->jamSelesaiLemburDisetujuiUntuk($presensi);
        if ($jamSelesaiLembur !== null) {
            return $presensi->jam_pulang->lessThan($jamSelesaiLembur);
        }

        // Tanpa lembur: membandingkan dengan jam pulang shift seperti sebelumnya.
        $jamPulangShift = $presensi->shift->jam_pulang ?? null;

        return $jamPulangShift !== null
            && $presensi->jam_pulang->format('H:i:s') < Carbon::parse($jamPulangShift)->format('H:i:s');
    }

    // Mengambil jam selesai Lembur yang sudah Disetujui untuk tanggal presensi ini, dalam bentuk Carbon lengkap
    // dengan tanggal (bukan hanya jam), agar bisa langsung dibandingkan dengan jamPulangTarget pada
    // statusTampilan() maupun dipakai PresensiController untuk menyesuaikan target jam pulang saat menyusun
    // kalimat Keterangan Presensi (public, bukan lagi private, agar bisa dipakai lintas kelas). Menangani lembur
    // lintas tengah malam dengan menggeser jam selesai ke hari berikutnya apabila lebih kecil atau sama dengan
    // jam mulai lembur.
    public function jamSelesaiLemburDisetujuiUntuk(Presensi $presensi): ?Carbon
    {
        $izin = $this->lemburDisetujuiUntuk((int) $presensi->id_karyawan, $presensi->tanggal->toDateString());

        // Memastikan ada pengajuan lembur disetujui dengan jam selesai terisi sebelum dihitung.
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

    // Cache pengajuan Lembur yang sudah Disetujui, per karyawan (id_karyawan => [tanggal "Y-m-d" => Izin]). Pengajuan lembur satu
    // karyawan dimuat SEKALI lalu dipakai untuk seluruh baris presensinya, sehingga menghitung status ratusan baris (Riwayat Presensi,
    // Dashboard, Rekap) tidak lagi melakukan satu query lembur per baris (N+1) - lihat statusTampilan()/pulangAwal().
    private array $cacheLembur = [];

    // Penanda kapan/untuk request mana cache di atas dibuat; cache hanya berlaku singkat dan untuk satu request, agar tidak basi.
    private ?int $cacheLemburRequestId = null;

    private float $cacheLemburWaktu = 0.0;

    // Mengosongkan cache lembur (dipanggil setelah pengajuan lembur disetujui/ditolak/diubah pada request yang sama).
    public function lupakanCacheLembur(): void
    {
        $this->cacheLembur = [];
        $this->cacheLemburRequestId = null;
    }

    // Mengambil pengajuan Lembur Disetujui milik satu karyawan pada satu tanggal (atau null), memakai cache per karyawan.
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

    // Menghapus kolom hasil verifikasi wajah dari atribut presensi bila kolomnya belum ada di database (migrasi Face Recognition
    // belum dijalankan), supaya presensi masuk/pulang tetap tersimpan alih-alih gagal dengan error "Unknown column".
    private function saringKolomWajah(array $atribut): array
    {
        $kolom = ['status_wajah_masuk', 'jarak_wajah_masuk', 'status_wajah_pulang', 'jarak_wajah_pulang'];

        if (\App\Support\Skema::punya('presensi', $kolom)) {
            return $atribut;
        }

        return array_diff_key($atribut, array_flip($kolom));
    }

    // Menyimpan data Presensi Masuk karyawan pada waktu saat ini, sekaligus menentukan status Hadir/Terlambat dan menghitung menit keterlambatan berdasarkan toleransi shift.
    // Dibungkus transaksi + row lock (lockForUpdate) agar dua permintaan presensi masuk yang terkirim nyaris
    // bersamaan (mis. double-tap, atau bentrok dengan baris presensi yang sudah lebih dulu ada untuk tanggal ini
    // - misalnya baris 'Alpha' hasil TandaiAlphaOtomatisJob, atau presensi masuk yang sudah tercatat dari request
    // sebelumnya) tidak sama-sama lolos saling menimpa data (foto/lokasi/status) satu sama lain sebelum salah
    // satunya menyimpan. Sebelumnya method ini memakai updateOrCreate() tanpa kunci sama sekali, berbeda dari
    // presensiPulang() yang sudah lebih dulu diperbaiki untuk kasus serupa - perbaikan konsistensi race
    // condition, lihat Temuan W5 laporan pengujian.
    public function presensiMasuk(Karyawan $karyawan, ?string $foto = null, ?float $lat = null, ?float $lon = null, ?string $sumberFoto = null, ?string $hashFoto = null, bool $fotoMirip = false, ?string $statusWajah = null, ?float $jarakWajah = null): Presensi
    {
        $now = Carbon::now();
        $shift = $karyawan->shift;
        $acuan = $this->tanggalAcuan($shift, $now);
        $jadwal = $this->jadwal($shift, $acuan);

        $terlambat = false;
        $menitTerlambat = 0;

        // Menghitung status keterlambatan dan menit terlambat berdasarkan jam masuk target ditambah toleransi
        // shift; dilewati (selalu Hadir, tidak pernah Terlambat) apabila toleransi tidak diisi/diisi 0 -
        // toleransi kosong/0 berarti "fitur pengecekan keterlambatan tidak dipakai sama sekali", bukan
        // "toleransi 0 menit" yang justru membuat siapa pun langsung Terlambat walau telat 1 menit.
        // Konsisten dengan buffer_awal/buffer_akhir=0 yang juga berarti aturannya tidak berlaku, bukan
        // menjadi paling ketat (konfirmasi kondisi presensi pada laporan pengujian). Toleransi kini SELALU
        // berlaku untuk semua shift (tidak lagi bergantung pada toggle batas waktu presensi yang sudah dihapus).
        if (($shift->toleransi ?? 0) > 0) {
            $batasHadir = $jadwal['jam_masuk_target']->copy()->addMinutes($shift->toleransi);
            $terlambat = $now->greaterThan($batasHadir);
            // Menit terlambat dihitung mulai dari BATAS TOLERANSI ($batasHadir), bukan dari jam masuk target
            // shift itu sendiri - toleransi adalah masa tenggang yang tidak dihitung sebagai keterlambatan,
            // jadi begitu batas toleransi terlampaui, hitungan menit terlambat dimulai dari nol lagi di titik
            // itu (bukan sudah membawa menit toleransi di dalamnya).
            // Dibulatkan ke ATAS (bukan default diffInMinutes yang membulatkan ke bawah), dengan minimum 1 menit
            // begitu $terlambat bernilai true - tanpa ini, keterlambatan di bawah satu menit penuh (mis. batas
            // toleransi 08:15:00, masuk 08:15:30) tersimpan sebagai status Terlambat dengan menit_terlambat=0,
            // membuat keterangan otomatis salah menyebut "Masuk tepat waktu" walau statusnya Terlambat
            // (perbaikan bug, konsisten dengan temuan pengujian boundary value).
            $menitTerlambat = $terlambat ? max(1, (int) ceil($batasHadir->diffInSeconds($now) / 60)) : 0;
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($karyawan, $shift, $acuan, $now, $foto, $lat, $lon, $sumberFoto, $hashFoto, $fotoMirip, $statusWajah, $jarakWajah, $terlambat, $menitTerlambat, $jadwal) {
            // Mengunci baris presensi hari ini (jika ada) selama transaksi berlangsung, sehingga request lain yang bersamaan harus menunggu.
            $presensi = Presensi::where('id_karyawan', $karyawan->id_karyawan)
                ->whereDate('tanggal', $acuan->toDateString())
                ->lockForUpdate()
                ->first();

            // Re-cek di dalam kunci: bila baris ini sudah memiliki jam_masuk (baik dari request lain yang sama-sama
            // bersamaan lolos gating di controller, maupun dari presensi masuk yang memang sudah tercatat sebelumnya),
            // batalkan penulisan ulang agar data (foto/lokasi/status/menit terlambat) milik penyimpanan pertama tidak tertimpa.
            if ($presensi && $presensi->jam_masuk !== null) {
                return $presensi;
            }

            $atribut = [
                'id_shift' => $shift->id_shift,
                'jam_masuk' => $now,
                'status' => $terlambat ? 'Terlambat' : 'Hadir',
                'menit_terlambat' => $menitTerlambat,
                'foto_masuk' => $foto,
                // Menandai asal foto ('kamera' hasil getUserMedia() live, atau 'galeri' hasil pilih file) -
                // tidak mencegah penyalahgunaan foto galeri, tapi memberi jejak untuk ditinjau admin di
                // Riwayat Presensi (lihat catatan Temuan #8 pada laporan pengujian).
                'sumber_foto_masuk' => $sumberFoto,
                // pHash & penanda kemiripan (khusus foto dari galeri) - lihat App\Support\ImageHash dan
                // PresensiController::hitungKemiripanFoto().
                'phash_foto_masuk' => $hashFoto,
                'foto_masuk_mirip_sebelumnya' => $fotoMirip,
                // Hasil verifikasi wajah (Face Recognition) foto masuk; null bila tidak ada foto - lihat App\Support\FaceRecognition.
                'status_wajah_masuk' => $statusWajah,
                'jarak_wajah_masuk' => $jarakWajah,
                'latitude_masuk' => $lat,
                'longitude_masuk' => $lon,
                // Menyimpan salinan jadwal jam masuk/pulang target shift pada saat presensi terjadi, agar keterangan otomatis pada riwayat lama tidak berubah bila jadwal shift diubah admin di kemudian hari.
                'jadwal_masuk' => $jadwal['jam_masuk_target'],
                'jadwal_pulang' => $jadwal['jam_pulang_target'],
            ];

            // Memperbarui baris presensi yang sudah ada (mis. baris 'Alpha' yang sudah lebih dulu tercatat untuk tanggal ini).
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
    // Dibungkus transaksi + row lock (lockForUpdate) agar dua permintaan presensi pulang yang terkirim nyaris bersamaan tidak sama-sama lolos
    // pengecekan "belum pulang" sebelum salah satunya menyimpan (perbaikan race condition, lihat temuan B9 pada laporan pengujian).
    public function presensiPulang(Karyawan $karyawan, ?string $foto = null, ?float $lat = null, ?float $lon = null, ?string $sumberFoto = null, ?string $hashFoto = null, bool $fotoMirip = false, ?string $statusWajah = null, ?float $jarakWajah = null): Presensi
    {
        $now = Carbon::now();
        $shift = $karyawan->shift;
        $acuan = $this->tanggalAcuan($shift, $now);

        // Menentukan tanggal baris presensi yang akan diperbarui: tanggal acuan sekarang, KECUALI shift-day
        // kemarin masih berlaku karena lembur lintas tengah malamnya belum berakhir (lihat
        // presensiKemarinYangMasihLembur()/presensiHariIni()) - tanpa ini, presensi pulang yang terjadi setelah
        // tengah malam akan salah membuat baris BARU untuk tanggal hari ini alih-alih memperbarui baris shift
        // kemarin yang sebenarnya masih berjalan (perbaikan bug, konsisten dengan T-01 pada laporan pengujian).
        $presensiKemarin = $this->presensiKemarinYangMasihLembur($karyawan, $acuan);
        $acuan = $presensiKemarin?->tanggal ?? $acuan;

        return \Illuminate\Support\Facades\DB::transaction(function () use ($karyawan, $shift, $acuan, $now, $foto, $lat, $lon, $sumberFoto, $hashFoto, $fotoMirip, $statusWajah, $jarakWajah) {
            // Mengunci baris presensi hari ini (jika ada) selama transaksi berlangsung, sehingga request lain yang bersamaan harus menunggu.
            $presensi = Presensi::where('id_karyawan', $karyawan->id_karyawan)
                ->whereDate('tanggal', $acuan->toDateString())
                ->lockForUpdate()
                ->first();

            // Memperbarui baris presensi yang sudah ada dengan jam pulang, foto, dan koordinat lokasi.
            if ($presensi) {
                // Re-cek di dalam kunci: bila request lain yang berjalan bersamaan sudah lebih dulu menyimpan jam_pulang,
                // batalkan penulisan ulang agar data (foto/lokasi) milik penyimpanan pertama tidak tertimpa.
                if ($presensi->jam_pulang !== null) {
                    return $presensi;
                }

                $presensi->update($this->saringKolomWajah([
                    'jam_pulang' => $now,
                    'foto_pulang' => $foto,
                    'sumber_foto_pulang' => $sumberFoto,
                    'phash_foto_pulang' => $hashFoto,
                    'foto_pulang_mirip_sebelumnya' => $fotoMirip,
                    // Hasil verifikasi wajah (Face Recognition) foto pulang; null bila tidak ada foto - lihat App\Support\FaceRecognition.
                    'status_wajah_pulang' => $statusWajah,
                    'jarak_wajah_pulang' => $jarakWajah,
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
                // Hasil verifikasi wajah (Face Recognition) foto pulang; null bila tidak ada foto - lihat App\Support\FaceRecognition.
                'status_wajah_pulang' => $statusWajah,
                'jarak_wajah_pulang' => $jarakWajah,
                'latitude_pulang' => $lat,
                'longitude_pulang' => $lon,
            ]));
        });
    }

    // Menjalankan proses penandaan Alpha otomatis untuk karyawan aktif yang tidak presensi masuk, mencakup satu tanggal tunggal atau rentang beberapa hari ke belakang termasuk hari ini.
    // $jumlahHari default dinaikkan dari 3 menjadi 14 sebagai jaring pengaman tambahan: nilai ini HANYA relevan
    // ketika scheduler (cron) TIDAK berjalan sama sekali (mis. hosting tanpa cron terkonfigurasi) sehingga
    // satu-satunya jalur yang tersisa adalah middleware TandaiAlphaOtomatis (dipicu oleh aktivitas login), atau
    // ketika command dijalankan manual tanpa opsi --hari. Selama scheduler hourly berjalan normal, jendela 3
    // hari sebelumnya sudah lebih dari cukup (tumpang tindih ~72x per hari); 14 hari dipilih agar tetap
    // menutup celah realistis seperti cron yang sempat berhenti selama akhir pekan panjang/hari libur beruntun
    // tanpa ada admin/karyawan yang login sama sekali, dengan biaya tambahan yang masih murah (hanya menambah
    // jumlah hari yang diperiksa per karyawan aktif, bukan query yang berat) - perbaikan bug, konsisten dengan
    // temuan pengujian mengenai jendela penandaan Alpha otomatis yang terlalu sempit.
    public function tandaiAlphaOtomatis(int $jumlahHari = 14, ?Carbon $tanggalTunggal = null): int
    {
        // Menentukan daftar tanggal yang akan diperiksa: satu tanggal tunggal jika diisi, atau rentang beberapa hari ke belakang dari hari ini.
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
        // Memproses penandaan Alpha untuk setiap tanggal dalam daftar tanggal yang telah ditentukan.
        foreach ($daftarTanggal as $tanggal) {
            $totalDitandai += $this->tandaiAlphaTanggal($tanggal, $karyawanAktif);
        }

        return $totalDitandai;
    }

    // Memproses penandaan Alpha untuk satu tanggal shift terhadap seluruh karyawan aktif yang tanggal masuknya sudah lewat/sama dengan tanggal ini, mengembalikan jumlah karyawan yang baru ditandai pada tanggal tsb.
    //
    // Baris 'Alpha' di sini kini dibuat sejak jam masuk shift terlewati (BUKAN menunggu shift berakhir),
    // supaya karyawan yang belum presensi masuk tetap langsung tercatat di Riwayat Presensi sebagai "sedang
    // berlangsung" berstatus Tidak Presensi - lihat PresensiService::statusTampilan() yang secara otomatis
    // menampilkan baris ini sebagai "sedang berlangsung" selama jam pulang target belum lewat, lalu beralih
    // sendiri menjadi status final begitu shift benar-benar berakhir, TANPA perlu proses terpisah untuk
    // "menaikkan level" baris ini dari sedang berlangsung ke final.
    private function tandaiAlphaTanggal(Carbon $tanggal, \Illuminate\Support\Collection $karyawanAktif): int
    {
        $ditandai = 0;

        // Mengambil SEKALI id karyawan yang sudah punya baris presensi pada tanggal ini (dari sumber mana pun), sebagai pengganti
        // query exists() untuk setiap pasangan karyawan-hari - sebelumnya N karyawan x 14 hari = ratusan query setiap kali penanda berjalan.
        $sudahPunyaBaris = Presensi::whereDate('tanggal', $tanggal->toDateString())
            ->pluck('id_karyawan')
            ->flip();

        foreach ($karyawanAktif as $karyawan) {
            // Melewati karyawan yang tanggal presensi yang diperiksa masih sebelum tanggal masuknya, karena riwayat presensi baru berjalan sejak tanggal masuk karyawan.
            if ($karyawan->tanggal_masuk && $tanggal->lt($karyawan->tanggal_masuk)) {
                continue;
            }

            $jadwal = $this->jadwal($karyawan->shift, $tanggal->copy()->startOfDay());

            // Memastikan jam masuk shift sudah terlewati sebelum menandai baris "sedang berlangsung, Tidak
            // Presensi" ini - begitu jam masuk shift tiba tanpa karyawan presensi masuk, baris ini langsung
            // tercatat (tidak lagi menunggu sampai jam pulang target/shift berakhir seperti sebelumnya).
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

            // Memastikan tanggal ini bukan Hari Libur yang berlaku untuk karyawan, baik pola Tanggal Tertentu maupun Hari Mingguan.
            $daftarLibur = HariLibur::daftarUntuk($karyawan);
            if (HariLibur::cocokDenganTanggal($tanggal, $daftarLibur)) {
                continue;
            }

            // Menyimpan baris Presensi baru berstatus 'Alpha' untuk karyawan yang tidak presensi pada tanggal
            // ini. Kolom 'keterangan' SENGAJA dibiarkan kosong (bukan diisi teks statis) - PresensiController
            // menghitung kalimat keterangan secara otomatis dan berbeda tergantung kondisi baris ini (mis.
            // "Tidak presensi masuk." selagi sedang berlangsung, atau "Tidak presensi." / "Terlambat X menit,
            // Tidak presensi pulang." dst begitu final), konsisten dengan tabel kondisi Riwayat Presensi;
            // kolom ini baru terisi apabila admin melakukan Koreksi Presensi manual.
            try {
                Presensi::create([
                    'id_karyawan' => $karyawan->id_karyawan,
                    'id_shift' => $karyawan->id_shift,
                    'tanggal' => $tanggal->toDateString(),
                    'status' => 'Alpha',
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                // Karyawan baru saja presensi (request lain menyisipkan baris setelah pengecekan di atas): tidak perlu ditandai.
                continue;
            }

            $ditandai++;
        }

        return $ditandai;
    }
}