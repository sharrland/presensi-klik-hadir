{{-- Menampilkan halaman presensi harian karyawan: jam saat ini, status presensi, dan tombol presensi masuk/pulang. --}}
@extends('layouts.app')
@section('title', 'Presensi')

@section('content')
<x-page-header title="Presensi" subtitle="Lakukan presensi masuk dan pulang di sini" />

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-4 sm:p-6" x-data="liveClock()">
        <div class="flex items-center justify-between mb-5 sm:mb-6">
            <div>
                <p class="text-caption text-on-surface-variant">Waktu Saat Ini</p>
                <p class="text-2xl sm:text-3xl font-bold" x-text="now"></p>
            </div>
            <div class="text-right">
                <p class="text-caption text-on-surface-variant">Status Hari Ini</p>
                {{-- Menampilkan status berdasarkan statusTampilan agar konsisten dengan Riwayat Presensi dan Rekap Bulanan. --}}
                <div class="mt-1"><x-status-presensi :status="$statusTampilan ?? 'Belum Presensi'" /></div>
                {{-- Menampilkan badge kedua "Sebagian Hari" berdampingan (bukan menggantikan) badge status di atas,
                     apabila ada ajuan Izin/Sakit durasi "Jam" yang disetujui untuk hari ini - konsisten dengan
                     halaman Riwayat/Detail Presensi. --}}
                @if($izinJamHariIni)
                    <div class="mt-1"><x-status-presensi :status="$izinJamHariIni->jenis . ' Sebagian Hari'" /></div>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:gap-4 mb-5 sm:mb-6">
            <div class="bg-surface-container-low rounded-xl p-3.5 sm:p-4">
                <p class="text-caption text-on-surface-variant">Jam Masuk</p>
                <p class="text-lg sm:text-xl font-bold mt-1">{{ $presensi?->jam_masuk?->format('H:i') ?? '--:--' }}</p>
            </div>
            <div class="bg-surface-container-low rounded-xl p-3.5 sm:p-4">
                <p class="text-caption text-on-surface-variant">Jam Pulang</p>
                <p class="text-lg sm:text-xl font-bold mt-1">{{ $presensi?->jam_pulang?->format('H:i') ?? '--:--' }}</p>
            </div>
        </div>

        {{-- Menampilkan tombol/pesan aksi presensi berdasarkan kondisi saat ini (sudah pulang, sudah masuk,
             belum masuk, izin, hari libur, shift belum/sudah lewat, dsb). --}}
        @if($sudahPulang)
            <div class="text-center py-4 bg-success-container/40 rounded-xl text-success font-semibold">
                Presensi hari ini sudah lengkap. Sampai jumpa besok!
            </div>
        @elseif($bisaPulang)
            @unless($sudahMasuk)
                <div class="text-center py-2.5 mb-3 bg-warning-container/40 rounded-xl text-warning text-body-md">
                    Anda belum tercatat presensi masuk hari ini. Anda tetap bisa presensi pulang, tapi ini akan tercatat dan sebaiknya dikonfirmasi ke admin.
                </div>
            @endunless
            @if($sedangDalamIzinJam)
                <div class="text-center py-2.5 mb-3 bg-primary/10 rounded-xl text-primary text-body-md">
                    Pengajuan Izin/Sakit (beberapa jam) Anda hari ini sudah disetujui, jadi presensi pulang sudah bisa dilakukan sekarang.
                </div>
            @endif
            @if($sedangDalamLembur)
                <div class="text-center py-2.5 mb-3 bg-primary/10 rounded-xl text-primary text-body-md">
                    Pengajuan Lembur Anda hari ini sudah disetujui, presensi pulang mengikuti jadwal akhir lembur Anda.
                </div>
            @endif
            @include('presensi.partials.form-presensi', ['aksi' => route('presensi.pulang'), 'label' => 'Presensi Pulang', 'ikon' => 'logout', 'tombolKelas' => 'bg-primary-container text-on-primary-container'])
        @elseif($sudahMasuk)
            {{-- Menyesuaikan pesan penantian tombol Presensi Pulang: mengikuti jam selesai lembur atau jam selesai
                 ajuan sakit/izin (bila salah satunya disetujui dan berlaku hari ini), atau jam pulang shift biasa
                 sebagai kondisi default. --}}
            @if($izinJamSampaiAkhirShiftDisetujui && $izinJamSampaiAkhirShiftDisetujui->jam_mulai)
                <div class="text-center py-4 bg-surface-container-low rounded-xl text-on-surface-variant text-body-md">
                    @if($shiftEfektif->buffer_akhir > 0)
                        Ajuan sakit/izin telah disetujui. Tombol Presensi Pulang akan muncul {{ $shiftEfektif->buffer_akhir }} menit sebelum jam mulai ajuan Anda ({{ \Illuminate\Support\Carbon::parse($izinJamSampaiAkhirShiftDisetujui->jam_mulai)->format('H:i') }} WIB).
                    @else
                        Ajuan sakit/izin telah disetujui. Tombol Presensi Pulang akan muncul di jam mulai ajuan Anda ({{ \Illuminate\Support\Carbon::parse($izinJamSampaiAkhirShiftDisetujui->jam_mulai)->format('H:i') }} WIB).
                    @endif
                </div>
            @elseif($lemburDisetujuiHariIni && $lemburDisetujuiHariIni->jam_selesai)
                <div class="text-center py-4 bg-surface-container-low rounded-xl text-on-surface-variant text-body-md">
                    @if($shiftEfektif->buffer_akhir > 0)
                        Anda menyetujui lembur. Tombol Presensi Pulang akan muncul {{ $shiftEfektif->buffer_akhir }} menit sebelum jam selesai lembur Anda ({{ \Illuminate\Support\Carbon::parse($lemburDisetujuiHariIni->jam_selesai)->format('H:i') }} WIB).
                    @else
                        Anda menyetujui lembur. Tombol Presensi Pulang akan muncul di jam selesai lembur Anda ({{ \Illuminate\Support\Carbon::parse($lemburDisetujuiHariIni->jam_selesai)->format('H:i') }} WIB).
                    @endif
                </div>
            @else
                <div class="text-center py-4 bg-surface-container-low rounded-xl text-on-surface-variant text-body-md">
                    @if($shiftEfektif->buffer_akhir > 0)
                        Tombol Presensi Pulang akan muncul {{ $shiftEfektif->buffer_akhir }} menit sebelum jam pulang shift Anda ({{ \Illuminate\Support\Carbon::parse($shiftEfektif->jam_pulang)->format('H:i') }} WIB).
                    @else
                        Tombol Presensi Pulang akan muncul di jam pulang shift Anda ({{ \Illuminate\Support\Carbon::parse($shiftEfektif->jam_pulang)->format('H:i') }} WIB).
                    @endif
                </div>
            @endif
        @elseif($statusSudahDitentukan)
            <div class="text-center py-4 bg-tertiary-container/40 rounded-xl text-on-tertiary-container text-body-md">
                Status Anda hari ini sudah tercatat sebagai <strong>{{ $presensi->status }}</strong>, jadi tombol Presensi Masuk tidak tersedia. Hubungi admin jika ini tidak sesuai.
            </div>
        @elseif($sedangLiburAtauIzin)
            <div class="text-center py-4 bg-tertiary-container/40 rounded-xl text-on-tertiary-container text-body-md">
                {{ $pesanLiburAtauIzin }}
            </div>
        @elseif($bisaMasuk)
            @include('presensi.partials.form-presensi', ['aksi' => route('presensi.masuk'), 'label' => 'Presensi Masuk', 'ikon' => 'login', 'tombolKelas' => 'bg-primary text-on-primary'])
        @elseif($shiftSudahLewat)
            <div class="text-center py-4 bg-error-container/40 rounded-xl text-error text-body-md">
                Jam shift Anda hari ini sudah lewat ({{ \Illuminate\Support\Carbon::parse($karyawan->shift->jam_pulang)->format('H:i') }} WIB), tombol Presensi Masuk tidak tersedia lagi. Hubungi admin jika Anda sebenarnya masuk kerja hari ini.
            </div>
        @else
            <div class="text-center py-4 bg-surface-container-low rounded-xl text-on-surface-variant text-body-md">
                @if($karyawan->shift->buffer_awal > 0)
                    Tombol Presensi Masuk akan muncul {{ $karyawan->shift->buffer_awal }} menit sebelum jam masuk shift Anda ({{ \Illuminate\Support\Carbon::parse($karyawan->shift->jam_masuk)->format('H:i') }} WIB).
                @else
                    Tombol Presensi Masuk akan muncul di jam masuk shift Anda ({{ \Illuminate\Support\Carbon::parse($karyawan->shift->jam_masuk)->format('H:i') }} WIB).
                @endif
            </div>
        @endif
    </div>

    {{-- Menampilkan informasi jadwal shift kerja karyawan yang sedang login. --}}
    <div class="space-y-4">
        <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-4 sm:p-6">
            <p class="font-semibold mb-4">Shift Kerja</p>
            <div class="space-y-3 text-body-md">
                <div class="flex justify-between"><span class="text-on-surface-variant">Nama Shift</span><span class="font-semibold">{{ $karyawan->shift->nama_shift }}</span></div>
                <div class="flex justify-between"><span class="text-on-surface-variant">Jam Masuk (WIB)</span><span class="font-semibold">{{ \Illuminate\Support\Carbon::parse($karyawan->shift->jam_masuk)->format('H:i') }}</span></div>
                <div class="flex justify-between"><span class="text-on-surface-variant">Jam Pulang (WIB)</span><span class="font-semibold">{{ \Illuminate\Support\Carbon::parse($karyawan->shift->jam_pulang)->format('H:i') }}</span></div>
                <div class="flex justify-between"><span class="text-on-surface-variant">Toleransi Keterlambatan</span><span class="font-semibold">{{ $karyawan->shift->toleransi ?? 0 }} menit</span></div>
            </div>
        </div>
    </div>
</div>
@endsection