{{-- Menampilkan halaman form pengajuan izin, sakit, atau cuti untuk karyawan. --}}
@extends('layouts.app')
@section('title', 'Ajukan Izin')

@section('content')
{{-- Menampilkan judul halaman beserta navigasi breadcrumb untuk pengajuan baru. --}}
<x-page-header title="Ajukan Izin" subtitle="Ajukan izin, sakit, atau cuti kepada admin"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Pengajuan', 'url' => route('izin.index')], ['label' => 'Ajukan']]" />

{{-- Menampilkan wadah utama yang memuat form pengajuan izin, sakit, atau cuti. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan input untuk proses pengajuan izin, sakit, atau cuti baru, termasuk unggah bukti; perilaku form dikendalikan oleh komponen Alpine.js izinForm. --}}
    <form method="POST" action="{{ route('izin.store') }}" enctype="multipart/form-data"
        x-data="izinForm('{{ old('tanggal_mulai') }}', '{{ old('tanggal_selesai') }}', '{{ old('jenis') }}', '{{ old('durasi') }}', 0, [], {{ \App\Models\Izin::batasUnggahBukti()['per_file'] }}, {{ \App\Models\Izin::batasUnggahBukti()['total'] }})">
        @csrf
        <div class="space-y-5">
            {{-- Menyediakan input jenis ajuan dan durasi izin. --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    {{-- Menyediakan pilihan jenis ajuan (Izin, Sakit, atau Cuti) beserta pesan kesalahan validasi. --}}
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
                {{-- Menyediakan pilihan durasi izin (Sehari Penuh atau Beberapa Jam); durasi Beberapa Jam dinonaktifkan ketika jenis Cuti dipilih. --}}
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Durasi Izin <span class="text-error">*</span></label>
                    <select name="durasi" x-model="durasi" required
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('durasi') border-error @enderror">
                        <option value="">Pilih Durasi Izin</option>
                        <option value="Hari">Sehari Penuh</option>
                        <option value="Jam" :disabled="isCuti">Beberapa Jam</option>
                    </select>
                    {{-- Menampilkan pesan informasi ketika jenis Cuti dipilih bahwa cuti hanya dapat diajukan untuk sehari penuh atau lebih. --}}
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
                    {{-- Menampilkan pesan informasi ketika durasi Beberapa Jam dipilih bahwa pengajuan hanya untuk satu tanggal mengikuti Tanggal Mulai. --}}
                    <p class="text-caption text-on-surface-variant mt-1" x-show="isJam" x-cloak>Durasi Beberapa Jam hanya untuk satu tanggal, mengikuti Tanggal Mulai.</p>
                    @error('tanggal_selesai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            {{-- Menampilkan total hari pengajuan berdasarkan rentang tanggal untuk durasi Sehari Penuh. --}}
            <p class="text-caption text-on-surface-variant" x-show="jumlahHari && !isJam" x-cloak>Total pengajuan: <span x-text="jumlahHari" class="font-semibold"></span> hari</p>

            {{-- Menampilkan tampilan khusus ketika durasi izin dipilih Beberapa Jam, berupa input jam mulai dan jam selesai dengan format Jam:Menit. --}}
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

            {{-- Menyediakan input unggah bukti pendukung pengajuan: hanya gambar JPG atau PNG, maksimal 3 gambar dengan batas ukuran per file dan total. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Bukti (Foto)</label>
                <div class="rounded-lg border border-outline-variant bg-surface-container-lowest p-2.5 space-y-2 @error('bukti') border-error @enderror @error('bukti.*') border-error @enderror">
                    {{-- Menampilkan tombol untuk memilih gambar beserta keterangan jumlah gambar yang dipilih. --}}
                    <div class="flex items-center gap-2">
                        <button type="button" @click="$refs.buktiInput.click()" :disabled="sisaSlotBukti <= 0 || memproses"
                            :class="sisaSlotBukti <= 0 ? 'opacity-50 cursor-not-allowed' : 'hover:shadow-sm'"
                            class="shrink-0 px-3 py-1.5 rounded-md bg-primary-container text-on-primary-container text-body-md font-semibold transition-all">
                            Pilih Gambar
                        </button>
                        <span class="flex-1 min-w-0 truncate text-body-md text-on-surface-variant"
                            x-text="memproses ? 'Memproses gambar...' : (berkas.length ? (berkas.length + ' dari ' + maksBukti + ' gambar dipilih') : 'Belum ada gambar dipilih')"></span>
                    </div>
                    {{-- Menyediakan input file tersembunyi yang dipicu oleh tombol Pilih Gambar. --}}
                    <input type="file" name="bukti[]" x-ref="buktiInput" accept=".jpg,.jpeg,.png,image/jpeg,image/png" multiple
                        @change="tambahBukti($event)" class="hidden">
                    {{-- Menampilkan daftar gambar yang dipilih di bawah tombol Pilih Gambar, beserta tombol untuk menghapus gambar; daftar disembunyikan saat kosong. --}}
                    <div class="space-y-2" x-show="berkas.length > 0" x-cloak>
                        <template x-for="(f, i) in berkas" :key="f.__asal || (f.name + f.size)">
                            <div class="flex items-center gap-2 px-2 py-1.5 rounded-md bg-surface-container-low">
                                <span class="material-symbols-outlined text-lg shrink-0 text-on-surface-variant">image</span>
                                <span class="flex-1 min-w-0 truncate text-body-md" x-text="f.name"></span>
                                <button type="button" title="Hapus gambar" @click="hapusBerkas(i)"
                                    class="shrink-0 w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-on-surface-variant hover:bg-error-container hover:text-error hover:border-error transition-all">
                                    <span class="material-symbols-outlined text-lg">close</span>
                                </button>
                            </div>
                        </template>
                    </div>
                </div>
                {{-- Menampilkan keterangan format, jumlah maksimal, dan batas ukuran gambar. --}}
                <p class="text-caption text-on-surface-variant mt-1">Format gambar JPG atau PNG, maksimal 3 gambar, masing-masing maksimal <span x-text="formatUkuran(maksUkuranBukti)"></span>. Gambar besar dikecilkan otomatis.</p>
                {{-- Menampilkan pesan error dari proses pemilihan gambar pada sisi klien. --}}
                <p class="text-caption text-error mt-1" x-show="buktiError" x-cloak x-text="buktiError"></p>
                {{-- Menampilkan pesan error ketika unggahan sebelumnya ditolak server karena total ukuran melebihi batas. --}}
                @if(request()->boolean('gagal_unggah'))
                    <p class="text-caption text-error mt-1">Ukuran total gambar yang diunggah terlalu besar untuk server ini. Kecilkan ukuran gambar atau kurangi jumlahnya lalu coba lagi.</p>
                @endif
                {{-- Menampilkan pesan kesalahan validasi untuk bukti yang dikirim. --}}
                @error('bukti')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                @foreach(collect($errors->get('bukti.*'))->flatten()->unique() as $pesan)
                    <p class="text-caption text-error mt-1">{{ $pesan }}</p>
                @endforeach
            </div>

            {{-- Menyediakan input alasan pengajuan izin, sakit, atau cuti. --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Alasan</label>
                <textarea name="alasan" rows="4" placeholder="Jelaskan alasan pengajuan Anda"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">{{ old('alasan') }}</textarea>
            </div>
        </div>
        {{-- Menampilkan tombol/aksi untuk membatalkan atau mengirim pengajuan. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('izin.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" :disabled="memproses" :class="memproses ? 'opacity-60 cursor-wait' : ''" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Kirim Pengajuan</button>
        </div>
    </form>
</div>
@endsection