{{-- Menampilkan halaman detail riwayat presensi (hadir/terlambat/alpha) atau detail izin/sakit/cuti untuk satu tanggal karyawan. --}}
@extends('layouts.app')
@section('title', 'Detail Presensi')

@section('content')
{{-- Menampilkan judul halaman, breadcrumb, dan tombol Koreksi Presensi khusus admin untuk data non-izin. --}}
<x-page-header title="Detail Presensi" subtitle="Rincian data presensi karyawan"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Riwayat Presensi', 'url' => route('presensi.riwayat')], ['label' => 'Detail']]">
    @if($role === 'admin' && !$isIzin)
        <x-slot:action>
            <a href="{{ route('presensi.riwayat.edit', $presensi) }}" class="bg-primary-container text-on-primary-container font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
                <span class="material-symbols-outlined text-[18px]">edit</span> Koreksi Presensi
            </a>
        </x-slot:action>
    @endif
</x-page-header>

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-6 sm:p-8">

    @if($isIzin)
        {{-- Menampilkan detail presensi untuk kasus Izin/Sakit/Cuti yang sudah disetujui. --}}

        {{-- Menampilkan informasi karyawan: Nama, Jabatan, dan Shift. --}}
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

        {{-- Menampilkan informasi pendukung izin: Alasan dan Bukti (foto/file) beserta modal pratinjaunya. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Alasan</p>
                <p class="text-body-md font-semibold">{{ $izinTerkait->alasan ?? '-' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Bukti (Foto/File)</p>
                @if($izinTerkait && $izinTerkait->bukti)
                    @php
                        $namaBukti = $izinTerkait->namaBuktiFile();
                        $isGambarBukti = in_array(strtolower(pathinfo($namaBukti, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png']);
                    @endphp
                    <div x-data="{ previewBukti: false }" class="flex items-center gap-3">
                        <button type="button" @click="previewBukti = true" title="Lihat bukti"
                            class="inline-flex items-center gap-1.5 min-w-0 text-body-md font-semibold text-primary hover:underline text-left break-all">
                            <span class="material-symbols-outlined text-lg shrink-0">{{ $isGambarBukti ? 'image' : 'description' }}</span>
                            <span class="truncate">{{ $namaBukti }}</span>
                        </button>
                        <a href="{{ route('izin.bukti.unduh', $izinTerkait) }}" title="Unduh bukti"
                            class="shrink-0 text-primary hover:text-primary/80">
                            <span class="material-symbols-outlined text-lg">download</span>
                        </a>

                        <div x-show="previewBukti" x-cloak @keydown.escape.window="previewBukti = false" @click.self="previewBukti = false"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
                            <div class="bg-surface-container-lowest rounded-2xl max-w-3xl w-full max-h-[90vh] overflow-auto p-4 relative">
                                <div class="flex items-center justify-between gap-4 mb-3">
                                    <p class="text-body-md font-semibold break-all">{{ $namaBukti }}</p>
                                    <button type="button" @click="previewBukti = false" title="Tutup"
                                        class="shrink-0 w-9 h-9 rounded-full bg-surface-container hover:bg-surface-container-high flex items-center justify-center">
                                        <span class="material-symbols-outlined">close</span>
                                    </button>
                                </div>
                                @if($isGambarBukti)
                                    <img src="{{ route('izin.bukti', $izinTerkait) }}" alt="{{ $namaBukti }}" class="w-full h-auto rounded-xl">
                                @else
                                    <iframe src="{{ route('izin.bukti', $izinTerkait) }}" title="{{ $namaBukti }}" class="w-full h-[75vh] rounded-xl border border-outline-variant/30"></iframe>
                                @endif
                            </div>
                        </div>
                    </div>
                @else
                    <p class="text-body-md font-semibold text-on-surface-variant">Tidak ada bukti dilampirkan</p>
                @endif
            </div>
            <div></div>
        </div>

        {{-- Menampilkan informasi tambahan apabila sebagian tanggal pengajuan izin/sakit/cuti ini bertepatan dengan Hari Libur yang ditambahkan setelah pengajuan disetujui ("Libur Mendadak"). --}}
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

        {{-- Menampilkan data presensi masuk: Jam Masuk, Foto Presensi Masuk beserta pratinjaunya, dan Lokasi GPS Presensi Masuk. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jam Masuk</p>
                <p class="text-body-md font-semibold">{{ $presensi->jam_masuk?->format('H:i:s') ?? '-' }} {{ $presensi->jam_masuk ? 'WIB' : '' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-2">Foto Presensi Masuk</p>
                @if($presensi->foto_masuk)
                    <div x-data="{ previewFotoMasuk: false }">
                        <button type="button" @click="previewFotoMasuk = true" title="Lihat foto ukuran penuh" class="block">
                            <img src="{{ route('presensi.foto', [$presensi, 'masuk']) }}" alt="Foto Presensi Masuk" class="w-32 h-32 object-cover rounded-xl border border-outline-variant/30 hover:opacity-90 transition-opacity">
                        </button>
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
                    {{-- Menandai asal foto (kamera/galeri) - badge ditempatkan DI BAWAH foto presensi - dan peringatan jika pHash-nya terdeteksi mirip
                    foto sebelumnya milik karyawan ini - keduanya murni PENANDA untuk ditinjau, bukan bukti
                    pasti kecurangan (lihat App\Support\ImageHash untuk keterbatasannya). --}}
                    <div class="flex flex-wrap items-center gap-1.5 mt-2">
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
                    </div>
                @else
                    <div class="w-32 h-32 rounded-xl bg-surface-container-low flex items-center justify-center text-on-surface-variant/40">
                        <span class="material-symbols-outlined text-4xl">image</span>
                    </div>
                @endif
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Lokasi Tercatat (Presensi Masuk)</p>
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

        {{-- Menampilkan data presensi pulang: Jam Pulang, Foto Presensi Pulang beserta pratinjaunya, dan Lokasi GPS Presensi Pulang. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jam Pulang</p>
                <p class="text-body-md font-semibold">{{ $presensi->jam_pulang?->format('H:i:s') ?? '-' }} {{ $presensi->jam_pulang ? 'WIB' : '' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-2">Foto Presensi Pulang</p>
                @if($presensi->foto_pulang)
                    <div x-data="{ previewFotoPulang: false }">
                        <button type="button" @click="previewFotoPulang = true" title="Lihat foto ukuran penuh" class="block">
                            <img src="{{ route('presensi.foto', [$presensi, 'pulang']) }}" alt="Foto Presensi Pulang" class="w-32 h-32 object-cover rounded-xl border border-outline-variant/30 hover:opacity-90 transition-opacity">
                        </button>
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
                    {{-- Badge sumber foto ditempatkan DI BAWAH foto presensi; lihat penjelasan lengkap pada blok Foto Presensi Masuk di atas. --}}
                    <div class="flex flex-wrap items-center gap-1.5 mt-2">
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
                    </div>
                @else
                    <div class="w-32 h-32 rounded-xl bg-surface-container-low flex items-center justify-center text-on-surface-variant/40">
                        <span class="material-symbols-outlined text-4xl">image</span>
                    </div>
                @endif
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Lokasi Tercatat (Presensi Pulang)</p>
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
                    {{-- Label "(Sedang Berlangsung)"/"(Status Akhir)" hanya relevan saat ada status presensi
                         utama yang ditampilkan - disembunyikan untuk baris Sebagian Hari yang tanggalnya
                         belum tiba (lihat PresensiController::dataDetailPresensi()). --}}
                    @if($statusTampilan)
                        @if($sedangBerlangsung)
                            <span class="text-primary">(Sedang Berlangsung)</span>
                        @else
                            <span class="text-on-surface-variant/70">(Status Akhir)</span>
                        @endif
                    @endif
                </p>
                <div class="flex flex-wrap items-center gap-1.5">
                    {{-- Badge status utama disembunyikan (null) untuk baris "jaga-jaga" Sebagian Hari yang
                         tanggal presensinya belum tiba - hanya badge Sebagian Hari di bawah yang tampil. --}}
                    @if($statusTampilan)
                        <x-status-presensi :status="$statusTampilan" />
                    @endif
                    {{-- Menampilkan badge kedua ketika ada izin durasi "Jam" (beberapa jam) yang disetujui
                         untuk tanggal ini, ditampilkan BERDAMPINGAN dengan status utama (Hadir/Terlambat/dst),
                         bukan menggantikannya. Contoh: "Terlambat" + "Izin Sebagian Hari" tampil bersamaan. --}}
                    @isset($statusSebagianHari)
                        @if($statusSebagianHari)
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-caption font-semibold bg-[#f3e5f5] text-[#7b1fa2]">{{ $statusSebagianHari }}</span>
                        @endif
                    @endisset
                </div>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Keterangan Presensi</p>
                {{-- Menampilkan $keteranganTampilan: keterangan MANUAL (diisi admin lewat Koreksi Presensi)
                     jika sudah pernah diisi, atau kalimat otomatis jika belum - lihat
                     PresensiController::dataDetailPresensi(). Menggunakan nl2br karena isinya bisa berupa
                     2 baris (keterangan masuk/pulang beserta kalimat izin sebagian hari, dipisah "\n").
                     Tetap di-escape (e()) sebelum nl2br agar aman dari XSS. --}}
                <p class="text-body-md">{!! nl2br(e($keteranganTampilan)) !!}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Keterangan Lembur</p>
                <p class="text-body-md">{{ $keteranganLembur }}</p>
            </div>
        </div>

        @if($isIzinJamSebagianHari)
            {{-- Menampilkan info tambahan ajuan Izin/Sakit durasi "Jam" (Sebagian Hari) yang menyertai presensi hari ini: jam ajuan, alasan, dan bukti - dipindahkan ke sini karena baris ini sekarang memakai layout presensi biasa di atas, bukan layout izin sehari penuh. --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pt-6 mt-6 border-t border-outline-variant/20">
                <div>
                    <p class="text-caption text-on-surface-variant mb-1">Jam Ajuan {{ $izinTerkait->jenis }} (Sebagian Hari)</p>
                    <p class="text-body-md font-semibold">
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
                    <p class="text-caption text-on-surface-variant mb-1">Bukti (Foto/File)</p>
                    @if($izinTerkait && $izinTerkait->bukti)
                        @php
                            $namaBuktiSebagianHari = $izinTerkait->namaBuktiFile();
                            $isGambarBuktiSebagianHari = in_array(strtolower(pathinfo($namaBuktiSebagianHari, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png']);
                        @endphp
                        <div x-data="{ previewBuktiSebagianHari: false }" class="flex items-center gap-3">
                            <button type="button" @click="previewBuktiSebagianHari = true" title="Lihat bukti"
                                class="inline-flex items-center gap-1.5 min-w-0 text-body-md font-semibold text-primary hover:underline text-left break-all">
                                <span class="material-symbols-outlined text-lg shrink-0">{{ $isGambarBuktiSebagianHari ? 'image' : 'description' }}</span>
                                <span class="truncate">{{ $namaBuktiSebagianHari }}</span>
                            </button>
                            <a href="{{ route('izin.bukti.unduh', $izinTerkait) }}" title="Unduh bukti"
                                class="shrink-0 text-primary hover:text-primary/80">
                                <span class="material-symbols-outlined text-lg">download</span>
                            </a>

                            <div x-show="previewBuktiSebagianHari" x-cloak @keydown.escape.window="previewBuktiSebagianHari = false" @click.self="previewBuktiSebagianHari = false"
                                class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
                                <div class="bg-surface-container-lowest rounded-2xl max-w-3xl w-full max-h-[90vh] overflow-auto p-4 relative">
                                    <div class="flex items-center justify-between gap-4 mb-3">
                                        <p class="text-body-md font-semibold break-all">{{ $namaBuktiSebagianHari }}</p>
                                        <button type="button" @click="previewBuktiSebagianHari = false" title="Tutup"
                                            class="shrink-0 w-9 h-9 rounded-full bg-surface-container hover:bg-surface-container-high flex items-center justify-center">
                                            <span class="material-symbols-outlined">close</span>
                                        </button>
                                    </div>
                                    @if($isGambarBuktiSebagianHari)
                                        <img src="{{ route('izin.bukti', $izinTerkait) }}" alt="{{ $namaBuktiSebagianHari }}" class="w-full h-auto rounded-xl">
                                    @else
                                        <iframe src="{{ route('izin.bukti', $izinTerkait) }}" title="{{ $namaBuktiSebagianHari }}" class="w-full h-[75vh] rounded-xl border border-outline-variant/30"></iframe>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @else
                        <p class="text-body-md font-semibold text-on-surface-variant">Tidak ada bukti dilampirkan</p>
                    @endif
                </div>
            </div>
        @endif
    @endif

    {{-- Menampilkan tombol untuk kembali ke halaman riwayat presensi. --}}
    <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
        <a href="{{ route('presensi.riwayat') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Kembali</a>
    </div>
</div>
@endsection