{{-- Menampilkan halaman edit pengajuan izin/sakit/cuti milik karyawan. --}}
@extends('layouts.app')
@section('title', 'Edit Pengajuan Izin')

@section('content')
<x-page-header title="Edit Pengajuan Izin" subtitle="Perbarui data pengajuan izin, sakit, atau cuti Anda"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Pengajuan', 'url' => route('izin.index')], ['label' => 'Edit']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan input untuk proses pembaruan data pengajuan izin/sakit/cuti. --}}
    <form method="POST" action="{{ route('izin.update', $item) }}" enctype="multipart/form-data"
        x-data="izinForm(
            '{{ old('tanggal_mulai', $item->tanggal_mulai->toDateString()) }}',
            '{{ old('tanggal_selesai', $item->tanggal_selesai->toDateString()) }}',
            '{{ old('jenis', $item->jenis) }}',
            '{{ old('durasi', $item->durasi) }}'
        )">
        @csrf @method('PUT')
        <div class="space-y-5">
            {{-- Menyediakan input jenis ajuan dan durasi izin. --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Jenis Ajuan <span class="text-error">*</span></label>
                    <select name="jenis" x-model="jenis" @change="onJenisBerubah()" required
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jenis') border-error @enderror">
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
                        value="{{ old('jam_mulai', $item->jam_mulai ? \Illuminate\Support\Carbon::parse($item->jam_mulai)->format('H:i') : '') }}"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_mulai') border-error @enderror">
                    @error('jam_mulai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Jam Selesai (WIB) <span class="text-error">*</span></label>
                    <input type="text" name="jam_selesai" placeholder="Jam:Menit" inputmode="numeric"
                        pattern="([01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5"
                        value="{{ old('jam_selesai', $item->jam_selesai ? \Illuminate\Support\Carbon::parse($item->jam_selesai)->format('H:i') : '') }}"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_selesai') border-error @enderror">
                    @error('jam_selesai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- Menyediakan input unggah bukti pendukung, beserta tautan bukti yang sudah ada. Susunannya disamakan dengan form
                 Tambah Ajuan: tombol "Choose File" di kiri, nama file (bukti lama atau file baru yang dipilih) di sebelah
                 kanan tombol tsb, dan tombol hapus (x) di pojok kanan form input bukti — semua SEJAJAR dalam satu baris di
                 dalam satu kotak form bukti yang sama. Tombol "x" ini tampil baik saat masih ada bukti lama (untuk menghapus
                 bukti lama tsb) maupun saat sudah dipilih file baru (untuk membatalkan pilihan file baru). Tombol dibuat
                 kustom (bukan mengandalkan gaya default browser pada input file) supaya tampilannya konsisten sejajar
                 di semua browser. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Bukti (Foto/File)</label>
                <div class="flex items-center gap-2 px-2.5 py-2 rounded-lg border border-outline-variant bg-surface-container-lowest @error('bukti') border-error @enderror">
                    <button type="button" @click="$refs.buktiInput.click()"
                        class="shrink-0 px-3 py-1.5 rounded-md bg-primary-container text-on-primary-container text-body-md font-semibold hover:shadow-sm transition-all">
                        Choose File
                    </button>
                    {{-- Menampilkan nama file: kalau user sudah memilih file baru, tampilkan nama file baru tsb (teks biasa,
                         karena belum diunggah). Kalau belum dan bukti lama ditandai untuk dihapus, tampilkan keterangan
                         penghapusan. Kalau belum keduanya, tampilkan tautan bukti yang sudah ada (jika ada) atau placeholder. --}}
                    <div class="flex-1 min-w-0 text-body-md">
                        <template x-if="buktiNama">
                            <span class="truncate block" x-text="buktiNama"></span>
                        </template>
                        <template x-if="!buktiNama && buktiDihapus">
                            <span class="truncate block text-error italic">Bukti lama akan dihapus saat disimpan</span>
                        </template>
                        <template x-if="!buktiNama && !buktiDihapus">
                            <div class="truncate">
                                @if($item->bukti)
                                    <a href="{{ route('izin.bukti', $item) }}" target="_blank" title="Lihat bukti saat ini: {{ $item->namaBuktiFile() }}"
                                        class="inline-flex items-center gap-1.5 max-w-full font-semibold text-primary hover:underline align-middle">
                                        <span class="material-symbols-outlined text-lg shrink-0">description</span>
                                        <span class="truncate">{{ $item->namaBuktiFile() }}</span>
                                    </a>
                                @else
                                    <span class="text-on-surface-variant">Belum ada file dipilih</span>
                                @endif
                            </div>
                        </template>
                    </div>
                    <input type="file" name="bukti" x-ref="buktiInput" accept=".jpg,.jpeg,.png,.pdf"
                        @change="buktiNama = $event.target.files[0]?.name || ''; if (buktiNama) buktiDihapus = false" class="hidden">
                    {{-- Menyertakan penanda ke server saat bukti lama dipilih untuk dihapus (tanpa file baru). --}}
                    <input type="hidden" name="hapus_bukti" :value="buktiDihapus ? '1' : '0'">
                    <button type="button" x-show="buktiNama || {{ $item->bukti ? 'true' : 'false' }}" x-cloak
                        :title="buktiNama ? 'Batalkan file baru' : (buktiDihapus ? 'Batalkan hapus bukti' : 'Hapus bukti lama')"
                        @click="if (buktiNama) { buktiNama = ''; $refs.buktiInput.value = ''; } else { buktiDihapus = !buktiDihapus; }"
                        :class="buktiDihapus && !buktiNama ? 'bg-error-container text-error border-error' : 'border-outline-variant text-on-surface-variant hover:bg-error-container hover:text-error hover:border-error'"
                        class="shrink-0 w-8 h-8 flex items-center justify-center rounded-lg border transition-all">
                        <span class="material-symbols-outlined text-lg" x-text="buktiDihapus && !buktiNama ? 'undo' : 'close'"></span>
                    </button>
                </div>
                {{-- Helper text di bawah form bukti selalu menampilkan format & ukuran maksimal file yang didukung,
                     sama seperti pada form Tambah Ajuan, terlepas dari kondisi bukti lama/baru/dihapus. --}}
                <p class="text-caption text-on-surface-variant mt-1">Format JPG, PNG, atau PDF, maksimal 5MB.</p>
                @error('bukti')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>

            {{-- Menyediakan input alasan pengajuan izin/sakit/cuti. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Alasan</label>
                <textarea name="alasan" rows="4" placeholder="Jelaskan alasan pengajuan Anda"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">{{ old('alasan', $item->alasan) }}</textarea>
            </div>
        </div>
        {{-- Menampilkan tombol/aksi untuk membatalkan atau menyimpan perubahan pengajuan. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('izin.show', $item) }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan Perubahan</button>
        </div>
    </form>
</div>
@endsection