{{-- Menampilkan halaman login untuk autentikasi pengguna. --}}
@extends('layouts.guest')
@section('title', 'Login')

@section('content')
{{-- Menampilkan latar belakang halaman login beserta kontrol tampil/sembunyi password. --}}
<div class="w-full h-full flex items-center justify-center px-4 py-4 relative overflow-hidden"
     style="background-image: url('{{ asset('assets/img/login-bg.png') }}'); background-size: cover; background-position: center;"
     x-data="{ showPassword: false }">

    <div class="absolute inset-0 bg-[#001a41]/10"></div>

    <div class="relative w-full max-w-md bg-surface-container-lowest rounded-2xl shadow-xl px-8 pb-8 pt-5 md:px-10 md:pb-10 md:pt-7 max-h-full overflow-y-auto">
        {{-- Menampilkan logo aplikasi dan pesan sambutan. --}}
        <div class="text-center mb-8">
            <img src="{{ asset('assets/img/logo-tipografi.png') }}" alt="KlikHadir" class="h-32 mx-auto mb-0 object-contain">
            <p class="text-on-surface-variant text-body-md -mt-6">Masuk untuk melanjutkan ke akun Anda</p>
        </div>

        {{-- Menyediakan input username dan password untuk proses autentikasi. --}}
        <form method="POST" action="{{ route('login.submit') }}" class="space-y-5">
            @csrf
            <div class="relative">
                <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">person</span>
                <input type="text" name="username" value="{{ old('username') }}" required autofocus
                    class="w-full pl-12 pr-4 py-3 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all"
                    placeholder="Username atau Email">
            </div>

            <div class="relative">
                <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">lock</span>
                <input :type="showPassword ? 'text' : 'password'" name="password" required minlength="6" maxlength="72"
                    class="w-full pl-12 pr-12 py-3 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all"
                    placeholder="Password">
                {{-- Menampilkan tombol/aksi untuk menampilkan atau menyembunyikan password. --}}
                <button type="button" @click="showPassword = !showPassword" class="absolute right-4 top-1/2 -translate-y-1/2 text-on-surface-variant/50 hover:text-on-surface-variant">
                    <span class="material-symbols-outlined text-[20px]" x-text="showPassword ? 'visibility_off' : 'visibility'"></span>
                </button>
            </div>

            {{-- Menampilkan tombol/aksi untuk mengirimkan proses login. --}}
            <button type="submit"
                class="w-full bg-primary text-on-primary font-semibold py-3 rounded-lg hover:shadow-md transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-[20px]">login</span>
                Masuk
            </button>
        </form>

        <p class="text-center text-caption text-on-surface-variant/50 mt-8">&copy; {{ now()->year }} KlikHadir. All rights reserved.</p>
    </div>
</div>
@endsection