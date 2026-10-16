{{-- Menampilkan halaman Profil Saya untuk semua pengguna yang login (admin dan karyawan), berisi kartu profil singkat, form pembaruan data akun, dan form pembaruan password. --}}
@extends('layouts.app')
@section('title', 'Profil Saya')

@section('content')
{{-- Menampilkan judul dan subjudul halaman Profil Saya. --}}
<x-page-header title="Profil Saya" subtitle="Kelola informasi akun dan keamanan Anda" />

{{-- Menampilkan susunan halaman dalam tiga kolom: kartu profil di kiri, form data akun di kanan, dan form keamanan password selebar penuh di bawahnya. --}}
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-stretch">

    {{-- Menampilkan kartu profil singkat pengguna beserta informasi shift, email, tanggal bergabung, dan waktu pembaruan terakhir akun. --}}
    <div class="lg:col-span-1 bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
        {{-- Menampilkan avatar, nama lengkap, username, dan badge role pengguna. --}}
        <div class="flex flex-col items-center text-center">
            {{-- Menampilkan foto karyawan (diunggah admin) pada ikon profil bulat dari sumber App\Support\FotoProfil, atau ikon orang bila belum ada foto; karyawan tidak dapat menambah, mengubah, atau menghapus foto ini. --}}
            <div class="w-24 h-24 rounded-full bg-secondary-container overflow-hidden border border-outline-variant flex items-center justify-center shrink-0">
                @if($fotoProfil = \App\Support\FotoProfil::untuk($user->karyawan))
                    <img src="{{ $fotoProfil }}" alt="Foto profil {{ $user->nama }}" class="w-full h-full object-cover">
                @else
                    <span class="material-symbols-outlined text-on-secondary-container text-5xl" style="font-variation-settings: 'FILL' 1;">person</span>
                @endif
            </div>
            <p class="text-xl font-bold mt-4 leading-tight">{{ $user->nama }}</p>
            <p class="text-body-md text-primary font-medium">&#64;{{ $user->username }}</p>
            <span class="inline-block mt-3 px-3 py-1 rounded-full bg-primary text-on-primary text-caption font-semibold capitalize">
                {{ $user->role }}
            </span>
        </div>

        {{-- Menampilkan informasi shift (jika karyawan memilikinya), email, tanggal bergabung, dan waktu pembaruan terakhir akun. --}}
        <div class="mt-6 pt-6 border-t border-outline-variant/20 space-y-3">
            @if($user->karyawan?->shift)
            <div class="flex items-center gap-3 text-body-md text-on-surface-variant">
                <span class="material-symbols-outlined text-xl shrink-0">schedule</span>
                <span>{{ $user->karyawan->shift->nama_shift }} ({{ \Illuminate\Support\Carbon::parse($user->karyawan->shift->jam_masuk)->format('H:i') }} - {{ \Illuminate\Support\Carbon::parse($user->karyawan->shift->jam_pulang)->format('H:i') }})</span>
            </div>
            @endif
            <div class="flex items-center gap-3 text-body-md text-on-surface-variant">
                <span class="material-symbols-outlined text-xl shrink-0">mail</span>
                <span class="truncate">{{ $user->email }}</span>
            </div>
            <div class="flex items-center gap-3 text-body-md text-on-surface-variant">
                <span class="material-symbols-outlined text-xl shrink-0">calendar_month</span>
                <span>Bergabung: {{ $user->created_at?->translatedFormat('d F Y') ?? '-' }}</span>
            </div>
            <div class="flex items-center gap-3 text-body-md text-on-surface-variant">
                <span class="material-symbols-outlined text-xl shrink-0">history</span>
                <span>Update Terakhir: {{ $user->updated_at?->diffForHumans() ?? '-' }}</span>
            </div>
        </div>
    </div>

    {{-- Menyediakan card form untuk memperbarui nama, username, dan email akun pengguna. --}}
    <div class="lg:col-span-2 bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
        <h2 class="text-lg font-semibold mb-1">Profile</h2>
        <p class="text-body-md text-on-surface-variant mb-6">Perbarui nama, username, dan email akun Anda.</p>

        {{-- Menyediakan form untuk mengirim perubahan data akun ke proses pembaruan (route profil.update) dengan method PUT. --}}
        <form method="POST" action="{{ route('profil.update') }}">
            @csrf
            @method('PUT')
            <div class="flex flex-col gap-5">
                {{-- Menyediakan input Nama Lengkap yang dapat diubah, beserta kolom Jabatan yang hanya bersifat tampilan (disabled) dan menampilkan "Admin" atau "Karyawan" beserta nama jabatannya. --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-body-md font-semibold mb-1.5">Nama Lengkap <span class="text-error">*</span></label>
                        <input type="text" name="nama" value="{{ old('nama', $user->nama) }}" required maxlength="100"
                            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('nama') border-error @enderror">
                        @error('nama')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-body-md font-semibold mb-1.5">Jabatan</label>
                        <input type="text" value="{{ $user->role === 'admin' ? 'Admin' : 'Karyawan - ' . ($user->karyawan->jabatan->nama_jabatan ?? '-') }}" disabled
                            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-low text-body-md text-on-surface-variant">
                    </div>
                </div>
                {{-- Menyediakan input Username dan Email yang dapat diubah, masing-masing wajib diisi. --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-body-md font-semibold mb-1.5">Username <span class="text-error">*</span></label>
                        <input type="text" name="username" value="{{ old('username', $user->username) }}" required maxlength="50"
                            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('username') border-error @enderror">
                            <p class="text-caption text-on-surface-variant mt-1">Huruf, angka, titik, garis bawah, dan tanda hubung (tanpa spasi atau @).</p>
                        @error('username')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-body-md font-semibold mb-1.5">Email <span class="text-error">*</span></label>
                        <input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="100"
                            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('email') border-error @enderror">
                        @error('email')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>
            {{-- Menampilkan tombol aksi untuk menyimpan perubahan data profil. --}}
            <div class="flex items-center justify-end mt-6 pt-6 border-t border-outline-variant/20">
                <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Update Profile</button>
            </div>
        </form>
    </div>

    {{-- Menyediakan card form untuk memperbarui password akun pengguna; state Alpine (showCurrent, showNew, showConfirm) mengatur tampil/sembunyi tiap input password, sedangkan getter cocok() memvalidasi kecocokan konfirmasi terhadap password baru secara real-time. --}}
    <div class="lg:col-span-3 bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8"
        x-data="{ showCurrent: false, showNew: false, showConfirm: false, password: '', passwordConfirmation: '', get cocok() { return this.passwordConfirmation === '' || this.password === this.passwordConfirmation; } }">
        <h2 class="text-lg font-semibold mb-1">Keamanan</h2>
        <p class="text-body-md text-on-surface-variant mb-6">Perbarui kata sandi akun Anda secara berkala untuk menjaga keamanan.</p>

        {{-- Menyediakan form untuk mengirim password baru ke proses pembaruan (route profil.password) dengan method PUT; pengiriman dibatalkan apabila konfirmasi password tidak cocok dengan password baru. --}}
        <form method="POST" action="{{ route('profil.password') }}" @submit="if (! cocok) $event.preventDefault()">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                <div>
                    {{-- Menyediakan input Password Saat Ini sebagai syarat verifikasi sebelum password diganti. --}}
                    <label class="block text-body-md font-semibold mb-1.5">Password Saat Ini <span class="text-error">*</span></label>
                    <div class="relative">
                        <input :type="showCurrent ? 'text' : 'password'" name="current_password" required
                            class="w-full px-4 py-2.5 pr-11 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('current_password') border-error @enderror">
                        <button type="button" @click="showCurrent = !showCurrent"
                            class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-on-surface-variant">
                            <span class="material-symbols-outlined text-xl" x-text="showCurrent ? 'visibility_off' : 'visibility'"></span>
                        </button>
                    </div>
                    @error('current_password')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    {{-- Menyediakan input Password Baru beserta pesan validasi panjang karakter yang tampil secara real-time. --}}
                    <label class="block text-body-md font-semibold mb-1.5">Password Baru <span class="text-error">*</span></label>
                    <div class="relative">
                        <input :type="showNew ? 'text' : 'password'" name="password" x-model="password" required minlength="8" maxlength="12"
                            class="w-full px-4 py-2.5 pr-11 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('password') border-error @enderror"
                            :class="{ 'border-error': password && (password.length < 6 || password.length > 12) }">
                        <button type="button" @click="showNew = !showNew"
                            class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-on-surface-variant">
                            <span class="material-symbols-outlined text-xl" x-text="showNew ? 'visibility_off' : 'visibility'"></span>
                        </button>
                    </div>
                    @error('password')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
                    <p class="text-caption text-error mt-1" x-show="password && (password.length < 6 || password.length > 12)" x-cloak>Password harus 6-12 karakter.</p>
                    <p class="text-caption text-on-surface-variant mt-1" x-show="!(password && (password.length < 6 || password.length > 12))">6-12 karakter.</p>
                </div>
                <div>
                    {{-- Menyediakan input Konfirmasi Password beserta validasi kecocokan secara real-time terhadap password baru. --}}
                    <label class="block text-body-md font-semibold mb-1.5">Konfirmasi Password <span class="text-error">*</span></label>
                    <div class="relative">
                        <input :type="showConfirm ? 'text' : 'password'" name="password_confirmation" x-model="passwordConfirmation" required minlength="8" maxlength="12"
                            class="w-full px-4 py-2.5 pr-11 rounded-lg border bg-surface-container-lowest text-body-md form-input-focus"
                            :class="cocok ? 'border-outline-variant' : 'border-error'">
                        <button type="button" @click="showConfirm = !showConfirm"
                            class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-on-surface-variant">
                            <span class="material-symbols-outlined text-xl" x-text="showConfirm ? 'visibility_off' : 'visibility'"></span>
                        </button>
                    </div>
                    <p class="text-caption text-error mt-1" x-show="! cocok" x-cloak>Konfirmasi password tidak cocok dengan password baru.</p>
                </div>
            </div>
            {{-- Menampilkan tombol aksi untuk menyimpan password baru. --}}
            <div class="flex items-center justify-end mt-6 pt-6 border-t border-outline-variant/20">
                <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Update Password</button>
            </div>
        </form>
    </div>

</div>
@endsection