{{-- Menampilkan halaman form edit pengajuan lembur milik karyawan. --}}
@extends('layouts.app')
@section('title', 'Edit Pengajuan Lembur')

@section('content')
{{-- Menampilkan judul halaman beserta navigasi breadcrumb untuk perubahan pengajuan lembur. --}}
<x-page-header title="Edit Pengajuan Lembur" subtitle="Perbarui data pengajuan lembur"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Pengajuan', 'url' => route('izin.index')], ['label' => 'Edit Lembur']]" />

{{-- Menyiapkan data shift, jam lembur awal, dan peta shift karyawan yang dibutuhkan oleh form perubahan lembur. --}}
@php
    // Menyusun data shift menjadi format JSON untuk dipakai oleh komponen Alpine.js di sisi frontend.
    $shiftsJson = $shiftList->map(fn ($s) => [
        'id_shift' => $s->id_shift,
        'nama_shift' => $s->nama_shift,
        'jam_masuk' => \Illuminate\Support\Carbon::parse($s->jam_masuk)->format('H:i'),
        'jam_pulang' => \Illuminate\Support\Carbon::parse($s->jam_pulang)->format('H:i'),
    ]);

    // Mengambil jam mulai dan jam selesai lembur yang tersimpan untuk nilai awal form.
    $jamMulaiAwal = $item->jam_mulai ? \Illuminate\Support\Carbon::parse($item->jam_mulai)->format('H:i') : null;
    $jamSelesaiAwal = $item->jam_selesai ? \Illuminate\Support\Carbon::parse($item->jam_selesai)->format('H:i') : null;

    // Menyusun peta id_karyawan ke id_shift agar kolom Shift (read-only) otomatis terisi sesuai shift tetap karyawan saat Karyawan dipilih.
    $shiftKaryawanMap = $karyawan->mapWithKeys(fn ($k) => [$k->id_karyawan => $k->id_shift]);
@endphp

{{-- Menampilkan wadah utama yang memuat form perubahan pengajuan lembur. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan input untuk proses pembaruan data pengajuan lembur; perilaku form dikendalikan oleh komponen Alpine.js lemburForm. --}}
    <form method="POST" action="{{ route('izin.update', $item) }}"
        x-data="lemburForm({{ Js::from($shiftsJson) }}, '{{ old('id_shift', $item->id_shift) }}', {{ Js::from($shiftKaryawanMap) }})">
        @csrf @method('PUT')
        {{-- Menyimpan ID shift pada input tersembunyi yang nilainya mengikuti shift karyawan terpilih. --}}
        <input type="hidden" name="id_shift" :value="idShift">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            {{-- Menyediakan pilihan karyawan dengan pencarian nama, dengan nilai awal dari data pengajuan; shift otomatis menyesuaikan ketika karyawan dipilih. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Karyawan <span class="text-error">*</span></label>
                <x-searchable-select
                    name="id_karyawan"
                    ref="selectKaryawan"
                    :items="$karyawan->map(fn ($k) => ['value' => $k->id_karyawan, 'label' => $k->user->nama])"
                    :selected="old('id_karyawan', $item->id_karyawan)"
                    placeholder="Pilih karyawan"
                    search-placeholder="Cari nama karyawan..."
                    @searchable-select-change="setShiftDariKaryawan($event.detail.value)" />
                @error('id_karyawan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
            {{-- Menampilkan shift karyawan terpilih secara read-only beserta pesan kesalahan validasi. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Shift</label>
                <div class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-low text-body-md text-on-surface-variant truncate" x-text="shiftLabel"></div>
                <p class="text-caption text-on-surface-variant mt-1">Otomatis mengikuti shift tetap Karyawan yang dipilih.</p>
                @error('id_shift')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>

            {{-- Menyediakan input tanggal lembur dan jam mulai lembur dengan nilai awal dari data pengajuan. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Tanggal Lembur <span class="text-error">*</span></label>
                <input type="date" name="tanggal_lembur" value="{{ old('tanggal_lembur', $item->tanggal_mulai->toDateString()) }}" required
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('tanggal_lembur') border-error @enderror">
                @error('tanggal_lembur')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Mulai Lembur (WIB) <span class="text-error">*</span></label>
                <input type="text" name="mulai_lembur" placeholder="jam:menit" inputmode="numeric" required
                    pattern="([01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5"
                    value="{{ old('mulai_lembur', $jamMulaiAwal) }}"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('mulai_lembur') border-error @enderror">
                @error('mulai_lembur')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>

            {{-- Menyediakan input jam selesai lembur dan alasan lembur dengan nilai awal dari data pengajuan. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Selesai Lembur (WIB) <span class="text-error">*</span></label>
                <input type="text" name="selesai_lembur" placeholder="jam:menit" inputmode="numeric" required
                    pattern="([01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5"
                    value="{{ old('selesai_lembur', $jamSelesaiAwal) }}"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('selesai_lembur') border-error @enderror">
                @error('selesai_lembur')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Alasan</label>
                <textarea name="alasan" rows="1" placeholder="Jelaskan alasan/keperluan lembur ini"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">{{ old('alasan', $item->alasan) }}</textarea>
                @error('alasan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
        {{-- Menampilkan tombol/aksi untuk membatalkan atau menyimpan perubahan pengajuan lembur. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('izin.show', $item) }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan Perubahan</button>
        </div>
    </form>
</div>
@endsection