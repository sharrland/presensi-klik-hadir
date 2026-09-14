{{-- Menampilkan halaman detail pengajuan izin/sakit/cuti/lembur. --}}
@extends('layouts.app')
@section('title', 'Detail Pengajuan ' . $item->jenis)

@section('content')
<x-page-header title="Detail Pengajuan {{ $item->jenis }}" subtitle="Rincian data pengajuan yang diajukan"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Pengajuan', 'url' => route('izin.index')], ['label' => 'Detail']]">
    {{-- Membatasi tampilan tombol hapus/edit hanya untuk pemilik pengajuan yang masih Menunggu. --}}
    @if($item->status === 'Menunggu' && $isPemilik)
        <x-slot name="action">
            <div class="flex items-center gap-3">
                <form method="POST" action="{{ route('izin.destroy', $item) }}" class="js-confirm-delete"
                    data-confirm-text="Pengajuan {{ $item->jenis }} ini akan dihapus dan tidak dapat dikembalikan.">
                    @csrf @method('DELETE')
                    <button type="submit" class="border border-error text-error font-semibold px-6 py-2.5 rounded-lg hover:bg-error-container transition-all flex items-center gap-2">
                        <span class="material-symbols-outlined text-lg">delete</span> Hapus
                    </button>
                </form>
                <a href="{{ route('izin.edit', $item) }}" class="bg-primary-container text-on-primary-container font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                    <span class="material-symbols-outlined text-lg">edit</span> Edit
                </a>
            </div>
        </x-slot>
    @endif
</x-page-header>

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-6 sm:p-8">

    {{-- Menampilkan tampilan khusus ketika jenis pengajuan adalah Lembur. --}}
    @if($item->jenis === 'Lembur')
        {{-- Mengambil rentang jam lembur dari data pengajuan. --}}
        @php $rentang = $item->rentangLembur(); @endphp

        {{-- Menampilkan data karyawan, shift, dan tanggal lembur. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Karyawan</p>
                <p class="text-body-md font-semibold">{{ $item->karyawan->user->nama ?? 'Karyawan Dihapus' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Shift</p>
                <p class="text-body-md font-semibold">
                    {{ $item->shift->nama_shift ?? '-' }}
                    @if($item->shift)
                        ({{ \Illuminate\Support\Carbon::parse($item->shift->jam_masuk)->format('H:i') }} - {{ \Illuminate\Support\Carbon::parse($item->shift->jam_pulang)->format('H:i') }})
                    @endif
                </p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Tanggal Lembur</p>
                <p class="text-body-md font-semibold">{{ $item->tanggal_mulai->translatedFormat('d M Y') }}</p>
            </div>
        </div>

        {{-- Menampilkan rentang jam lembur, alasan, dan status pengajuan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Rentang Jam Lembur</p>
                <p class="text-body-md font-semibold">{{ $rentang ? $rentang['mulai'] . ' - ' . $rentang['selesai'] . ' WIB' : 'Belum ditentukan' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Alasan</p>
                <p class="text-body-md font-semibold">{{ $item->alasan ?? '-' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Status</p>
                <x-status-presensi :status="$item->status" />
            </div>
        </div>

    {{-- Menampilkan tampilan khusus ketika jenis pengajuan adalah Izin/Sakit/Cuti. --}}
    @else
        {{-- Menampilkan data karyawan, jenis izin, dan rentang tanggal pengajuan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Karyawan</p>
                <p class="text-body-md font-semibold">{{ $item->karyawan->user->nama ?? 'Karyawan Dihapus' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jenis Izin</p>
                <p class="text-body-md font-semibold">{{ $item->jenis }} &middot; {{ $item->durasi === 'Jam' ? 'Beberapa Jam' : 'Sehari Penuh' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">{{ $item->durasi === 'Jam' ? 'Tanggal & Jam Pengajuan' : 'Rentang Tanggal Pengajuan' }}</p>
                @if($item->durasi === 'Jam')
                    @php $rentangJam = $item->rentangJam(); @endphp
                    <p class="text-body-md font-semibold">
                        {{ $item->tanggal_mulai->translatedFormat('d M Y') }}
                        @if($rentangJam)
                            ({{ $rentangJam['mulai'] }} &ndash; {{ $rentangJam['selesai'] }} WIB)
                        @endif
                    </p>
                @else
                    <p class="text-body-md font-semibold">{{ $item->tanggal_mulai->translatedFormat('d M Y') }} &ndash; {{ $item->tanggal_selesai->translatedFormat('d M Y') }}</p>
                @endif
            </div>
        </div>

        {{-- Menampilkan alasan, bukti, dan status pengajuan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Alasan</p>
                <p class="text-body-md font-semibold">{{ $item->alasan ?? '-' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Bukti (Foto/File)</p>
                {{-- Menampilkan pratinjau bukti ketika data bukti tersedia. --}}
                @if($item->bukti)
                    @php
                        $namaBukti = $item->namaBuktiFile();
                        $isGambarBukti = in_array(strtolower(pathinfo($namaBukti, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png']);
                    @endphp
                    <div x-data="{ previewBukti: false }" class="flex items-center gap-3">
                        <button type="button" @click="previewBukti = true" title="Lihat bukti"
                            class="inline-flex items-center gap-1.5 min-w-0 text-body-md font-semibold text-primary hover:underline text-left break-all">
                            <span class="material-symbols-outlined text-lg shrink-0">{{ $isGambarBukti ? 'image' : 'description' }}</span>
                            <span class="truncate">{{ $namaBukti }}</span>
                        </button>
                        <a href="{{ route('izin.bukti.unduh', $item) }}" title="Unduh bukti"
                            class="shrink-0 text-primary hover:text-primary/80">
                            <span class="material-symbols-outlined text-lg">download</span>
                        </a>

                        {{-- Menampilkan modal untuk pratinjau gambar/file bukti pengajuan. --}}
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
                                    <img src="{{ route('izin.bukti', $item) }}" alt="{{ $namaBukti }}" class="w-full h-auto rounded-xl">
                                @else
                                    <iframe src="{{ route('izin.bukti', $item) }}" title="{{ $namaBukti }}" class="w-full h-[75vh] rounded-xl border border-outline-variant/30"></iframe>
                                @endif
                            </div>
                        </div>
                    </div>
                @else
                    <p class="text-body-md font-semibold text-on-surface-variant">Tidak ada bukti dilampirkan</p>
                @endif
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Status</p>
                <x-status-presensi :status="$item->status" />
            </div>
        </div>

        {{-- Menampilkan informasi tambahan apabila sebagian tanggal pengajuan ini bertepatan dengan Hari Libur yang ditambahkan setelah pengajuan disetujui ("Libur Mendadak"). --}}
        @if($infoLiburMendadak)
            <div class="mt-6 pt-6 border-t border-outline-variant/20">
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
    @endif

    <div class="flex items-center justify-end mt-6 pt-6 border-t border-outline-variant/20">
        <a href="{{ route('izin.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Kembali</a>
    </div>
</div>
@endsection