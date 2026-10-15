{{-- Menampilkan halaman Presensi untuk karyawan yang berisi jam saat ini, status presensi hari ini, tombol presensi masuk/pulang, dan informasi shift kerja. --}}
@extends('layouts.app')
@section('title', 'Presensi')

@section('content')
{{-- Menampilkan judul halaman Presensi beserta subjudul petunjuk penggunaan. --}}
<x-page-header title="Presensi" subtitle="Lakukan presensi masuk dan pulang di sini" />

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    {{-- Menampilkan card utama presensi harian beserta jam berjalan yang diperbarui otomatis di sisi klien (liveClock). --}}
    <div class="lg:col-span-2 bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-4 sm:p-6" x-data="liveClock()">
        <div class="flex items-center justify-between mb-5 sm:mb-6">
            <div>
                <p class="text-caption text-on-surface-variant">Waktu Saat Ini</p>
                <p class="text-2xl sm:text-3xl font-bold" x-text="now"></p>
            </div>
            {{-- Menampilkan status presensi hari ini berdasarkan $statusTampilan agar konsisten dengan halaman Riwayat Presensi dan Rekap Bulanan. --}}
            <div class="text-right">
                <p class="text-caption text-on-surface-variant">Status Hari Ini</p>
                <div class="mt-1"><x-status-presensi :status="$statusTampilan ?? 'Belum Presensi'" /></div>
                {{-- Menampilkan badge tambahan "Sebagian Hari" berdampingan dengan status utama ketika ada ajuan Izin/Sakit berdurasi jam yang sudah disetujui untuk hari ini. --}}
                @if($izinJamHariIni)
                    <div class="mt-1"><x-status-presensi :status="$izinJamHariIni->jenis . ' Sebagian Hari'" /></div>
                @endif
            </div>
        </div>

        {{-- Menampilkan jam masuk dan jam pulang presensi hari ini, dengan tanda "--:--" ketika belum tercatat. --}}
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

        {{-- Menampilkan pesan atau form presensi berdasarkan kondisi saat ini, dengan urutan pengecekan: sudah pulang, dapat presensi pulang, sudah masuk, status sudah ditentukan, hari libur/izin, dapat presensi masuk, shift sudah lewat, dan shift belum dimulai. --}}
        @if($sudahPulang)
            <div class="text-center py-4 bg-success-container/40 rounded-xl text-success font-semibold">
                Presensi hari ini sudah lengkap. Sampai jumpa besok!
            </div>
        @elseif($bisaPulang)
            {{-- Menampilkan peringatan ketika karyawan belum tercatat presensi masuk, tetapi tetap dapat melakukan presensi pulang. --}}
            @unless($sudahMasuk)
                <div class="text-center py-2.5 mb-3 bg-warning-container/40 rounded-xl text-warning text-body-md">
                    Anda belum tercatat presensi masuk hari ini. Anda tetap bisa presensi pulang, tapi ini akan tercatat dan sebaiknya dikonfirmasi ke admin.
                </div>
            @endunless
            {{-- Menampilkan informasi bahwa ajuan Izin/Sakit berdurasi jam sudah disetujui sehingga presensi pulang dapat dilakukan sekarang. --}}
            @if($sedangDalamIzinJam)
                <div class="text-center py-2.5 mb-3 bg-primary/10 rounded-xl text-primary text-body-md">
                    Pengajuan Izin/Sakit (beberapa jam) Anda hari ini sudah disetujui, jadi presensi pulang sudah bisa dilakukan sekarang.
                </div>
            @endif
            {{-- Menampilkan informasi bahwa ajuan lembur sudah disetujui sehingga presensi pulang mengikuti jadwal akhir lembur. --}}
            @if($sedangDalamLembur)
                <div class="text-center py-2.5 mb-3 bg-primary/10 rounded-xl text-primary text-body-md">
                    Pengajuan Lembur Anda hari ini sudah disetujui, presensi pulang mengikuti jadwal akhir lembur Anda.
                </div>
            @endif
            {{-- Menampilkan form presensi pulang dari partial form-presensi dengan tujuan route presensi.pulang. --}}
            @include('presensi.partials.form-presensi', ['aksi' => route('presensi.pulang'), 'label' => 'Presensi Pulang', 'ikon' => 'logout', 'tombolKelas' => 'bg-primary-container text-on-primary-container'])
        @elseif($sudahMasuk)
            {{-- Menampilkan pesan penantian tombol Presensi Pulang sesuai acuan waktunya: jam mulai ajuan sakit/izin yang disetujui, jam selesai lembur yang disetujui, atau jam pulang shift sebagai kondisi default. --}}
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
            {{-- Menampilkan pesan ketika status presensi hari ini sudah ditentukan sehingga tombol Presensi Masuk tidak tersedia. --}}
            <div class="text-center py-4 bg-tertiary-container/40 rounded-xl text-on-tertiary-container text-body-md">
                Status Anda hari ini sudah tercatat sebagai <strong>{{ $presensi->status }}</strong>, jadi tombol Presensi Masuk tidak tersedia. Hubungi admin jika ini tidak sesuai.
            </div>
        @elseif($sedangLiburAtauIzin)
            {{-- Menampilkan pesan hari libur atau izin yang sedang berlaku dari variabel $pesanLiburAtauIzin. --}}
            <div class="text-center py-4 bg-tertiary-container/40 rounded-xl text-on-tertiary-container text-body-md">
                {{ $pesanLiburAtauIzin }}
            </div>
        @elseif($bisaMasuk)
            {{-- Menampilkan form presensi masuk dari partial form-presensi dengan tujuan route presensi.masuk ketika karyawan sudah dapat presensi masuk. --}}
            @include('presensi.partials.form-presensi', ['aksi' => route('presensi.masuk'), 'label' => 'Presensi Masuk', 'ikon' => 'login', 'tombolKelas' => 'bg-primary text-on-primary'])
        @elseif($shiftSudahLewat)
            {{-- Menampilkan pesan error ketika jam shift hari ini sudah lewat sehingga tombol Presensi Masuk tidak tersedia lagi. --}}
            <div class="text-center py-4 bg-error-container/40 rounded-xl text-error text-body-md">
                Jam shift Anda hari ini sudah lewat ({{ \Illuminate\Support\Carbon::parse($karyawan->shift->jam_pulang)->format('H:i') }} WIB), tombol Presensi Masuk tidak tersedia lagi. Hubungi admin jika Anda sebenarnya masuk kerja hari ini.
            </div>
        @else
            <div class="text-center py-4 bg-surface-container-low rounded-xl text-on-surface-variant text-body-md">
                {{-- Menampilkan pesan penantian ketika shift belum dimulai, dengan waktu munculnya tombol Presensi Masuk menyesuaikan buffer awal dan jam masuk shift. --}}
                @if($karyawan->shift->buffer_awal > 0)
                    Tombol Presensi Masuk akan muncul {{ $karyawan->shift->buffer_awal }} menit sebelum jam masuk shift Anda ({{ \Illuminate\Support\Carbon::parse($karyawan->shift->jam_masuk)->format('H:i') }} WIB).
                @else
                    Tombol Presensi Masuk akan muncul di jam masuk shift Anda ({{ \Illuminate\Support\Carbon::parse($karyawan->shift->jam_masuk)->format('H:i') }} WIB).
                @endif
            </div>
        @endif
    </div>

    {{-- Menampilkan informasi jadwal shift kerja karyawan yang sedang login, meliputi nama shift, jam masuk, jam pulang, dan toleransi keterlambatan. --}}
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