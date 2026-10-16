{{-- Menampilkan halaman form untuk memperbarui jadwal shift yang sudah ada. --}}
@extends('layouts.app')
@section('title', 'Edit Shift')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb navigasi Master Data > Shift > Edit. --}}
<x-page-header title="Edit Shift" subtitle="Perbarui jadwal shift"
    :breadcrumb="[['label' => 'Master Data'], ['label' => 'Shift', 'url' => route('shift.index')], ['label' => 'Edit']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan form untuk mengirim perubahan data shift ke proses pembaruan (route shift.update) dengan method PUT. --}}
    <form method="POST" action="{{ route('shift.update', $item) }}">
        @csrf @method('PUT')
        {{-- Menampilkan field input dari partial shift-form yang dipakai bersama oleh halaman tambah dan edit. --}}
        @include('master-data.shift-form')
        {{-- Menampilkan tombol aksi untuk membatalkan dan kembali ke daftar shift, atau menyimpan perubahan data shift. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('shift.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan Perubahan</button>
        </div>
    </form>
</div>
@endsection