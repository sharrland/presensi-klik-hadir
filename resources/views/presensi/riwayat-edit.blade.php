{{-- Menampilkan halaman form koreksi manual data presensi karyawan oleh admin. --}}
@extends('layouts.app')
@section('title', 'Koreksi Presensi')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb navigasi Presensi > Riwayat Presensi > Detail > Koreksi. --}}
<x-page-header title="Koreksi Presensi" subtitle="Perbaiki data presensi karyawan secara manual"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Riwayat Presensi', 'url' => route('presensi.riwayat')], ['label' => 'Detail', 'url' => route('presensi.riwayat.detail', $presensi)], ['label' => 'Koreksi']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-6 sm:p-8">

    {{-- Menampilkan data identitas presensi (Nama, Shift, Tanggal) sebagai informasi saja, tidak bisa diubah lewat halaman ini. --}}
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

    {{-- Menampilkan Status, Jam Masuk, dan Jam Pulang saat ini (data ini murni tampilan, diubahnya lewat form
         di bawah). Dihitung dari sumber yang SAMA PERSIS dengan halaman Detail Presensi
         (PresensiController::dataDetailPresensi(), satu sumber data) supaya admin melihat konteks yang
         identik sebelum mengoreksi, bukan cuma kolom mentah di database. --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-3 pb-6 mb-6 border-b border-outline-variant/20">
        <div>
            <p class="text-caption text-on-surface-variant mb-1">
                Status
                @if($sedangBerlangsung)
                    <span class="text-primary">(Sedang Berlangsung)</span>
                @else
                    <span class="text-on-surface-variant/70">(Status Akhir)</span>
                @endif
            </p>
            <div class="flex flex-wrap items-center gap-1.5">
                <x-status-presensi :status="$statusTampilan" />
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
        {{-- Menampilkan keterangan tambahan ketika ada badge Izin Sebagian Hari, menjelaskan bahwa badge ini
             dihitung otomatis dan tidak berubah lewat form koreksi ini. --}}
        @if($statusSebagianHari)
            <div class="sm:col-span-3">
                <p class="text-caption text-on-surface-variant/70">Badge "{{ $statusSebagianHari }}" dihitung otomatis dari data pengajuan Izin/Sakit yang disetujui, bukan dari kolom di bawah - tidak berubah lewat form ini.</p>
            </div>
        @endif
    </div>

    <div class="bg-tertiary-container/40 border border-tertiary/20 rounded-xl px-4 py-3 mb-6 flex gap-3 items-start">
        <span class="material-symbols-outlined text-tertiary text-[20px] mt-0.5">info</span>
        <p class="text-caption text-on-tertiary-container">
            Gunakan halaman ini untuk membetulkan kesalahan presensi. Foto & lokasi GPS yang sudah tersimpan tidak dapat diubah dari sini.
        </p>
    </div>

    {{-- Menyediakan form koreksi presensi dengan konfirmasi (class js-confirm-action, lihat
         public/assets/js/app.js): submit form ditahan dulu, admin harus menekan "Ya, simpan" di dialog
         SweetAlert2 sebelum riwayat presensi ini benar-benar berubah. --}}
    <form method="POST" action="{{ route('presensi.riwayat.update', $presensi) }}"
        class="js-confirm-action"
        data-confirm-title="Simpan koreksi presensi?"
        data-confirm-text="Perubahan ini akan langsung mengubah riwayat detail presensi karyawan ini."
        data-confirm-icon="warning"
        data-confirm-button-text="Ya, simpan"
        data-confirm-color="#0961d9">
        @csrf @method('PUT')

        {{-- Menyediakan input Status dan Menit Terlambat untuk koreksi presensi. --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Status <span class="text-error">*</span></label>
                {{-- Menentukan pilihan default = $statusTampilan (status yang SEDANG TAMPIL di halaman
                     Detail), bukan $presensi->status mentah, agar kalau admin langsung klik "Simpan
                     Koreksi" tanpa mengubah apa pun, hasilnya tetap konsisten dengan apa yang ia lihat di
                     Detail (mis. baris yang tampil "Tidak Presensi" karena shift sudah berakhir tanpa
                     presensi pulang akan ikut tersimpan sebagai 'Alpha', bukan diam-diam tetap
                     'Hadir'/'Terlambat' di database). --}}
                <select name="status" required class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('status') border-error @enderror">
                    @foreach($statusList as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $statusTampilan) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('status')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-body-md font-semibold mb-1.5">Menit Terlambat <span class="text-caption font-normal text-on-surface-variant/70">(opsional)</span></label>
                {{-- Menentukan nilai default 0 menit ketika field ini dikosongkan (lihat
                     PresensiController::update()) - bukan lagi field wajib. --}}
                <input type="number" name="menit_terlambat" min="0" placeholder="0"
                    value="{{ old('menit_terlambat', $presensi->menit_terlambat) }}"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('menit_terlambat') border-error @enderror">
                @error('menit_terlambat')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                <p class="text-caption text-on-surface-variant/70 mt-1">Boleh dikosongkan kalau tidak ada keterlambatan.</p>
            </div>

            {{-- Menyediakan input Jam Masuk dan Jam Pulang. Sisi yang sudah punya foto (karyawan sudah
                 melakukan presensi lewat aplikasi, lengkap dengan foto & lokasi GPS) dikunci Read-only,
                 tidak bisa diubah dari halaman ini, sejalan dengan catatan info di atas. Sisi yang belum
                 punya foto (mis. karyawan lupa presensi pulang) tetap bisa diisi/diubah seperti biasa. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Jam Masuk <span class="text-caption font-normal text-on-surface-variant/70">(format 24 jam / WIB)</span></label>
                {{-- Menentukan input Tanggal & Jam sebagai 2 field terpisah, BUKAN satu
                     <input type="datetime-local">: picker datetime-local bawaan browser menampilkan
                     AM/PM mengikuti locale OS pengguna, bukan locale halaman, sehingga tidak bisa
                     dipaksa format 24 jam/WIB secara konsisten lintas browser. Input jamnya berupa
                     input teks polos berpola Jam:Menit agar format 24 jam selalu tampil apa adanya
                     tanpa bergantung locale sama sekali - digabung kembali di
                     PresensiController::update(). --}}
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
                @if($masukReadonly)
                    <p class="text-caption text-on-surface-variant/70 mt-1">Karyawan sudah presensi masuk (foto & lokasi GPS tersimpan) - jam ini tidak bisa diubah dari sini.</p>
                @else
                    <p class="text-caption text-on-surface-variant/70 mt-1">Kosongkan jika karyawan memang tidak presensi masuk.</p>
                @endif
            </div>

            <div>
                <label class="block text-body-md font-semibold mb-1.5">Jam Pulang <span class="text-caption font-normal text-on-surface-variant/70">(format 24 jam / WIB)</span></label>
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
                @if($pulangReadonly)
                    <p class="text-caption text-on-surface-variant/70 mt-1">Karyawan sudah presensi pulang (foto & lokasi GPS tersimpan) - jam ini tidak bisa diubah dari sini.</p>
                @else
                    <p class="text-caption text-on-surface-variant/70 mt-1">Kosongkan jika karyawan memang tidak presensi pulang.</p>
                @endif
            </div>

            {{-- Menyediakan input Keterangan Koreksi. --}}
            <div class="md:col-span-2">
                <label class="block text-body-md font-semibold mb-1.5">Keterangan Koreksi <span class="text-caption font-normal text-on-surface-variant/70">(opsional)</span></label>
                {{-- Menentukan nilai default: kolom keterangan mentah jika sudah pernah diisi manual, atau
                     kalimat otomatis yang sama dengan Detail Presensi ($keteranganOtomatis) jika kolom
                     mentah masih kosong, agar admin tidak melihat kotak kosong padahal Detail sudah
                     menampilkan kalimat lengkap. Jika dikosongkan lalu disimpan, PresensiController::update()
                     akan mengisinya ulang secara otomatis dengan kalimat yang sudah menyesuaikan
                     status/jam/menit terlambat hasil koreksi ini, bukan kalimat lama sebelum dikoreksi. --}}
                <textarea name="keterangan" rows="3"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('keterangan') border-error @enderror">{{ old('keterangan', $presensi->keterangan ?: $keteranganOtomatis) }}</textarea>
                @error('keterangan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                <p class="text-caption text-on-surface-variant/70 mt-1">Kosongkan untuk memakai keterangan otomatis yang menyesuaikan status &amp; jam hasil koreksi di atas.</p>
            </div>
        </div>

        {{-- Menampilkan tombol aksi untuk membatalkan atau menyimpan koreksi presensi. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('presensi.riwayat.detail', $presensi) }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan Koreksi</button>
        </div>
    </form>
</div>
@endsection