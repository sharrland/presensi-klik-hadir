{{-- Menampilkan halaman detail data karyawan berdasarkan karyawan yang dipilih. --}}
@extends('layouts.app')
@section('title', 'Detail Karyawan')

@section('content')
{{-- Menampilkan judul halaman, breadcrumb, dan tombol untuk mengedit data karyawan ini. --}}
<x-page-header title="{{ $item->user->nama }}" subtitle="Detail data karyawan"
    :breadcrumb="[['label' => 'Master Data'], ['label' => 'Data Karyawan', 'url' => route('karyawan.index')], ['label' => 'Detail']]">
    <x-slot:action>
        <a href="{{ route('karyawan.edit', $item) }}" class="bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
            <span class="material-symbols-outlined text-lg">edit</span> Edit Data
        </a>
    </x-slot:action>
</x-page-header>

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-6 sm:p-8">

    {{-- Menampilkan informasi akun karyawan: Nama Lengkap, Username, dan Email. --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Nama Lengkap</p>
            <p class="text-body-md font-semibold">{{ $item->user->nama }}</p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Username</p>
            <p class="text-body-md font-semibold">{{ $item->user->username }}</p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Email</p>
            <p class="text-body-md font-semibold">{{ $item->user->email }}</p>
        </div>
    </div>

    {{-- Menampilkan informasi kepegawaian: Jabatan, Shift, dan Tanggal Masuk. --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Jabatan</p>
            <p class="text-body-md font-semibold">{{ $item->jabatan->nama_jabatan }}</p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Shift</p>
            <p class="text-body-md font-semibold">{{ $item->shift->nama_shift }} ({{ \Illuminate\Support\Carbon::parse($item->shift->jam_masuk)->format('H:i') }} - {{ \Illuminate\Support\Carbon::parse($item->shift->jam_pulang)->format('H:i') }})</p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Tanggal Masuk</p>
            <p class="text-body-md font-semibold">{{ $item->tanggal_masuk->translatedFormat('d F Y') }}</p>
        </div>
    </div>

    {{-- Menampilkan informasi tambahan: No. HP, Alamat, dan Status Akun. --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5">
        <div>
            <p class="text-caption text-on-surface-variant mb-1">No. HP</p>
            <p class="text-body-md font-semibold">{{ $item->no_hp ?? '-' }}</p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Alamat</p>
            <p class="text-body-md font-semibold">{{ $item->alamat ?? '-' }}</p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Status Akun</p>
            <p class="text-body-md font-semibold">{{ ucfirst($item->user->status) }}</p>
        </div>
    </div>
</div>
@endsection