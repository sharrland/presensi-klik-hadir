{{-- Menampilkan halaman form untuk memperbarui data jabatan yang sudah ada. --}}
@extends('layouts.app')
@section('title', 'Edit Jabatan')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb navigasi Master Data > Jabatan > Edit. --}}
<x-page-header title="Edit Jabatan" subtitle="Perbarui data jabatan"
    :breadcrumb="[['label' => 'Master Data'], ['label' => 'Jabatan', 'url' => route('jabatan.index')], ['label' => 'Edit']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan form untuk mengirim perubahan data jabatan ke proses pembaruan (route jabatan.update) dengan method PUT. --}}
    <form method="POST" action="{{ route('jabatan.update', $item) }}">
        @csrf @method('PUT')
        {{-- Menampilkan field input dari partial jabatan-form yang dipakai bersama oleh halaman tambah dan edit. --}}
        @include('master-data.jabatan-form')
        {{-- Menampilkan tombol aksi untuk membatalkan dan kembali ke daftar jabatan, atau menyimpan perubahan data jabatan. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('jabatan.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan Perubahan</button>
        </div>
    </form>
</div>
@endsection