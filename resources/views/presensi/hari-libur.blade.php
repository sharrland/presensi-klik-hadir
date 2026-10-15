{{-- Menampilkan halaman daftar hari libur yang memuat pencarian, filter jenis libur, tabel data, dan navigasi halaman, serta akses menuju halaman tambah dan detail hari libur. --}}
@extends('layouts.app')
@section('title', 'Hari Libur')

@section('content')
{{-- Menampilkan judul halaman, breadcrumb, dan tombol untuk menuju halaman tambah hari libur baru. --}}
<x-page-header title="Hari Libur" subtitle="Kelola data hari libur nasional maupun libur karyawan"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Hari Libur']]">
    <x-slot:action>
        <a href="{{ route('hari-libur.create') }}" class="bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
            <span class="material-symbols-outlined text-lg">add</span> Tambah Hari Libur
        </a>
    </x-slot:action>
</x-page-header>

{{-- Menampilkan card pembungkus pencarian, filter, tabel, dan navigasi halaman daftar hari libur. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    {{-- Menyediakan pencarian berdasarkan data hari libur dan filter berdasarkan jenis libur; hasil diperbarui otomatis ketika nilainya berubah. --}}
    <form method="GET" class="p-5 border-b border-outline-variant/20 flex flex-row flex-wrap gap-3">
        <div class="relative flex-1 min-w-[150px] md:max-w-md">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">search</span>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari libur..."
                class="w-full pl-10 pr-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all"
                onchange="this.form.submit()">
        </div>
        {{-- Menyediakan filter berdasarkan jenis libur dari daftar $jenisList. --}}
        <select name="jenis_libur" onchange="this.form.submit()" class="shrink-0 min-w-[130px] sm:min-w-[190px] px-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
            <option value="">Jenis Libur</option>
            @foreach($jenisList as $j)
                <option value="{{ $j }}" @selected(request('jenis_libur') === $j)>{{ $j }}</option>
            @endforeach
        </select>
    </form>

    {{-- Menampilkan daftar hari libur dalam bentuk tabel beserta informasi pola, jenis, dan karyawan terkait. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase w-16">No</th>
                    {{-- Menyediakan kolom yang dapat diurutkan berdasarkan tanggal mulai, jenis libur, dan karyawan. --}}
                    <x-sortable-th field="tanggal_mulai" label="Pola & Tanggal" />
                    <x-sortable-th field="jenis_libur" label="Jenis Libur" />
                    <x-sortable-th field="karyawan" label="Karyawan" />
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase">Keterangan</th>
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                {{-- Menampilkan setiap data hari libur sebagai satu baris tabel dengan nomor urut yang mengikuti halaman paginasi. --}}
                @forelse($hariLibur as $item)
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-4 px-5 text-on-surface-variant">{{ $hariLibur->firstItem() + $loop->index }}</td>
                        <td class="py-4 px-5 font-medium">
                            <div class="text-body-sm">{{ $item->labelPola() }}</div>
                            {{-- Menampilkan rentang berlaku di bawah pola libur ketika hari libur menggunakan pola hari mingguan. --}}
                            @if($item->isHariMingguan())
                                <div class="text-caption text-on-surface-variant/70 mt-0.5">{{ $item->labelRentangMingguan() }}</div>
                            @endif
                        </td>
                        <td class="py-4 px-5">
                            <span class="inline-flex px-2.5 py-1 rounded-full text-caption font-semibold bg-secondary-container text-on-secondary-container">{{ $item->jenis_libur }}</span>
                        </td>
                        <td class="py-4 px-5">
                            {{-- Menampilkan nama karyawan terkait, atau label "Semua Karyawan" ketika hari libur berlaku untuk seluruh karyawan. --}}
                            @if($item->id_karyawan)
                                {{ $item->karyawan->user->nama }}
                            @else
                                <span class="text-on-surface-variant italic">Semua Karyawan</span>
                            @endif
                        </td>
                        {{-- Menampilkan keterangan hari libur, atau tanda "-" ketika keterangan kosong. --}}
                        <td class="py-4 px-5 text-on-surface-variant">{{ $item->keterangan ?: '-' }}</td>
                        <td class="py-4 px-5">
                            <div class="flex items-center justify-center gap-2">
                                {{-- Menampilkan tombol Lihat Detail; aksi Edit dan Hapus berada di halaman detail (hari-libur-detail.blade.php) dan hanya tersedia di sana selagi hari libur belum sepenuhnya terjadi. --}}
                                <a href="{{ route('hari-libur.show', $item) }}" title="Lihat Detail" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary hover:bg-surface-container-low">
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    {{-- Menampilkan tampilan khusus ketika data hari libur masih kosong. --}}
                    <tr>
                        <td colspan="6">
                            <x-empty-state icon="event_busy" title="Belum ada data hari libur" caption="Klik tombol Tambah Hari Libur untuk mulai menambahkan data baru." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk data hari libur. --}}
    <x-pagination :paginator="$hariLibur" item-label="hari libur" />
</div>
@endsection