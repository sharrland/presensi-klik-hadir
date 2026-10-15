{{-- Menampilkan halaman detail satu aturan hari libur beserta tombol Edit dan Hapus yang tampil sesuai status periode hari libur. --}}
@extends('layouts.app')
@section('title', 'Detail Hari Libur')

@section('content')
{{-- Menampilkan judul halaman dan breadcrumb navigasi Presensi > Hari Libur > Detail. --}}
<x-page-header title="Detail Hari Libur" subtitle="Rincian data aturan hari libur"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Hari Libur', 'url' => route('hari-libur.index')], ['label' => 'Detail']]">
    {{-- Menampilkan tombol Edit selagi hari libur belum sepenuhnya terjadi (lihat HariLibur::sudahTerjadi()), termasuk saat sedang berjalan karena tanggal akhirnya masih boleh diubah. --}}
    @if(! $item->sudahTerjadi())
        <x-slot name="action">
            <div class="flex items-center gap-3">
                {{-- Menampilkan tombol Hapus dengan konfirmasi (js-confirm-delete) hanya ketika data masih boleh dihapus (lihat HariLibur::bisaDihapus()); aturan yang sedang berjalan boleh diedit tetapi tidak boleh dihapus. --}}
                @if($item->bisaDihapus())
                    <form method="POST" action="{{ route('hari-libur.destroy', $item) }}" class="js-confirm-delete"
                        data-confirm-text="Data hari libur ini akan dihapus. Rekap presensi bulanan karyawan akan berubah.">
                        @csrf @method('DELETE')
                        <button type="submit" class="border border-error text-error font-semibold px-6 py-2.5 rounded-lg hover:bg-error-container transition-all flex items-center gap-2">
                            <span class="material-symbols-outlined text-lg">delete</span> Hapus
                        </button>
                    </form>
                @endif
                {{-- Menampilkan tombol Edit untuk menuju halaman perubahan data hari libur. --}}
                <a href="{{ route('hari-libur.edit', $item) }}" class="bg-primary-container text-on-primary-container font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                    <span class="material-symbols-outlined text-lg">edit</span> Edit
                </a>
            </div>
        </x-slot>
    @endif
</x-page-header>

{{-- Menampilkan card rincian data hari libur. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-6 sm:p-8">

    {{-- Menampilkan informasi umum hari libur untuk semua pola: Jenis Libur, Karyawan, dan Pola Libur. --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Jenis Libur</p>
            <span class="inline-flex px-2.5 py-1 rounded-full text-caption font-semibold bg-secondary-container text-on-secondary-container">{{ $item->jenis_libur }}</span>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Karyawan</p>
            <p class="text-body-md font-semibold">
                {{-- Menampilkan nama karyawan terkait, "Karyawan Dihapus" bila data karyawan sudah tidak ada, atau "Semua Karyawan" bila hari libur berlaku untuk seluruh karyawan. --}}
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

    {{-- Menampilkan rincian sesuai pola libur: pola hari mingguan menampilkan hari libur beserta masa berlakunya, pola tanggal tertentu menampilkan tanggal mulai dan tanggal selesai. --}}
    @if($item->isHariMingguan())
        {{-- Menampilkan rincian pola hari mingguan: Hari Libur, Mulai Berlaku, dan Sampai Tanggal. --}}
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
                    {{-- Menampilkan tanggal akhir berlaku apabila dipilih, atau "Berlaku Terus" bila pola tidak memiliki batas akhir. --}}
                    @if($item->tipe_akhir_berulang === 'pilih_tanggal' && $item->tanggal_selesai)
                        {{ $item->tanggal_selesai->translatedFormat('d M Y') }}
                    @else
                        <span class="text-on-surface-variant italic font-normal">Berlaku Terus</span>
                    @endif
                </p>
            </div>
        </div>

        {{-- Menampilkan keterangan hari libur untuk pola hari mingguan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5">
            <div class="sm:col-span-3">
                <p class="text-caption text-on-surface-variant mb-1">Keterangan</p>
                <p class="text-body-md font-semibold">{{ $item->keterangan ?: '-' }}</p>
            </div>
        </div>
    @else
        {{-- Menampilkan rincian pola tanggal tertentu: Tanggal Mulai, Tanggal Selesai, dan Keterangan. --}}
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

    {{-- Menampilkan pemberitahuan di bagian bawah sesuai status periode: sudah terjadi (tidak dapat diedit maupun dihapus) atau sedang berjalan (hanya sebagian data yang dapat diedit karena sebagian tanggalnya sudah terekap di Rekap Presensi). --}}
    @if($item->sudahTerjadi())
        <div class="flex items-start gap-3 bg-tertiary-container/40 text-on-tertiary-container rounded-xl p-4 mt-6">
            <span class="material-symbols-outlined text-xl shrink-0">info</span>
            <div>
                <p class="text-body-md font-semibold mb-1">Hari libur sudah terjadi</p>
                <p class="text-body-md">Data tidak dapat diedit dan dihapus.</p>
            </div>
        </div>
    @elseif($item->sedangBerjalan())
        <div class="flex items-start gap-3 bg-tertiary-container/40 text-on-tertiary-container rounded-xl p-4 mt-6">
            <span class="material-symbols-outlined text-xl shrink-0">info</span>
            <div>
                <p class="text-body-md font-semibold mb-1">Hari libur sedang terjadi</p>
                <p class="text-body-md">Beberapa data hanya bisa diedit.</p>
            </div>
        </div>
    @endif

    {{-- Menampilkan tombol untuk kembali ke daftar hari libur. --}}
    <div class="flex items-center justify-end mt-6 pt-6 border-t border-outline-variant/20">
        <a href="{{ route('hari-libur.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Kembali</a>
    </div>
</div>
@endsection