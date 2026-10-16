{{-- Menampilkan halaman daftar jabatan yang memuat pencarian, filter status, tabel data, dan navigasi halaman, serta akses menuju halaman tambah, edit, dan hapus jabatan. --}}
@extends('layouts.app')
@section('title', 'Jabatan')

@section('content')
{{-- Menampilkan judul halaman, breadcrumb, dan tombol untuk menuju halaman tambah jabatan baru. --}}
<x-page-header title="Jabatan" subtitle="Kelola daftar jabatan karyawan restoran"
    :breadcrumb="[['label' => 'Master Data'], ['label' => 'Jabatan']]">
    <x-slot:action>
        <a href="{{ route('jabatan.create') }}" class="bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
            <span class="material-symbols-outlined text-lg">add</span> Tambah Jabatan
        </a>
    </x-slot:action>
</x-page-header>

{{-- Menampilkan card pembungkus pencarian, filter, tabel, dan navigasi halaman daftar jabatan. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    {{-- Menyediakan pencarian berdasarkan nama jabatan dan filter berdasarkan status jabatan; hasil diperbarui otomatis ketika nilainya berubah. --}}
    <form method="GET" class="p-5 border-b border-outline-variant/20 flex flex-row flex-wrap gap-3">
        <div class="relative flex-1 min-w-[150px] md:max-w-md">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">search</span>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari jabatan..."
                class="w-full pl-10 pr-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all"
                onchange="this.form.submit()">
        </div>
        {{-- Menyediakan filter berdasarkan status jabatan (Aktif/Nonaktif). --}}
        <div class="relative shrink-0">
            <select name="status" onchange="this.form.submit()" class="appearance-none bg-none w-auto pl-4 pr-9 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
                <option value="">Status</option>
                <option value="aktif" @selected(request('status') === 'aktif')>Aktif</option>
                <option value="nonaktif" @selected(request('status') === 'nonaktif')>Nonaktif</option>
            </select>
            <span class="material-symbols-outlined text-[18px] text-on-surface-variant/50 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none">expand_more</span>
        </div>
    </form>

    {{-- Menampilkan daftar jabatan dalam bentuk tabel beserta jumlah karyawan, status, serta aksi edit dan hapus. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase w-16">No</th>
                    {{-- Menyediakan kolom yang dapat diurutkan berdasarkan nama jabatan, jumlah karyawan, dan status. --}}
                    <x-sortable-th field="nama_jabatan" label="Nama Jabatan" />
                    <x-sortable-th field="karyawan_count" label="Jumlah Karyawan" align="center" />
                    <x-sortable-th field="status" label="Status" />
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                {{-- Menampilkan setiap data jabatan sebagai satu baris tabel dengan nomor urut yang mengikuti halaman paginasi. --}}
                @forelse($jabatan as $item)
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-4 px-5 text-on-surface-variant">{{ $jabatan->firstItem() + $loop->index }}</td>
                        <td class="py-4 px-5 font-medium">{{ $item->nama_jabatan }}</td>
                        <td class="py-4 px-5 text-center">{{ $item->karyawan_count }}</td>
                        <td class="py-4 px-5">
                            {{-- Menampilkan badge status jabatan: hijau untuk Aktif dan abu-abu untuk Nonaktif. --}}
                            <span class="inline-flex px-2.5 py-1 rounded-full text-caption font-semibold {{ $item->status === 'aktif' ? 'bg-success-container text-success' : 'bg-surface-container-high text-on-surface-variant' }}">{{ ucfirst($item->status) }}</span>
                        </td>
                        <td class="py-4 px-5">
                            <div class="flex items-center justify-center gap-2">
                                {{-- Menampilkan tombol Edit untuk menuju halaman perubahan data jabatan. --}}
                                <a href="{{ route('jabatan.edit', $item) }}" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary hover:bg-surface-container-low">
                                    <span class="material-symbols-outlined text-[18px]">edit</span>
                                </a>
                                {{-- Menampilkan tombol Hapus dengan dialog konfirmasi (js-confirm-delete) sebelum data jabatan dihapus. --}}
                                <form method="POST" action="{{ route('jabatan.destroy', $item) }}" class="js-confirm-delete" data-confirm-text="Jabatan {{ $item->nama_jabatan }} akan dihapus.">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-error hover:bg-error-container">
                                        <span class="material-symbols-outlined text-[18px]">delete</span>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    {{-- Menampilkan tampilan khusus ketika data jabatan masih kosong. --}}
                    <tr>
                        <td colspan="5">
                            <x-empty-state icon="badge" title="Belum ada data jabatan" caption="Klik tombol Tambah Jabatan untuk mulai menambahkan data baru." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk data jabatan. --}}
    <x-pagination :paginator="$jabatan" item-label="jabatan" />
</div>
@endsection