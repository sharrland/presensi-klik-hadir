{{-- Menampilkan halaman daftar shift yang memuat pencarian, filter status, tabel data, dan navigasi halaman, serta akses menuju halaman tambah, edit, dan hapus shift. --}}
@extends('layouts.app')
@section('title', 'Shift')

@section('content')
{{-- Menampilkan judul halaman, breadcrumb, dan tombol untuk menuju halaman tambah shift baru. --}}
<x-page-header title="Shift" subtitle="Kelola jadwal shift kerja karyawan"
    :breadcrumb="[['label' => 'Master Data'], ['label' => 'Shift']]">
    <x-slot:action>
        <a href="{{ route('shift.create') }}" class="bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
            <span class="material-symbols-outlined text-lg">add</span> Tambah Shift
        </a>
    </x-slot:action>
</x-page-header>

{{-- Menampilkan card pembungkus pencarian, filter, tabel, dan navigasi halaman daftar shift. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    {{-- Menyediakan pencarian berdasarkan nama shift dan filter berdasarkan status shift; hasil diperbarui otomatis ketika nilainya berubah. --}}
    <form method="GET" class="p-5 border-b border-outline-variant/20 flex flex-row flex-wrap gap-3">
        <div class="relative flex-1 min-w-[150px] md:max-w-md">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">search</span>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari shift..."
                class="w-full pl-10 pr-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all"
                onchange="this.form.submit()">
        </div>
        {{-- Menyediakan filter berdasarkan status shift (Aktif/Nonaktif). --}}
        <div class="relative shrink-0">
            <select name="status" onchange="this.form.submit()" class="appearance-none bg-none w-auto pl-4 pr-9 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
                <option value="">Status</option>
                <option value="aktif" @selected(request('status') === 'aktif')>Aktif</option>
                <option value="nonaktif" @selected(request('status') === 'nonaktif')>Nonaktif</option>
            </select>
            <span class="material-symbols-outlined text-[18px] text-on-surface-variant/50 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none">expand_more</span>
        </div>
    </form>

    {{-- Menampilkan daftar shift dalam bentuk tabel beserta informasi jam kerja, buffer/toleransi, jumlah karyawan, dan aksi kelola data. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase w-16">No</th>
                    {{-- Menyediakan kolom yang dapat diurutkan berdasarkan nama shift, jam masuk, jam pulang, dan status. --}}
                    <x-sortable-th field="nama_shift" label="Nama Shift" />
                    <x-sortable-th field="jam_masuk" label="Jam Masuk (WIB)" />
                    <x-sortable-th field="jam_pulang" label="Jam Pulang (WIB)" />
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase">Buffer Awal/Akhir/Toleransi</th>
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase">Karyawan</th>
                    <x-sortable-th field="status" label="Status" />
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                {{-- Menampilkan setiap data shift sebagai satu baris tabel dengan nomor urut yang mengikuti halaman paginasi. --}}
                @forelse($shift as $item)
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-4 px-5 text-on-surface-variant">{{ $shift->firstItem() + $loop->index }}</td>
                        <td class="py-4 px-5 font-medium">
                            {{ $item->nama_shift }}
                        </td>
                        {{-- Menampilkan jam masuk dan jam pulang shift dalam format H:i (WIB). --}}
                        <td class="py-4 px-5">{{ \Illuminate\Support\Carbon::parse($item->jam_masuk)->format('H:i') }}</td>
                        <td class="py-4 px-5">{{ \Illuminate\Support\Carbon::parse($item->jam_pulang)->format('H:i') }}</td>
                        <td class="py-4 px-5 text-caption text-on-surface-variant">
                            {{-- Menampilkan buffer awal, buffer akhir, dan toleransi keterlambatan dalam menit; toleransi kosong atau 0 ditampilkan sebagai "tanpa batas". --}}
                            {{ $item->buffer_awal ?? 0 }} mnt / {{ $item->buffer_akhir ?? 0 }} mnt / {{ $item->toleransi ? $item->toleransi . ' mnt' : 'tanpa batas' }}
                        </td>
                        {{-- Menampilkan jumlah karyawan yang memakai shift ini. --}}
                        <td class="py-4 px-5">{{ $item->karyawan_count }}</td>
                        <td class="py-4 px-5">
                            {{-- Menampilkan badge status shift: hijau untuk Aktif dan abu-abu untuk Nonaktif. --}}
                            <span class="inline-flex px-2.5 py-1 rounded-full text-caption font-semibold {{ $item->status === 'aktif' ? 'bg-success-container text-success' : 'bg-surface-container-high text-on-surface-variant' }}">{{ ucfirst($item->status) }}</span>
                        </td>
                        <td class="py-4 px-5">
                            <div class="flex items-center justify-center gap-2">
                                {{-- Menampilkan tombol Edit untuk menuju halaman perubahan data shift. --}}
                                <a href="{{ route('shift.edit', $item) }}" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary hover:bg-surface-container-low">
                                    <span class="material-symbols-outlined text-[18px]">edit</span>
                                </a>
                                {{-- Menampilkan tombol Hapus dengan dialog konfirmasi (js-confirm-delete) sebelum data shift dihapus. --}}
                                <form method="POST" action="{{ route('shift.destroy', $item) }}" class="js-confirm-delete" data-confirm-text="Shift {{ $item->nama_shift }} akan dihapus.">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-error hover:bg-error-container">
                                        <span class="material-symbols-outlined text-[18px]">delete</span>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    {{-- Menampilkan tampilan khusus ketika data shift masih kosong. --}}
                    <tr><td colspan="8"><x-empty-state icon="schedule" title="Belum ada data shift" caption="Klik tombol Tambah Shift untuk mulai menambahkan data baru." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk data shift. --}}
    <x-pagination :paginator="$shift" item-label="shift" />
</div>
@endsection