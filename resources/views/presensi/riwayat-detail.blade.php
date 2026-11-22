{{-- Menampilkan halaman detail riwayat presensi untuk satu tanggal karyawan, berupa detail presensi (Hadir/Terlambat/Alpha) atau detail Izin/Sakit/Cuti yang sudah disetujui. --}}
@extends('layouts.app')
@section('title', 'Detail Presensi')

@section('content')
{{-- Menampilkan judul halaman dan breadcrumb navigasi Presensi > Riwayat Presensi > Detail. --}}
<x-page-header title="Detail Presensi" subtitle="Rincian data presensi karyawan"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Riwayat Presensi', 'url' => route('presensi.riwayat')], ['label' => 'Detail']]">
    {{-- Menampilkan tombol Koreksi Presensi khusus role admin dan hanya untuk data selain izin. --}}
    @if($role === 'admin' && !$isIzin)
        <x-slot:action>
            <a href="{{ route('presensi.riwayat.edit', $presensi) }}" class="bg-primary-container text-on-primary-container font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
                <span class="material-symbols-outlined text-[18px]">edit</span> Koreksi Presensi
            </a>
        </x-slot:action>
    @endif
</x-page-header>

{{-- Menampilkan card rincian data presensi. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-6 sm:p-8">

    @if($isIzin)
        {{-- Menampilkan detail presensi untuk kasus Izin/Sakit/Cuti yang sudah disetujui. --}}

        {{-- Menampilkan informasi karyawan: Nama, Jabatan, dan Shift beserta jam shift. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Nama</p>
                <p class="text-body-md font-semibold">{{ $presensi->karyawan->user->nama ?? 'Karyawan Dihapus' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jabatan</p>
                <p class="text-body-md font-semibold">{{ $presensi->karyawan->jabatan->nama_jabatan ?? '-' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Shift</p>
                <p class="text-body-md font-semibold">
                    {{ $presensi->shift->nama_shift ?? '-' }}
                    @if($presensi->shift)
                        ({{ \Illuminate\Support\Carbon::parse($presensi->shift->jam_masuk)->format('H:i') }} - {{ \Illuminate\Support\Carbon::parse($presensi->shift->jam_pulang)->format('H:i') }})
                    @endif
                </p>
            </div>
        </div>

        {{-- Menampilkan informasi izin: Jenis Izin, Tanggal Ajuan, dan Email karyawan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jenis Izin</p>
                <x-status-presensi :status="$jenisIzinTampilan" />
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Tanggal Ajuan</p>
                <p class="text-body-md font-semibold">
                    {{-- Menampilkan rentang tanggal ajuan izin; bila data ajuan tidak ditemukan, menampilkan tanggal presensi. --}}
                    @if($izinTerkait)
                        {{ $izinTerkait->tanggal_mulai->translatedFormat('d M Y') }} &ndash; {{ $izinTerkait->tanggal_selesai->translatedFormat('d M Y') }}
                    @else
                        {{ $presensi->tanggal->translatedFormat('d F Y') }}
                    @endif
                </p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Email</p>
                <p class="text-body-md font-semibold">{{ $presensi->karyawan->user->email ?? '-' }}</p>
            </div>
        </div>

        {{-- Menampilkan informasi pendukung izin: Alasan dan Bukti (foto/file) melalui partial izin.partials.daftar-bukti. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Alasan</p>
                <p class="text-body-md font-semibold">{{ $izinTerkait->alasan ?? '-' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Bukti (Foto)</p>
                @include('izin.partials.daftar-bukti', ['izin' => $izinTerkait])
            </div>
            <div></div>
        </div>

        {{-- Menampilkan informasi tambahan apabila sebagian tanggal ajuan izin/sakit/cuti bertepatan dengan Hari Libur yang ditambahkan setelah ajuan disetujui ("Libur Mendadak"). --}}
        @if($infoLiburMendadak)
            <div class="mb-6 pb-6 border-b border-outline-variant/20">
                <div class="flex items-start gap-3 bg-tertiary-container/40 text-on-tertiary-container rounded-xl p-4">
                    <span class="material-symbols-outlined text-xl shrink-0">info</span>
                    <div>
                        <p class="text-body-md font-semibold mb-1">Informasi</p>
                        @foreach($infoLiburMendadak['pesan'] as $pesan)
                            <p class="text-body-md">{{ $pesan }}</p>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

    @else
        {{-- Menampilkan detail presensi untuk kasus Hadir/Terlambat/Alpha (tidak presensi). --}}

        {{-- Menampilkan informasi karyawan: Nama, Jabatan, dan Email. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Nama</p>
                <p class="text-body-md font-semibold">{{ $presensi->karyawan->user->nama ?? 'Karyawan Dihapus' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jabatan</p>
                <p class="text-body-md font-semibold">{{ $presensi->karyawan->jabatan->nama_jabatan ?? '-' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Email</p>
                <p class="text-body-md font-semibold">{{ $presensi->karyawan->user->email ?? '-' }}</p>
            </div>
        </div>

        {{-- Menampilkan informasi jadwal kerja: Tanggal Presensi, Nama Shift, dan Jam Shift. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Tanggal Presensi</p>
                <p class="text-body-md font-semibold">{{ $presensi->tanggal->translatedFormat('d F Y') }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Nama Shift</p>
                <p class="text-body-md font-semibold">{{ $presensi->shift->nama_shift ?? '-' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jam Shift</p>
                <p class="text-body-md font-semibold">
                    @if($presensi->shift)
                        {{ \Illuminate\Support\Carbon::parse($presensi->shift->jam_masuk)->format('H:i') }} - {{ \Illuminate\Support\Carbon::parse($presensi->shift->jam_pulang)->format('H:i') }}
                    @else
                        -
                    @endif
                </p>
            </div>
        </div>

        {{-- Menampilkan data presensi masuk: Jam Masuk, Foto Presensi Masuk beserta pratinjau ukuran penuh, dan Lokasi GPS Presensi Masuk. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jam Masuk</p>
                <p class="text-body-md font-semibold">{{ $presensi->jam_masuk?->format('H:i:s') ?? '-' }} {{ $presensi->jam_masuk ? 'WIB' : '' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-2">Foto Presensi Masuk</p>
                {{-- Menampilkan foto presensi masuk (dapat diklik untuk pratinjau) atau kotak abu-abu "Sudah diarsipkan" bila berkasnya sudah dihapus sesuai masa simpan, dengan badge status tersusun vertikal di sampingnya. --}}
                <div class="flex flex-wrap items-start gap-3">
                    @if($presensi->foto_masuk)
                        <div x-data="{ previewFotoMasuk: false }">
                            <button type="button" @click="previewFotoMasuk = true" title="Lihat foto ukuran penuh" class="block">
                                <img src="{{ route('presensi.foto', [$presensi, 'masuk']) }}" alt="Foto Presensi Masuk" class="w-32 h-32 object-cover rounded-xl border border-outline-variant/30 hover:opacity-90 transition-opacity">
                            </button>
                            {{-- Menampilkan modal pratinjau foto presensi masuk ukuran penuh yang dapat ditutup melalui tombol Tutup, klik di luar modal, atau tombol Escape. --}}
                            <div x-show="previewFotoMasuk" x-cloak @keydown.escape.window="previewFotoMasuk = false" @click.self="previewFotoMasuk = false"
                                class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
                                <div class="bg-surface-container-lowest rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-auto p-4 relative">
                                    <div class="flex items-center justify-between gap-4 mb-3">
                                        <p class="text-body-md font-semibold">Foto Presensi Masuk</p>
                                        <button type="button" @click="previewFotoMasuk = false" title="Tutup"
                                            class="shrink-0 w-9 h-9 rounded-full bg-surface-container hover:bg-surface-container-high flex items-center justify-center">
                                            <span class="material-symbols-outlined">close</span>
                                        </button>
                                    </div>
                                    <img src="{{ route('presensi.foto', [$presensi, 'masuk']) }}" alt="Foto Presensi Masuk" class="w-full h-auto rounded-xl">
                                </div>
                            </div>
                        </div>
                    @elseif($presensi->foto_masuk_diarsipkan_pada)
                        {{-- Menampilkan kotak abu-abu pengganti foto yang sudah diarsipkan beserta tanggal arsipnya. --}}
                        <x-foto-arsip :tanggal="$presensi->foto_masuk_diarsipkan_pada" />
                    @else
                        {{-- Menampilkan placeholder ketika foto presensi masuk memang tidak tersedia. --}}
                        <div class="w-32 h-32 rounded-xl bg-surface-container-low flex items-center justify-center text-on-surface-variant/40">
                            <span class="material-symbols-outlined text-4xl">image</span>
                        </div>
                    @endif
                    {{-- Menampilkan badge asal foto (Kamera/Galeri), peringatan mirip foto lama, hasil Face Recognition, dan hasil Liveness Detection secara vertikal di samping foto; seluruhnya hanya penanda untuk ditinjau, bukan bukti pasti kecurangan, dan tetap tampil setelah foto diarsipkan. --}}
                    @if($presensi->foto_masuk || $presensi->foto_masuk_diarsipkan_pada)
                        <div class="flex flex-col items-start gap-1.5">
                            @if($presensi->sumber_foto_masuk === 'galeri')
                                <span class="inline-flex items-center gap-1 text-caption font-semibold text-on-warning-container bg-warning-container/50 px-2 py-0.5 rounded-full">
                                    <span class="material-symbols-outlined text-[14px]">image</span> Dari Galeri
                                </span>
                            @elseif($presensi->sumber_foto_masuk === 'kamera')
                                <span class="inline-flex items-center gap-1 text-caption font-semibold text-success bg-success/10 px-2 py-0.5 rounded-full">
                                    <span class="material-symbols-outlined text-[14px]">photo_camera</span> Dari Kamera
                                </span>
                            @endif
                            @if($presensi->foto_masuk_mirip_sebelumnya)
                                <span class="inline-flex items-center gap-1 text-caption font-semibold text-error bg-error/10 px-2 py-0.5 rounded-full" title="Foto ini terdeteksi mirip dengan salah satu foto presensi sebelumnya milik karyawan ini - periksa manual, ini bukan bukti pasti kecurangan.">
                                    <span class="material-symbols-outlined text-[14px]">warning</span> Mirip Foto Lama
                                </span>
                            @endif
                            @if($presensi->status_wajah_masuk)
                                <x-status-wajah :status="$presensi->status_wajah_masuk" :jarak="$presensi->jarak_wajah_masuk" />
                            @endif
                            @if($presensi->status_liveness_masuk)
                                <x-status-liveness :status="$presensi->status_liveness_masuk" :tantangan="$presensi->tantangan_liveness_masuk" />
                            @endif
                        </div>
                    @endif
                </div>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Lokasi Tercatat (Presensi Masuk)</p>
                {{-- Menampilkan peta Google Maps beserta koordinat lokasi presensi masuk, atau pesan "Lokasi tidak tercatat" bila koordinat tidak tersedia. --}}
                @if($presensi->latitude_masuk && $presensi->longitude_masuk)
                    <div class="w-48 h-32 rounded-xl overflow-hidden border border-outline-variant/30">
                        <iframe
                            src="https://www.google.com/maps?q={{ $presensi->latitude_masuk }},{{ $presensi->longitude_masuk }}&z=17&output=embed"
                            width="100%" height="100%" style="border:0;" loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            title="Peta lokasi presensi masuk"></iframe>
                    </div>
                    <p class="text-caption text-on-surface-variant/70 mt-2">{{ $presensi->latitude_masuk }}, {{ $presensi->longitude_masuk }}</p>
                @else
                    <p class="text-body-md text-on-surface-variant">Lokasi tidak tercatat</p>
                @endif
            </div>
        </div>

        {{-- Menampilkan data presensi pulang: Jam Pulang, Foto Presensi Pulang beserta pratinjau ukuran penuh, dan Lokasi GPS Presensi Pulang. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jam Pulang</p>
                <p class="text-body-md font-semibold">{{ $presensi->jam_pulang?->format('H:i:s') ?? '-' }} {{ $presensi->jam_pulang ? 'WIB' : '' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-2">Foto Presensi Pulang</p>
                {{-- Menampilkan foto presensi pulang (dapat diklik untuk pratinjau) atau kotak abu-abu "Sudah diarsipkan" bila berkasnya sudah dihapus sesuai masa simpan, dengan badge status tersusun vertikal di sampingnya. --}}
                <div class="flex flex-wrap items-start gap-3">
                    @if($presensi->foto_pulang)
                        <div x-data="{ previewFotoPulang: false }">
                            <button type="button" @click="previewFotoPulang = true" title="Lihat foto ukuran penuh" class="block">
                                <img src="{{ route('presensi.foto', [$presensi, 'pulang']) }}" alt="Foto Presensi Pulang" class="w-32 h-32 object-cover rounded-xl border border-outline-variant/30 hover:opacity-90 transition-opacity">
                            </button>
                            {{-- Menampilkan modal pratinjau foto presensi pulang ukuran penuh yang dapat ditutup melalui tombol Tutup, klik di luar modal, atau tombol Escape. --}}
                            <div x-show="previewFotoPulang" x-cloak @keydown.escape.window="previewFotoPulang = false" @click.self="previewFotoPulang = false"
                                class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
                                <div class="bg-surface-container-lowest rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-auto p-4 relative">
                                    <div class="flex items-center justify-between gap-4 mb-3">
                                        <p class="text-body-md font-semibold">Foto Presensi Pulang</p>
                                        <button type="button" @click="previewFotoPulang = false" title="Tutup"
                                            class="shrink-0 w-9 h-9 rounded-full bg-surface-container hover:bg-surface-container-high flex items-center justify-center">
                                            <span class="material-symbols-outlined">close</span>
                                        </button>
                                    </div>
                                    <img src="{{ route('presensi.foto', [$presensi, 'pulang']) }}" alt="Foto Presensi Pulang" class="w-full h-auto rounded-xl">
                                </div>
                            </div>
                        </div>
                    @elseif($presensi->foto_pulang_diarsipkan_pada)
                        {{-- Menampilkan kotak abu-abu pengganti foto yang sudah diarsipkan beserta tanggal arsipnya. --}}
                        <x-foto-arsip :tanggal="$presensi->foto_pulang_diarsipkan_pada" />
                    @else
                        {{-- Menampilkan placeholder ketika foto presensi pulang memang tidak tersedia. --}}
                        <div class="w-32 h-32 rounded-xl bg-surface-container-low flex items-center justify-center text-on-surface-variant/40">
                            <span class="material-symbols-outlined text-4xl">image</span>
                        </div>
                    @endif
                    {{-- Menampilkan badge asal foto (Kamera/Galeri), peringatan mirip foto lama, hasil Face Recognition, dan hasil Liveness Detection secara vertikal di samping foto; seluruhnya hanya penanda untuk ditinjau, bukan bukti pasti kecurangan, dan tetap tampil setelah foto diarsipkan. --}}
                    @if($presensi->foto_pulang || $presensi->foto_pulang_diarsipkan_pada)
                        <div class="flex flex-col items-start gap-1.5">
                            @if($presensi->sumber_foto_pulang === 'galeri')
                                <span class="inline-flex items-center gap-1 text-caption font-semibold text-on-warning-container bg-warning-container/50 px-2 py-0.5 rounded-full">
                                    <span class="material-symbols-outlined text-[14px]">image</span> Dari Galeri
                                </span>
                            @elseif($presensi->sumber_foto_pulang === 'kamera')
                                <span class="inline-flex items-center gap-1 text-caption font-semibold text-success bg-success/10 px-2 py-0.5 rounded-full">
                                    <span class="material-symbols-outlined text-[14px]">photo_camera</span> Dari Kamera
                                </span>
                            @endif
                            @if($presensi->foto_pulang_mirip_sebelumnya)
                                <span class="inline-flex items-center gap-1 text-caption font-semibold text-error bg-error/10 px-2 py-0.5 rounded-full" title="Foto ini terdeteksi mirip dengan salah satu foto presensi sebelumnya milik karyawan ini - periksa manual, ini bukan bukti pasti kecurangan.">
                                    <span class="material-symbols-outlined text-[14px]">warning</span> Mirip Foto Lama
                                </span>
                            @endif
                            @if($presensi->status_wajah_pulang)
                                <x-status-wajah :status="$presensi->status_wajah_pulang" :jarak="$presensi->jarak_wajah_pulang" />
                            @endif
                            @if($presensi->status_liveness_pulang)
                                <x-status-liveness :status="$presensi->status_liveness_pulang" :tantangan="$presensi->tantangan_liveness_pulang" />
                            @endif
                        </div>
                    @endif
                </div>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Lokasi Tercatat (Presensi Pulang)</p>
                {{-- Menampilkan peta Google Maps beserta koordinat lokasi presensi pulang, atau pesan "Lokasi tidak tercatat" bila koordinat tidak tersedia. --}}
                @if($presensi->latitude_pulang && $presensi->longitude_pulang)
                    <div class="w-48 h-32 rounded-xl overflow-hidden border border-outline-variant/30">
                        <iframe
                            src="https://www.google.com/maps?q={{ $presensi->latitude_pulang }},{{ $presensi->longitude_pulang }}&z=17&output=embed"
                            width="100%" height="100%" style="border:0;" loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            title="Peta lokasi presensi pulang"></iframe>
                    </div>
                    <p class="text-caption text-on-surface-variant/70 mt-2">{{ $presensi->latitude_pulang }}, {{ $presensi->longitude_pulang }}</p>
                @else
                    <p class="text-body-md text-on-surface-variant">Lokasi tidak tercatat</p>
                @endif
            </div>
        </div>

        {{-- Menampilkan Status, Keterangan Presensi, dan Keterangan Lembur berdasarkan hasil perhitungan otomatis. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">
                    Status
                    {{-- Menampilkan label "(Sedang Berlangsung)" atau "(Status Akhir)" hanya ketika ada status presensi utama; disembunyikan untuk baris Sebagian Hari yang tanggalnya belum tiba (lihat PresensiController::dataDetailPresensi()). --}}
                    @if($statusTampilan)
                        @if($sedangBerlangsung)
                            <span class="text-primary">(Sedang Berlangsung)</span>
                        @else
                            <span class="text-on-surface-variant/70">(Status Akhir)</span>
                        @endif
                    @endif
                </p>
                <div class="flex flex-wrap items-center gap-1.5">
                    {{-- Menampilkan badge status utama; disembunyikan untuk baris Sebagian Hari yang tanggal presensinya belum tiba sehingga hanya badge Sebagian Hari yang tampil. --}}
                    @if($statusTampilan)
                        <x-status-presensi :status="$statusTampilan" />
                    @endif
                    {{-- Menampilkan badge kedua ketika ada izin berdurasi jam yang disetujui untuk tanggal ini, berdampingan dengan status utama (contoh: "Terlambat" bersama "Izin Sebagian Hari"). --}}
                    @isset($statusSebagianHari)
                        @if($statusSebagianHari)
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-caption font-semibold bg-[#f3e5f5] text-[#7b1fa2]">{{ $statusSebagianHari }}</span>
                        @endif
                    @endisset
                </div>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Keterangan Presensi</p>
                {{-- Menampilkan $keteranganTampilan, yaitu keterangan manual dari Koreksi Presensi bila ada, atau keterangan otomatis bila belum diisi; nl2br dipakai karena isinya dapat terdiri dari dua baris, dan e() menjaga output tetap aman dari XSS. --}}
                <p class="text-body-md">{!! nl2br(e($keteranganTampilan)) !!}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Keterangan Lembur</p>
                {{-- Menampilkan keterangan lembur dari variabel $keteranganLembur. --}}
                <p class="text-body-md">{{ $keteranganLembur }}</p>
            </div>
        </div>

        @if($isIzinJamSebagianHari)
            {{-- Menampilkan informasi tambahan ajuan Izin/Sakit berdurasi "Jam" (Sebagian Hari) yang menyertai presensi hari ini: jam ajuan, alasan, dan bukti. --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pt-6 mt-6 border-t border-outline-variant/20">
                <div>
                    <p class="text-caption text-on-surface-variant mb-1">Jam Ajuan {{ $izinTerkait->jenis }} (Sebagian Hari)</p>
                    <p class="text-body-md font-semibold">
                        {{-- Menampilkan rentang jam ajuan (mulai - selesai WIB), atau tanda "-" bila rentang tidak tersedia. --}}
                        @php $rentangJam = $izinTerkait->rentangJam(); @endphp
                        @if($rentangJam)
                            {{ $rentangJam['mulai'] }} &ndash; {{ $rentangJam['selesai'] }} WIB
                        @else
                            -
                        @endif
                    </p>
                </div>
                <div>
                    <p class="text-caption text-on-surface-variant mb-1">Alasan</p>
                    <p class="text-body-md font-semibold">{{ $izinTerkait->alasan ?? '-' }}</p>
                </div>
                <div>
                    <p class="text-caption text-on-surface-variant mb-1">Bukti (Foto)</p>
                    @include('izin.partials.daftar-bukti', ['izin' => $izinTerkait])
                </div>
            </div>
        @endif

        {{-- Menampilkan nama pengoreksi beserta tanggal dan jam koreksi pada baris terakhir ketika presensi sudah dikoreksi oleh admin. --}}
        @if($presensi->dikoreksi_pada)
            <div class="pt-6 mt-6 border-t border-outline-variant/20">
                <p class="text-body-md text-on-surface-variant">Diputuskan oleh {{ $presensi->pengoreksi?->nama ?? '-' }} pada {{ $presensi->dikoreksi_pada->format('d/m/Y') }} {{ $presensi->dikoreksi_pada->format('H:i') }} WIB</p>
            </div>
        @endif
    @endif

    {{-- Menampilkan tombol untuk kembali ke halaman riwayat presensi. --}}
    <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
        <a href="{{ route('presensi.riwayat') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Kembali</a>
    </div>
</div>
@endsection