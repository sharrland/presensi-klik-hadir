{{-- Menampilkan halaman form untuk menambahkan data jabatan baru yang nantinya menjadi pilihan jabatan pada data karyawan. --}}
@extends('layouts.app')
@section('title', 'Tambah Jabatan')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb navigasi Master Data > Jabatan > Tambah. --}}
<x-page-header title="Tambah Jabatan" subtitle="Tambahkan data jabatan baru"
    :breadcrumb="[['label' => 'Master Data'], ['label' => 'Jabatan', 'url' => route('jabatan.index')], ['label' => 'Tambah']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan form untuk mengirim data jabatan baru ke proses penyimpanan (route jabatan.store). --}}
    <form method="POST" action="{{ route('jabatan.store') }}">
        @csrf
        {{-- Menampilkan field input dari partial jabatan-form yang dipakai bersama oleh halaman tambah dan edit. --}}
        @include('master-data.jabatan-form')
        {{-- Menampilkan tombol aksi untuk membatalkan dan kembali ke daftar jabatan, atau menyimpan data jabatan baru. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('jabatan.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan</button>
        </div>
    </form>
</div>
@endsection