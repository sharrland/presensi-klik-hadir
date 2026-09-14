{{-- Menampilkan halaman detail satu aturan Hari Libur, beserta tombol Edit/Hapus yang hanya ditampilkan selagi hari libur ini belum sepenuhnya terjadi (lihat HariLibur::sudahTerjadi()). --}}
@extends('layouts.app')
@section('title', 'Detail Hari Libur')

@section('content')
<x-page-header title="Detail Hari Libur" subtitle="Rincian data aturan hari libur"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Hari Libur', 'url' => route('hari-libur.index')], ['label' => 'Detail']]">
    {{-- Membatasi tampilan tombol hapus/edit hanya selagi hari libur ini belum sepenuhnya terjadi; yang sudah terjadi hanya bisa dilihat detailnya. --}}
    @if(! $item->sudahTerjadi())
        <x-slot name="action">
            <div class="flex items-center gap-3">
                <form method="POST" action="{{ route('hari-libur.destroy', $item) }}" class="js-confirm-delete"
                    data-confirm-text="Data hari libur ini akan dihapus. Rekap presensi karyawan yang sudah tercatat tidak akan berubah.">
                    @csrf @method('DELETE')
                    <button type="submit" class="border border-error text-error font-semibold px-6 py-2.5 rounded-lg hover:bg-error-container transition-all flex items-center gap-2">
                        <span class="material-symbols-outlined text-lg">delete</span> Hapus
                    </button>
                </form>
                <a href="{{ route('hari-libur.edit', $item) }}" class="bg-primary-container text-on-primary-container font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                    <span class="material-symbols-outlined text-lg">edit</span> Edit
                </a>
            </div>
        </x-slot>
    @endif
</x-page-header>

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-6 sm:p-8">

    {{-- Baris 1 (semua pola): Jenis Libur, Karyawan, Pola Libur. --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Jenis Libur</p>
            <span class="inline-flex px-2.5 py-1 rounded-full text-caption font-semibold bg-secondary-container text-on-secondary-container">{{ $item->jenis_libur }}</span>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Karyawan</p>
            <p class="text-body-md font-semibold">
                @if($item->id_karyawan)
                    {{ $item->karyawan->user->nama ?? 'Karyawan Dihapus' }}
                @else
                    <span class="text-on-surface-variant italic font-normal">Semua Karyawan</span>
                @endif
            </p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Pola Libur</p>
            <p class="text-body-md font-semibold">{{ $polaList[$item->pola_libur] ?? $item->pola_libur }}</p>
        </div>
    </div>

    @if($item->isHariMingguan())
        {{-- Baris 2 (pola Berdasarkan Hari): Hari Libur, Mulai Berlaku, Sampai Tanggal. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Hari Libur</p>
                <p class="text-body-md font-semibold">
                    {{ collect($item->daftar_hari_mingguan ?? [])->map(fn ($h) => $hariList[$h] ?? $h)->implode(', ') }}
                </p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Mulai Berlaku</p>
                <p class="text-body-md font-semibold">{{ $item->tanggal_mulai?->translatedFormat('d M Y') }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Sampai Tanggal</p>
                <p class="text-body-md font-semibold">
                    @if($item->tipe_akhir_berulang === 'pilih_tanggal' && $item->tanggal_selesai)
                        {{ $item->tanggal_selesai->translatedFormat('d M Y') }}
                    @else
                        <span class="text-on-surface-variant italic font-normal">Berlaku Terus</span>
                    @endif
                </p>
            </div>
        </div>

        {{-- Baris 3 (pola Berdasarkan Hari): Keterangan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5">
            <div class="sm:col-span-3">
                <p class="text-caption text-on-surface-variant mb-1">Keterangan</p>
                <p class="text-body-md font-semibold">{{ $item->keterangan ?: '-' }}</p>
            </div>
        </div>
    @else
        {{-- Baris 2 (pola Berdasarkan Tanggal Tertentu): Tanggal Mulai, Tanggal Selesai, Keterangan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Tanggal Mulai</p>
                <p class="text-body-md font-semibold">{{ $item->tanggal_mulai?->translatedFormat('d M Y') }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Tanggal Selesai</p>
                <p class="text-body-md font-semibold">{{ $item->tanggal_selesai?->translatedFormat('d M Y') }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Keterangan</p>
                <p class="text-body-md font-semibold">{{ $item->keterangan ?: '-' }}</p>
            </div>
        </div>
    @endif

    {{-- Menampilkan pemberitahuan di baris paling bawah ketika hari libur ini sudah sepenuhnya terjadi, sehingga tidak lagi dapat diubah/dihapus. --}}
    @if($item->sudahTerjadi())
        <div class="flex items-start gap-3 bg-surface-container text-on-surface-variant rounded-xl p-4 mt-6">
            <span class="material-symbols-outlined text-xl shrink-0">info</span>
            <div>
                <p class="text-body-md font-semibold mb-1">Informasi</p>
                <p class="text-body-md">Hari libur ini sudah terjadi, sehingga tidak dapat diedit dan dihapus.</p>
            </div>
        </div>
    @endif

    <div class="flex items-center justify-end mt-6 pt-6 border-t border-outline-variant/20">
        <a href="{{ route('hari-libur.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Kembali</a>
    </div>
</div>
@endsection