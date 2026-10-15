{{-- Menampilkan halaman form untuk memperbarui data hari libur yang sudah ada dengan isian awal dari data hari libur terpilih. --}}
@extends('layouts.app')
@section('title', 'Edit Hari Libur')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb navigasi Presensi > Hari Libur > Edit. --}}
<x-page-header title="Edit Hari Libur" subtitle="Perbarui data hari libur"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Hari Libur', 'url' => route('hari-libur.index')], ['label' => 'Edit']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan form untuk mengirim perubahan data hari libur ke proses pembaruan (route hari-libur.update) dengan method PUT. --}}
    <form method="POST" action="{{ route('hari-libur.update', $item) }}">
        @csrf @method('PUT')
        {{-- Menampilkan field input hari libur dari partial form yang dipakai bersama oleh halaman tambah dan edit. --}}
        @include('presensi.partials.hari-libur-form')
        {{-- Menampilkan tombol aksi untuk membatalkan perubahan dan kembali ke daftar hari libur, atau menyimpan perubahan data. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('hari-libur.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan Perubahan</button>
        </div>
    </form>
</div>
@endsection