{{-- Menampilkan halaman Riwayat Presensi yang memuat pencarian, filter tanggal dan status, tabel riwayat, serta navigasi halaman; admin melihat seluruh karyawan, sedangkan karyawan hanya melihat data sendiri. --}}
@extends('layouts.app')
@section('title', 'Riwayat Presensi')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb; subjudul menyesuaikan role karena admin melihat riwayat presensi seluruh karyawan. --}}
<x-page-header title="Riwayat Presensi" subtitle="{{ $role === 'admin' ? 'Riwayat presensi seluruh karyawan' : 'Riwayat presensi Anda' }}"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Riwayat Presensi']]" />

{{-- Menampilkan kartu informasi pembersihan foto berkala di atas tabel riwayat, hanya untuk admin. --}}
@if($role === 'admin' && !empty($ringkasanArsip))
    <x-info-arsip-foto :ringkasan="$ringkasanArsip" class="mb-4" />
@endif

{{-- Menampilkan card pembungkus filter, tabel, dan navigasi halaman riwayat presensi. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    {{-- Menyediakan pencarian, filter rentang tanggal (khusus desktop), dan filter berdasarkan status presensi; hasil diperbarui otomatis ketika nilainya berubah. --}}
    <form method="GET" class="p-5 border-b border-outline-variant/20 flex flex-row flex-wrap items-center gap-3">
        {{-- Menyediakan pencarian berdasarkan data presensi seperti nama karyawan atau tanggal. --}}
        <div class="relative flex-1 min-w-[150px] md:min-w-[200px] md:max-w-md">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">search</span>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari presensi..."
                onchange="this.form.submit()"
                class="w-full pl-10 pr-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all">
        </div>

        {{-- Menyediakan filter rentang tanggal (dari dan sampai) yang hanya tampil di desktop; di HP kolom pencarian sudah mencakup tanggal sehingga kedua input disembunyikan agar toolbar tetap ringkas. --}}
        <input type="date" name="dari" value="{{ request('dari') }}" class="hidden md:block px-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md"
            onchange="this.form.submit()">
        <input type="date" name="sampai" value="{{ request('sampai') }}" class="hidden md:block px-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md"
            onchange="this.form.submit()">

        {{-- Menyediakan filter berdasarkan status presensi; status Alpha ditampilkan dengan label "Tidak Presensi". --}}
        <div class="relative shrink-0">
            <select name="status" onchange="this.form.submit()" class="appearance-none bg-none w-auto pl-4 pr-9 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
                <option value="">Status</option>
                @foreach(['Hadir', 'Terlambat', 'Izin', 'Sakit', 'Cuti', 'Libur', 'Alpha'] as $s)
                    <option value="{{ $s }}" @selected(request('status') === $s)>{{ $s === 'Alpha' ? 'Tidak Presensi' : $s }}</option>
                @endforeach
            </select>
            <span class="material-symbols-outlined text-[18px] text-on-surface-variant/50 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none">expand_more</span>
        </div>

        {{-- Menampilkan tombol Reset ketika filter tanggal sedang aktif untuk mengembalikan tampilan ke semua data. --}}
        @if(request()->filled('dari') || request()->filled('sampai'))
            <a href="{{ route('presensi.riwayat') }}" class="inline-block px-4 py-2.5 rounded-full border border-outline-variant text-error text-body-md font-semibold hover:bg-error-container">Reset</a>
        @endif
    </form>

    {{-- Menampilkan daftar riwayat presensi dalam bentuk tabel beserta informasi tanggal, shift, jam masuk, jam pulang, status, dan tombol lihat detail. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase w-16">No</th>
                    {{-- Menyediakan kolom yang dapat diurutkan berdasarkan tanggal, nama (khusus admin), shift, jam masuk, jam pulang, dan status. --}}
                    <x-sortable-th field="tanggal" label="Tanggal" />
                    {{-- Menampilkan kolom Nama yang dapat diurutkan hanya untuk role admin. --}}
                    @if($role === 'admin')<x-sortable-th field="nama" label="Nama" />@endif
                    <x-sortable-th field="shift" label="Shift" />
                    <x-sortable-th field="jam_masuk" label="Jam Masuk" />
                    <x-sortable-th field="jam_pulang" label="Jam Pulang" />
                    <x-sortable-th field="status" label="Status" />
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                {{-- Menampilkan setiap data presensi sebagai satu baris tabel dengan nomor urut yang mengikuti halaman paginasi. --}}
                @forelse($presensi as $p)
                    @php
                        // Menentukan status masuk awal dengan membandingkan jam masuk aktual terhadap jam masuk shift yang berlaku pada baris presensi ini (snapshot shift presensi).
                        $jamMasukShift = $p->shift->jam_masuk ?? null;
                        $jamPulangShift = $p->shift->jam_pulang ?? null;
                        $masukAwal = $p->jam_masuk && $jamMasukShift
                            && $p->jam_masuk->format('H:i:s') < \Illuminate\Support\Carbon::parse($jamMasukShift)->format('H:i:s');
                        // Menentukan status pulang awal dari nilai pulang_awal yang dihitung di PresensiController::riwayat(), yaitu pulang lebih awal dari jam pulang shift atau dari jam selesai lembur yang sudah disetujui.
                        $pulangAwal = (bool) ($p->pulang_awal ?? false);
                    @endphp
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-4 px-5 text-on-surface-variant">{{ $presensi->firstItem() + $loop->index }}</td>
                        <td class="py-4 px-5">
                            {{ $p->tanggal->translatedFormat('d M Y') }}
                            {{-- Menampilkan jam ajuan izin/sakit berdurasi "Jam" di samping tanggal, khusus untuk baris "Sebagian Hari" (lihat $p->izin_jam_tampilan di controller). --}}
                            @if($p->izin_jam_tampilan)
                                @php $rentangJam = $p->izin_jam_tampilan->rentangJam(); @endphp
                                @if($rentangJam)
                                    <span class="block text-caption text-on-surface-variant">({{ $rentangJam['mulai'] }} &ndash; {{ $rentangJam['selesai'] }} WIB)</span>
                                @endif
                            @endif
                        </td>
                        @if($role === 'admin')<td class="py-4 px-5 font-medium">{{ $p->karyawan->user->nama }}</td>@endif
                        <td class="py-4 px-5">{{ $p->shift->nama_shift }}</td>
                        <td class="py-4 px-5">
                            {{-- Menampilkan jam masuk beserta penanda (Awal) ketika jam masuk lebih awal dari jam masuk shift. --}}
                            {{ $p->jam_masuk?->format('H:i') ?? '-' }}
                            @if($masukAwal)
                                <span class="ml-1 text-caption text-orange-600 font-semibold">(Awal)</span>
                            @endif
                        </td>
                        <td class="py-4 px-5">
                            {{-- Menampilkan jam pulang beserta penanda (Awal) ketika pulang lebih awal dari jadwal. --}}
                            {{ $p->jam_pulang?->format('H:i') ?? '-' }}
                            @if($pulangAwal)
                                <span class="ml-1 text-caption text-orange-600 font-semibold">(Awal)</span>
                            @endif
                        </td>
                        <td class="py-4 px-5">
                            {{-- Menampilkan badge status presensi utama; disembunyikan untuk baris "Sebagian Hari" yang tanggal presensinya belum tiba (lihat PresensiController::riwayat()). --}}
                            @if($p->status_tampilan)
                                <x-status-presensi :status="$p->status_tampilan" />
                            @endif
                            {{-- Menampilkan badge status Sebagian Hari berdampingan dengan badge status utama apabila tersedia. --}}
                            @if($p->status_sebagian_hari ?? null)
                                <div class="mt-1"><x-status-presensi :status="$p->status_sebagian_hari" /></div>
                            @endif
                        </td>
                        <td class="py-4 px-5 text-center">
                            {{-- Menampilkan tombol Lihat Detail untuk membuka halaman detail presensi. --}}
                            <a href="{{ route('presensi.riwayat.detail', $p) }}" title="Lihat Detail"
                                class="inline-flex items-center justify-center w-9 h-9 rounded-full text-primary hover:bg-primary-container/60 transition-all">
                                <span class="material-symbols-outlined text-[20px]">visibility</span>
                            </a>
                        </td>
                    </tr>
                @empty
                    {{-- Menampilkan tampilan khusus ketika data riwayat presensi masih kosong; jumlah kolom menyesuaikan role admin atau karyawan. --}}
                    <tr><td colspan="{{ $role === 'admin' ? 8 : 7 }}"><x-empty-state icon="event_busy" title="Belum ada riwayat presensi" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk data riwayat presensi. --}}
    <x-pagination :paginator="$presensi" item-label="presensi" />
</div>
@endsection