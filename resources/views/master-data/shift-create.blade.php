{{-- Menampilkan halaman form untuk menambahkan jadwal shift baru. --}}
@extends('layouts.app')
@section('title', 'Tambah Shift')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb navigasi Master Data > Shift > Tambah. --}}
<x-page-header title="Tambah Shift" subtitle="Tambahkan jadwal shift baru"
    :breadcrumb="[['label' => 'Master Data'], ['label' => 'Shift', 'url' => route('shift.index')], ['label' => 'Tambah']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan form untuk mengirim data shift baru ke proses penyimpanan (route shift.store). --}}
    <form method="POST" action="{{ route('shift.store') }}">
        @csrf
        {{-- Menampilkan field input dari partial shift-form yang dipakai bersama oleh halaman tambah dan edit. --}}
        @include('master-data.shift-form')
        {{-- Menampilkan tombol aksi untuk membatalkan dan kembali ke daftar shift, atau menyimpan data shift baru. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('shift.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan</button>
        </div>
    </form>
</div>
@endsection