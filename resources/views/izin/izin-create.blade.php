{{-- Menampilkan halaman pengajuan izin/sakit/cuti untuk karyawan. --}}
@extends('layouts.app')
@section('title', 'Ajukan Izin')

@section('content')
<x-page-header title="Ajukan Izin" subtitle="Ajukan izin, sakit, atau cuti kepada admin"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Pengajuan', 'url' => route('izin.index')], ['label' => 'Ajukan']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan input untuk proses pengajuan izin/sakit/cuti baru. --}}
    <form method="POST" action="{{ route('izin.store') }}" enctype="multipart/form-data"
        x-data="izinForm('{{ old('tanggal_mulai') }}', '{{ old('tanggal_selesai') }}', '{{ old('jenis') }}', '{{ old('durasi') }}')">
        @csrf
        <div class="space-y-5">
            {{-- Menyediakan input jenis ajuan dan durasi izin. --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Jenis Ajuan <span class="text-error">*</span></label>
                    <select name="jenis" x-model="jenis" @change="onJenisBerubah()" required
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jenis') border-error @enderror">
                        <option value="">Pilih Jenis</option>
                        @foreach(['Izin', 'Sakit', 'Cuti'] as $j)
                            <option value="{{ $j }}">{{ $j }}</option>
                        @endforeach
                    </select>
                    @error('jenis')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Durasi Izin <span class="text-error">*</span></label>
                    <select name="durasi" x-model="durasi" required
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('durasi') border-error @enderror">
                        <option value="">Pilih Durasi Izin</option>
                        <option value="Hari">Sehari Penuh</option>
                        <option value="Jam" :disabled="isCuti">Beberapa Jam</option>
                    </select>
                    <p class="text-caption text-on-surface-variant mt-1" x-show="isCuti" x-cloak>Cuti hanya bisa diajukan untuk sehari penuh (atau lebih).</p>
                    @error('durasi')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- Menyediakan input tanggal mulai dan tanggal selesai pengajuan. --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Tanggal Mulai <span class="text-error">*</span></label>
                    <input type="date" name="tanggal_mulai" x-model="mulai" required
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('tanggal_mulai') border-error @enderror">
                    @error('tanggal_mulai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Tanggal Selesai <span class="text-error">*</span></label>
                    <input type="date" name="tanggal_selesai" x-model="selesai" :readonly="isJam" required
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('tanggal_selesai') border-error @enderror">
                    <p class="text-caption text-on-surface-variant mt-1" x-show="isJam" x-cloak>Durasi Beberapa Jam hanya untuk satu tanggal, mengikuti Tanggal Mulai.</p>
                    @error('tanggal_selesai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="text-caption text-on-surface-variant" x-show="jumlahHari && !isJam" x-cloak>Total pengajuan: <span x-text="jumlahHari" class="font-semibold"></span> hari</p>

            {{-- Menampilkan tampilan khusus ketika durasi izin dipilih Beberapa Jam. --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5" x-show="isJam" x-cloak
                x-init="$watch('isJam', v => { if (v) selesai = mulai; }); $watch('mulai', v => { if (isJam) selesai = v; })">
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Jam Mulai (WIB) <span class="text-error">*</span></label>
                    <input type="text" name="jam_mulai" placeholder="Jam:Menit" inputmode="numeric"
                        pattern="([01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5"
                        value="{{ old('jam_mulai') }}"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_mulai') border-error @enderror">
                    @error('jam_mulai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Jam Selesai (WIB) <span class="text-error">*</span></label>
                    <input type="text" name="jam_selesai" placeholder="Jam:Menit" inputmode="numeric"
                        pattern="([01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5"
                        value="{{ old('jam_selesai') }}"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_selesai') border-error @enderror">
                    @error('jam_selesai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- Menyediakan input unggah bukti pendukung pengajuan. Tombol "Choose File", nama file yang dipilih, dan tombol hapus
                 ditampilkan SEJAJAR (satu baris) di dalam satu kotak form bukti yang sama. Tombol dibuat kustom (bukan mengandalkan
                 gaya default browser pada input file) supaya tampilannya konsisten sejajar di semua browser. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Bukti (Foto/File)</label>
                <div class="flex items-center gap-2 px-2.5 py-2 rounded-lg border border-outline-variant bg-surface-container-lowest @error('bukti') border-error @enderror">
                    <button type="button" @click="$refs.buktiInput.click()"
                        class="shrink-0 px-3 py-1.5 rounded-md bg-primary-container text-on-primary-container text-body-md font-semibold hover:shadow-sm transition-all">
                        Choose File
                    </button>
                    <span class="flex-1 min-w-0 truncate text-body-md" :class="buktiNama ? 'text-on-surface' : 'text-on-surface-variant'"
                        x-text="buktiNama || 'Belum ada file dipilih'"></span>
                    <input type="file" name="bukti" x-ref="buktiInput" accept=".jpg,.jpeg,.png,.pdf"
                        @change="buktiNama = $event.target.files[0]?.name || ''" class="hidden">
                    <button type="button" x-show="buktiNama" x-cloak title="Hapus file"
                        @click="buktiNama = ''; $refs.buktiInput.value = ''"
                        class="shrink-0 w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-on-surface-variant hover:bg-error-container hover:text-error hover:border-error transition-all">
                        <span class="material-symbols-outlined text-lg">close</span>
                    </button>
                </div>
                <p class="text-caption text-on-surface-variant mt-1">Format JPG, PNG, atau PDF, maksimal 5MB.</p>
                @error('bukti')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>

            {{-- Menyediakan input alasan pengajuan izin/sakit/cuti. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Alasan</label>
                <textarea name="alasan" rows="4" placeholder="Jelaskan alasan pengajuan Anda"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">{{ old('alasan') }}</textarea>
            </div>
        </div>
        {{-- Menampilkan tombol/aksi untuk membatalkan atau mengirim pengajuan. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('izin.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Kirim Pengajuan</button>
        </div>
    </form>
</div>
@endsection