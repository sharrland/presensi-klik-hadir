{{-- Menampilkan halaman form koreksi manual data presensi karyawan oleh admin, berisi ringkasan data presensi saat ini dan form perubahan status, jam masuk, jam pulang, serta keterangan. --}}
@extends('layouts.app')
@section('title', 'Koreksi Presensi')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb navigasi Presensi > Riwayat Presensi > Detail > Koreksi. --}}
<x-page-header title="Koreksi Presensi" subtitle="Perbaiki data presensi karyawan secara manual"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Riwayat Presensi', 'url' => route('presensi.riwayat')], ['label' => 'Detail', 'url' => route('presensi.riwayat.detail', $presensi)], ['label' => 'Koreksi']]" />

{{-- Menampilkan card pembungkus informasi presensi dan form koreksi. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-6 sm:p-8">

    {{-- Menampilkan data identitas presensi (Nama, Shift, Tanggal) sebagai informasi saja yang tidak dapat diubah melalui halaman ini. --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-2 pb-6 mb-6 border-b border-outline-variant/20">
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Nama</p>
            <p class="text-body-md font-semibold">{{ $presensi->karyawan->user->nama ?? 'Karyawan Dihapus' }}</p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Shift</p>
            <p class="text-body-md font-semibold">{{ $presensi->shift->nama_shift ?? '-' }}</p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Tanggal</p>
            <p class="text-body-md font-semibold">{{ $presensi->tanggal->translatedFormat('d F Y') }}</p>
        </div>
    </div>

    {{-- Menampilkan Status, Jam Masuk, dan Jam Pulang saat ini sebagai informasi, dihitung dari sumber data yang sama dengan halaman Detail Presensi (PresensiController::dataDetailPresensi()) agar admin melihat konteks yang identik sebelum mengoreksi. --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-3 pb-6 mb-6 border-b border-outline-variant/20">
        <div>
            <p class="text-caption text-on-surface-variant mb-1">
                Status
                {{-- Menampilkan label status berdasarkan kondisi: "Sedang Berlangsung" atau "Status Akhir". --}}
                @if($sedangBerlangsung)
                    <span class="text-primary">(Sedang Berlangsung)</span>
                @else
                    <span class="text-on-surface-variant/70">(Status Akhir)</span>
                @endif
            </p>
            <div class="flex flex-wrap items-center gap-1.5">
                <x-status-presensi :status="$statusTampilan" />
                {{-- Menampilkan badge Sebagian Hari berdampingan dengan status utama apabila tersedia. --}}
                @if($statusSebagianHari)
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-caption font-semibold bg-[#f3e5f5] text-[#7b1fa2]">{{ $statusSebagianHari }}</span>
                @endif
            </div>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Jam Masuk</p>
            <p class="text-body-md font-semibold">{{ $presensi->jam_masuk?->format('H:i:s') ?? '-' }} {{ $presensi->jam_masuk ? 'WIB' : '' }}</p>
        </div>
        <div>
            <p class="text-caption text-on-surface-variant mb-1">Jam Pulang</p>
            <p class="text-body-md font-semibold">{{ $presensi->jam_pulang?->format('H:i:s') ?? '-' }} {{ $presensi->jam_pulang ? 'WIB' : '' }}</p>
        </div>
        {{-- Menampilkan keterangan tambahan ketika ada badge Sebagian Hari, yaitu bahwa badge dihitung otomatis dan tidak berubah melalui form koreksi ini. --}}
        @if($statusSebagianHari)
            <div class="sm:col-span-3">
                <p class="text-caption text-on-surface-variant/70">Badge "{{ $statusSebagianHari }}" dihitung otomatis dari data pengajuan Izin/Sakit yang disetujui, bukan dari kolom di bawah - tidak berubah lewat form ini.</p>
            </div>
        @endif
    </div>

    {{-- Menampilkan catatan informasi bahwa halaman ini dipakai untuk membetulkan kesalahan presensi, sedangkan foto dan lokasi GPS yang sudah tersimpan tidak dapat diubah. --}}
    <div class="bg-tertiary-container/40 border border-tertiary/20 rounded-xl px-4 py-3 mb-6 flex gap-3 items-start">
        <span class="material-symbols-outlined text-tertiary text-[20px] mt-0.5">info</span>
        <p class="text-caption text-on-tertiary-container">
            Gunakan halaman ini untuk membetulkan kesalahan presensi. Foto & lokasi GPS yang sudah tersimpan tidak dapat diubah dari sini.
        </p>
    </div>

    {{-- Menyediakan form koreksi presensi (route presensi.riwayat.update, method PUT) dengan konfirmasi (js-confirm-action): pengiriman ditahan sampai admin menekan "Ya, simpan" pada dialog SweetAlert2. --}}
    <form method="POST" action="{{ route('presensi.riwayat.update', $presensi) }}"
        class="js-confirm-action"
        data-confirm-title="Simpan koreksi presensi?"
        data-confirm-text="Perubahan ini akan langsung mengubah riwayat detail presensi karyawan ini."
        data-confirm-icon="warning"
        data-confirm-button-text="Ya, simpan"
        data-confirm-color="#0961d9">
        @csrf @method('PUT')

        {{-- Menyediakan input Status, Menit Terlambat, Jam Masuk, Jam Pulang, dan Keterangan Koreksi untuk memperbarui data presensi. --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Status <span class="text-error">*</span></label>
                {{-- Menentukan pilihan awal Status dari $statusTampilan (status yang sedang tampil di halaman Detail), bukan nilai mentah database, agar hasil simpan tanpa perubahan tetap konsisten dengan tampilan yang dilihat admin. --}}
                <select name="status" required class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('status') border-error @enderror">
                    @foreach($statusList as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $statusTampilan) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('status')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-body-md font-semibold mb-1.5">Menit Terlambat <span class="text-caption font-normal text-on-surface-variant/70">(opsional)</span></label>
                {{-- Menyediakan input Menit Terlambat yang bersifat opsional; ketika dikosongkan, nilainya menjadi 0 menit (lihat PresensiController::update()). --}}
                <input type="number" name="menit_terlambat" min="0" placeholder="0"
                    value="{{ old('menit_terlambat', $presensi->menit_terlambat) }}"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('menit_terlambat') border-error @enderror">
                @error('menit_terlambat')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                <p class="text-caption text-on-surface-variant/70 mt-1">Boleh dikosongkan kalau tidak ada keterlambatan.</p>
            </div>

            <div>
                <label class="block text-body-md font-semibold mb-1.5">Jam Masuk <span class="text-caption font-normal text-on-surface-variant/70">(format 24 jam / WIB)</span></label>
                {{-- Menyediakan input tanggal dan jam masuk sebagai dua field terpisah; jam berupa input teks berpola Jam:Menit (24 jam/WIB) agar tampil konsisten di semua browser tanpa bergantung locale, lalu digabung kembali di PresensiController::update(). Field dikunci bila presensi masuk sudah memiliki foto dan lokasi GPS. --}}
                <div class="grid grid-cols-2 gap-2">
                    <input type="date" name="jam_masuk_tanggal" @disabled($masukReadonly)
                        value="{{ old('jam_masuk_tanggal', optional($presensi->jam_masuk)->format('Y-m-d')) }}"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_masuk_tanggal') border-error @enderror @if($masukReadonly) opacity-60 cursor-not-allowed bg-surface-container-low @endif">
                    <input type="text" name="jam_masuk_jam" placeholder="Jam:Menit" inputmode="numeric" @disabled($masukReadonly)
                        pattern="([01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5"
                        value="{{ old('jam_masuk_jam', optional($presensi->jam_masuk)->format('H:i')) }}"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_masuk_jam') border-error @enderror @if($masukReadonly) opacity-60 cursor-not-allowed bg-surface-container-low @endif">
                </div>
                @error('jam_masuk_tanggal')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                @error('jam_masuk_jam')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                {{-- Menampilkan petunjuk jam masuk sesuai kondisi: dikunci karena presensi sudah tercatat, atau boleh dikosongkan bila karyawan memang tidak presensi masuk. --}}
                @if($masukReadonly)
                    <p class="text-caption text-on-surface-variant/70 mt-1">Karyawan sudah presensi masuk (foto & lokasi GPS tersimpan) - jam ini tidak bisa diubah dari sini.</p>
                @else
                    <p class="text-caption text-on-surface-variant/70 mt-1">Kosongkan jika karyawan memang tidak presensi masuk.</p>
                @endif
            </div>

            <div>
                <label class="block text-body-md font-semibold mb-1.5">Jam Pulang <span class="text-caption font-normal text-on-surface-variant/70">(format 24 jam / WIB)</span></label>
                {{-- Menyediakan input tanggal dan jam pulang dengan aturan yang sama; field dikunci bila presensi pulang sudah memiliki foto dan lokasi GPS. --}}
                <div class="grid grid-cols-2 gap-2">
                    <input type="date" name="jam_pulang_tanggal" @disabled($pulangReadonly)
                        value="{{ old('jam_pulang_tanggal', optional($presensi->jam_pulang)->format('Y-m-d')) }}"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_pulang_tanggal') border-error @enderror @if($pulangReadonly) opacity-60 cursor-not-allowed bg-surface-container-low @endif">
                    <input type="text" name="jam_pulang_jam" placeholder="Jam:Menit" inputmode="numeric" @disabled($pulangReadonly)
                        pattern="([01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5"
                        value="{{ old('jam_pulang_jam', optional($presensi->jam_pulang)->format('H:i')) }}"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_pulang_jam') border-error @enderror @if($pulangReadonly) opacity-60 cursor-not-allowed bg-surface-container-low @endif">
                </div>
                @error('jam_pulang_tanggal')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                @error('jam_pulang_jam')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                {{-- Menampilkan petunjuk jam pulang sesuai kondisi: dikunci karena presensi sudah tercatat, atau boleh dikosongkan bila karyawan memang tidak presensi pulang. --}}
                @if($pulangReadonly)
                    <p class="text-caption text-on-surface-variant/70 mt-1">Karyawan sudah presensi pulang (foto & lokasi GPS tersimpan) - jam ini tidak bisa diubah dari sini.</p>
                @else
                    <p class="text-caption text-on-surface-variant/70 mt-1">Kosongkan jika karyawan memang tidak presensi pulang.</p>
                @endif
            </div>

            {{-- Menyediakan input Keterangan Koreksi dengan nilai awal berupa keterangan manual bila sudah pernah diisi, atau keterangan otomatis ($keteranganOtomatis) yang sama dengan Detail Presensi; bila dikosongkan lalu disimpan, PresensiController::update() mengisinya ulang secara otomatis sesuai hasil koreksi. --}}
            <div class="md:col-span-2">
                <label class="block text-body-md font-semibold mb-1.5">Keterangan Koreksi <span class="text-caption font-normal text-on-surface-variant/70">(opsional)</span></label>
                <textarea name="keterangan" rows="3"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('keterangan') border-error @enderror">{{ old('keterangan', $presensi->keterangan ?: $keteranganOtomatis) }}</textarea>
                @error('keterangan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                <p class="text-caption text-on-surface-variant/70 mt-1">Kosongkan untuk memakai keterangan otomatis yang menyesuaikan status &amp; jam hasil koreksi di atas.</p>
            </div>
        </div>

        {{-- Menampilkan tombol aksi untuk membatalkan koreksi dan kembali ke halaman detail, atau menyimpan koreksi presensi. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('presensi.riwayat.detail', $presensi) }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan Koreksi</button>
        </div>
    </form>
</div>
@endsection