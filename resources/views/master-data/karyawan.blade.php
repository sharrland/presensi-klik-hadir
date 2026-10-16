{{-- Menampilkan halaman daftar karyawan yang memuat pencarian, filter jabatan dan status, tabel data, dan navigasi halaman, serta akses menuju halaman tambah, detail, edit, dan hapus karyawan. --}}
@extends('layouts.app')
@section('title', 'Data Karyawan')

@section('content')
{{-- Menampilkan judul halaman, breadcrumb, dan tombol untuk menuju halaman tambah karyawan baru. --}}
<x-page-header title="Data Karyawan" subtitle="Kelola data karyawan restoran"
    :breadcrumb="[['label' => 'Master Data'], ['label' => 'Data Karyawan']]">
    <x-slot:action>
        <a href="{{ route('karyawan.create') }}" class="bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
            <span class="material-symbols-outlined text-lg">person_add</span> Tambah Karyawan
        </a>
    </x-slot:action>
</x-page-header>

{{-- Menampilkan card pembungkus pencarian, filter, tabel, dan navigasi halaman daftar karyawan. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    {{-- Menyediakan pencarian berdasarkan nama karyawan, filter berdasarkan jabatan (khusus desktop), dan filter berdasarkan status akun; hasil diperbarui otomatis ketika nilainya berubah. --}}
    <form method="GET" class="p-5 border-b border-outline-variant/20 flex flex-row flex-wrap gap-3">
        <div class="relative flex-1 min-w-[150px] md:max-w-md">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">search</span>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari karyawan..."
                onchange="this.form.submit()"
                class="w-full pl-10 pr-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all">
        </div>
        {{-- Menyediakan filter berdasarkan jabatan dari daftar $jabatanList yang hanya tampil di desktop (class hidden md:block) agar toolbar di HP tetap ringkas, yaitu hanya kolom cari dan dropdown Status. --}}
        <select name="jabatan" onchange="this.form.submit()" class="hidden md:block min-w-[180px] px-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
            <option value="">Semua Jabatan</option>
            @foreach($jabatanList as $j)
                <option value="{{ $j->id_jabatan }}" @selected(request('jabatan') == $j->id_jabatan)>{{ $j->nama_jabatan }}</option>
            @endforeach
        </select>
        {{-- Menyediakan filter berdasarkan status akun karyawan (Aktif/Nonaktif). --}}
        <div class="relative shrink-0">
            <select name="status" onchange="this.form.submit()" class="appearance-none bg-none w-auto pl-4 pr-9 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
                <option value="">Status</option>
                <option value="aktif" @selected(request('status') === 'aktif')>Aktif</option>
                <option value="nonaktif" @selected(request('status') === 'nonaktif')>Nonaktif</option>
            </select>
            <span class="material-symbols-outlined text-[18px] text-on-surface-variant/50 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none">expand_more</span>
        </div>
    </form>

    {{-- Menampilkan daftar karyawan dalam bentuk tabel beserta informasi jabatan, shift, no. HP, status, dan aksi kelola data. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase w-16">No</th>
                    {{-- Menyediakan kolom yang dapat diurutkan berdasarkan nama, jabatan, shift, dan status. --}}
                    <x-sortable-th field="nama" label="Nama" />
                    <x-sortable-th field="jabatan" label="Jabatan" />
                    <x-sortable-th field="shift" label="Shift" />
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase">No. HP</th>
                    <x-sortable-th field="status" label="Status" />
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                {{-- Menampilkan setiap data karyawan sebagai satu baris tabel dengan nomor urut yang mengikuti halaman paginasi. --}}
                @forelse($karyawan as $item)
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-4 px-5 text-on-surface-variant">{{ $karyawan->firstItem() + $loop->index }}</td>
                        <td class="py-4 px-5 font-medium">
                            {{-- Menampilkan nama karyawan sebagai tautan ke halaman detail beserta username di bawahnya. --}}
                            <a href="{{ route('karyawan.show', $item) }}" class="hover:text-primary">{{ $item->user->nama }}</a>
                            <p class="text-caption text-on-surface-variant/70">{{ $item->user->username }}</p>
                        </td>
                        {{-- Menampilkan jabatan dan shift karyawan beserta no. HP dari data relasi jabatan, shift, dan karyawan (tanda "-" bila no. HP kosong). --}}
                        <td class="py-4 px-5">{{ $item->jabatan->nama_jabatan }}</td>
                        <td class="py-4 px-5">{{ $item->shift->nama_shift }}</td>
                        <td class="py-4 px-5">{{ $item->no_hp ?? '-' }}</td>
                        <td class="py-4 px-5">
                            {{-- Menampilkan badge status akun karyawan (dari data user): hijau untuk Aktif dan abu-abu untuk Nonaktif. --}}
                            <span class="inline-flex px-2.5 py-1 rounded-full text-caption font-semibold {{ $item->user->status === 'aktif' ? 'bg-success-container text-success' : 'bg-surface-container-high text-on-surface-variant' }}">{{ ucfirst($item->user->status) }}</span>
                        </td>
                        <td class="py-4 px-5">
                            <div class="flex items-center justify-center gap-2">
                                {{-- Menampilkan tombol aksi untuk melihat detail dan mengedit data karyawan. --}}
                                <a href="{{ route('karyawan.show', $item) }}" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary hover:bg-surface-container-low" title="Lihat detail">
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </a>
                                <a href="{{ route('karyawan.edit', $item) }}" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary hover:bg-surface-container-low" title="Edit">
                                    <span class="material-symbols-outlined text-[18px]">edit</span>
                                </a>
                                {{-- Menampilkan tombol Hapus dengan dialog konfirmasi (js-confirm-delete) sebelum data karyawan dihapus permanen. --}}
                                <form method="POST" action="{{ route('karyawan.destroy', $item) }}" class="js-confirm-delete inline-flex" data-confirm-text="Karyawan {{ $item->user->nama }} akan dihapus permanen. Tindakan ini hanya bisa dilakukan jika belum ada riwayat presensi/izin.">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-error hover:bg-error-container" title="Hapus">
                                        <span class="material-symbols-outlined text-[18px]">delete</span>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    {{-- Menampilkan tampilan khusus ketika data karyawan masih kosong. --}}
                    <tr><td colspan="7"><x-empty-state icon="groups" title="Belum ada data karyawan" caption="Klik tombol Tambah Karyawan untuk mulai menambahkan data baru." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk data karyawan. --}}
    <x-pagination :paginator="$karyawan" item-label="karyawan" />
</div>
@endsection