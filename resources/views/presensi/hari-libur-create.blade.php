{{-- Menampilkan halaman form untuk menambahkan data hari libur baru. --}}
@extends('layouts.app')
@section('title', 'Tambah Hari Libur')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb navigasi Presensi > Hari Libur > Tambah. --}}
<x-page-header title="Tambah Hari Libur" subtitle="Tambahkan data hari libur baru"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Hari Libur', 'url' => route('hari-libur.index')], ['label' => 'Tambah']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan form untuk mengirim data hari libur baru ke proses penyimpanan (route hari-libur.store). --}}
    <form method="POST" action="{{ route('hari-libur.store') }}">
        @csrf
        {{-- Menampilkan field input hari libur dari partial form yang dipakai bersama oleh halaman tambah dan edit. --}}
        @include('presensi.partials.hari-libur-form')
        {{-- Menampilkan tombol aksi untuk membatalkan dan kembali ke daftar hari libur, atau menyimpan data hari libur baru. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('hari-libur.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan</button>
        </div>
    </form>
</div>
@endsection