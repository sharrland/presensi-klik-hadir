{{-- Menampilkan halaman form untuk menambahkan data karyawan baru beserta akun login-nya. --}}
@extends('layouts.app')
@section('title', 'Tambah Karyawan')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb navigasi Master Data > Data Karyawan > Tambah. --}}
<x-page-header title="Tambah Karyawan" subtitle="Tambahkan data karyawan baru beserta akun login-nya"
    :breadcrumb="[['label' => 'Master Data'], ['label' => 'Data Karyawan', 'url' => route('karyawan.index')], ['label' => 'Tambah']]" />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    {{-- Menyediakan form untuk mengirim data akun login dan data kepegawaian karyawan, termasuk unggahan foto referensi (multipart/form-data); tombol simpan dinonaktifkan selama foto masih diperiksa (fotoMemproses). --}}
    <form method="POST" action="{{ route('karyawan.store') }}" enctype="multipart/form-data"
        x-data="{ fotoMemproses: false }" @foto-memproses.window="fotoMemproses = $event.detail">
        @csrf
        {{-- Menyediakan input akun login (nama lengkap, username, email, status akun, dan password) untuk akses karyawan ke sistem. --}}
        <p class="font-bold text-lg mb-1">Akun Login</p>
        <p class="text-caption text-on-surface-variant mb-4">Informasi akun untuk akses ke sistem.</p>
        {{-- Menampilkan susunan Akun Login yang sama pada form tambah dan edit: kiri berupa kartu Foto Karyawan (data referensi Face Recognition), kanan berupa form dua kolom (baris 1: nama lengkap dan username; baris 2: email dan status akun; baris 3: password). --}}
        <div class="grid grid-cols-1 md:grid-cols-[272px_minmax(0,1fr)] gap-6 mb-6 items-stretch">
            {{-- Menampilkan kartu Foto Karyawan dari partial foto-karyawan; pada form tambah belum ada foto tersimpan. --}}
            @include('master-data.partials.foto-karyawan', ['urlFoto' => '', 'wajahBelumTerbaca' => false])
            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-5 gap-y-4 content-start">
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Nama Lengkap <span class="text-error">*</span></label>
                    <input type="text" name="nama" value="{{ old('nama') }}" required maxlength="100"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('nama') border-error @enderror">
                    @error('nama')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Username <span class="text-error">*</span></label>
                    <input type="text" name="username" value="{{ old('username') }}" required maxlength="50"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('username') border-error @enderror">
                        <p class="text-caption text-on-surface-variant mt-1">Huruf, angka, titik, garis bawah, dan tanda hubung (tanpa spasi atau @).</p>
                    @error('username')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Email <span class="text-error">*</span></label>
                    <input type="email" name="email" value="{{ old('email') }}" required maxlength="100"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('email') border-error @enderror">
                    @error('email')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Status Akun <span class="text-error">*</span></label>
                    <select name="status" required class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('status') border-error @enderror">
                        <option value="">Pilih Status</option>
                        <option value="aktif" @selected(old('status') === 'aktif')>Aktif</option>
                        <option value="nonaktif" @selected(old('status') === 'nonaktif')>Nonaktif</option>
                    </select>
                    @error('status')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
                {{-- Menyediakan input Password yang wajib diisi dengan tombol tampilkan/sembunyikan serta pesan validasi panjang karakter secara langsung di sisi klien. --}}
                <div class="md:col-span-2" x-data="{ show: false, password: '{{ old('password') }}' }">
                    <label class="block text-body-md font-semibold mb-1.5">Password <span class="text-error">*</span></label>
                    <div class="relative">
                        <input :type="show ? 'text' : 'password'" name="password" x-model="password" required minlength="8" maxlength="12"
                            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus pr-11 @error('password') border-error @enderror"
                            :class="{ 'border-error': password && (password.length < 6 || password.length > 12) }">
                        <button type="button" @click="show = !show" class="absolute right-3 top-1/2 -translate-y-1/2 text-on-surface-variant/60 hover:text-on-surface-variant" tabindex="-1">
                            <span class="material-symbols-outlined text-[20px]" x-text="show ? 'visibility_off' : 'visibility'"></span>
                        </button>
                    </div>
                    @error('password')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                    <p class="text-caption text-error mt-1" x-show="password && (password.length < 6 || password.length > 12)" x-cloak>Password harus 6-12 karakter.</p>
                    <p class="text-caption text-on-surface-variant mt-1" x-show="!(password && (password.length < 6 || password.length > 12))">6-12 karakter.</p>
                </div>
            </div>
        </div>

        {{-- Menyediakan input data kepegawaian (jabatan, shift, tanggal masuk, no. HP, alamat) karyawan. --}}
        <p class="font-bold text-lg mb-1 pt-4 border-t border-outline-variant/20">Data Kepegawaian</p>
        <p class="text-caption text-on-surface-variant mb-4">Informasi jabatan dan data kerja karyawan.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div>
                {{-- Menyediakan pilihan Jabatan dari daftar $jabatanList. --}}
                <label class="block text-body-md font-semibold mb-1.5">Jabatan <span class="text-error">*</span></label>
                <select name="id_jabatan" required class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('id_jabatan') border-error @enderror">
                    <option value="">Pilih Jabatan</option>
                    @foreach($jabatanList as $j)
                        <option value="{{ $j->id_jabatan }}" @selected(old('id_jabatan') == $j->id_jabatan)>{{ $j->nama_jabatan }}</option>
                    @endforeach
                </select>
                @error('id_jabatan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                {{-- Menyediakan pilihan Shift dari daftar $shiftList beserta jam kerjanya. --}}
                <label class="block text-body-md font-semibold mb-1.5">Shift <span class="text-error">*</span></label>
                <select name="id_shift" required class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('id_shift') border-error @enderror">
                    <option value="">Pilih Shift</option>
                    @foreach($shiftList as $s)
                        <option value="{{ $s->id_shift }}" @selected(old('id_shift') == $s->id_shift)>{{ $s->nama_shift }} ({{ \Illuminate\Support\Carbon::parse($s->jam_masuk)->format('H:i') }}-{{ \Illuminate\Support\Carbon::parse($s->jam_pulang)->format('H:i') }})</option>
                    @endforeach
                </select>
                @error('id_shift')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
            <div x-data="{ tanggalMasuk: '{{ old('tanggal_masuk', now()->format('Y-m-d')) }}' }"
                x-init="if (!tanggalMasuk) { tanggalMasuk = new Date().toISOString().slice(0, 10); }">
                {{-- Menyediakan input Tanggal Masuk, yaitu tanggal mulai karyawan dapat melakukan presensi, dengan nilai awal hari ini. --}}
                <label class="block text-body-md font-semibold mb-1.5">Tanggal Masuk <span class="text-error">*</span></label>
                <input type="date" name="tanggal_masuk" x-model="tanggalMasuk" required
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('tanggal_masuk') border-error @enderror">
                <p class="text-caption text-on-surface-variant mt-1">Tanggal mulai karyawan dapat melakukan presensi.</p>
                @error('tanggal_masuk')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
            {{-- Menyediakan input No. HP yang otomatis hanya menerima angka (9-13 digit) dengan validasi secara langsung di sisi klien. --}}
            <div x-data="{ noHp: '{{ old('no_hp') }}' }">
                <label class="block text-body-md font-semibold mb-1.5">No. HP</label>
                <input type="text" name="no_hp" x-model="noHp" maxlength="13" minlength="9" inputmode="numeric" pattern="[0-9]{9,13}"
                    @input="$el.value = $el.value.replace(/[^0-9]/g, '').slice(0, 13); noHp = $el.value"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('no_hp') border-error @enderror"
                    :class="{ 'border-error': noHp && (noHp.length < 9 || noHp.length > 13) }">
                @error('no_hp')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                <p class="text-caption text-error mt-1" x-show="noHp && (noHp.length < 9 || noHp.length > 13)" x-cloak>No. HP harus 9-13 digit angka.</p>
                <p class="text-caption text-on-surface-variant mt-1" x-show="!(noHp && (noHp.length < 9 || noHp.length > 13))">9-13 digit angka, tanpa spasi atau tanda hubung.</p>
            </div>
            {{-- Menyediakan input Alamat yang bersifat opsional. --}}
            <div class="md:col-span-2">
                <label class="block text-body-md font-semibold mb-1.5">Alamat</label>
                <textarea name="alamat" rows="2" class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">{{ old('alamat') }}</textarea>
            </div>
        </div>

        {{-- Menampilkan tombol aksi untuk membatalkan dan kembali ke daftar karyawan, atau menyimpan data karyawan. --}}
        <div class="flex items-center justify-end gap-3 mt-6 pt-6 border-t border-outline-variant/20">
            <a href="{{ route('karyawan.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Batal</a>
            <button type="submit" :disabled="fotoMemproses" :class="fotoMemproses ? 'opacity-60 cursor-wait' : ''" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Simpan</button>
        </div>
    </form>
</div>
@endsection