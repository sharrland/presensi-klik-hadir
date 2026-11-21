{{-- Digunakan sebagai kerangka halaman utama setelah login, yang memuat sidebar menu berdasarkan role, header, area konten halaman, footer, dan komponen toast. --}}
<!DOCTYPE html>
<html lang="id">
<head>
{{-- Menyediakan metadata dasar halaman dan judul yang dapat diatur oleh halaman turunan. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'Dashboard') - KlikHadir</title>
{{-- Menampilkan ikon aplikasi (favicon) untuk berbagai ukuran dan perangkat. --}}
<link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
{{-- Memuat font Inter dan ikon Material Symbols dari Google Fonts untuk tampilan antarmuka. --}}
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block">
{{-- Memuat pustaka SweetAlert2 untuk dialog konfirmasi dan notifikasi pada halaman. --}}
<script src="{{ asset('assets/vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
{{-- Menyiapkan fungsi penambah versi aset berdasarkan waktu perubahan file agar browser memuat berkas terbaru. --}}
@php
    // Menyiapkan fungsi untuk menambahkan versi (waktu perubahan file) pada URL aset agar browser memuat berkas terbaru.
    $assetV = fn (string $path) => asset($path) . '?v=' . (file_exists(public_path($path)) ? filemtime(public_path($path)) : time());
@endphp
{{-- Memuat skrip sidebar, antarmuka, presensi, verifikasi wajah, liveness detection, dan aplikasi, serta Alpine.js dan stylesheet aplikasi dan Tailwind dengan penanda versi aset. --}}
<script src="{{ $assetV('assets/js/sidebar.js') }}" defer></script>

<script src="{{ $assetV('assets/js/ui.js') }}" defer></script>
<script src="{{ $assetV('assets/js/presensi.js') }}" defer></script>
<script src="{{ $assetV('assets/js/face-verifier.js') }}" defer></script>
<script src="{{ $assetV('assets/js/liveness-verifier.js') }}" defer></script>
<script src="{{ $assetV('assets/js/app.js') }}" defer></script>
<script src="{{ $assetV('assets/js/alpinejs.min.js') }}" defer></script>
<link rel="stylesheet" href="{{ $assetV('assets/css/app.css') }}">
<link rel="stylesheet" href="{{ $assetV('assets/css/tailwind.css') }}">
{{-- Menyediakan gaya tinggi sidebar yang mengikuti tinggi layar. --}}
<style>
/* Menentukan tinggi sidebar mengikuti tinggi layar, dengan dukungan satuan dvh agar sesuai pada browser mobile. */
.h-app-sidebar {
    height: 100vh;
    height: 100dvh;
}
</style>
{{-- Menyediakan titik untuk menambahkan gaya tambahan dari halaman turunan. --}}
@stack('styles')
</head>
{{-- Menampilkan badan halaman dengan status sidebar (kelompok menu yang terbuka) yang ditentukan berdasarkan rute aktif. --}}
<body class="text-on-surface bg-background"
      x-data="sidebarState({
        master: {{ request()->routeIs(['karyawan.*', 'jabatan.*', 'shift.*']) ? 'true' : 'false' }},
        presensi: {{ request()->routeIs(['presensi.*', 'izin.*', 'hari-libur.*']) ? 'true' : 'false' }},
        laporan: {{ request()->routeIs('laporan.*') ? 'true' : 'false' }},
        pengaturan: {{ request()->routeIs(['setting.*']) ? 'true' : 'false' }},
      })">

{{-- Menampilkan lapisan gelap di belakang sidebar untuk menutup menu pada layar mobile. --}}
<div x-show="mobileOpen" x-cloak @click="closeMobile()" x-transition.opacity class="fixed inset-0 bg-black/40 z-[9998] lg:hidden"></div>

{{-- Menampilkan sidebar navigasi yang dapat diciutkan pada desktop dan dibuka-tutup pada layar mobile. --}}
<aside class="fixed left-0 top-0 h-app-sidebar flex flex-col py-6 border-r border-outline-variant/30 bg-surface-container-lowest z-[9999] transition-all duration-200 w-[260px]"
       :class="[
            collapsed ? 'lg:w-sidebar_width_collapsed' : 'lg:w-sidebar_width',
            mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
       ]">

    {{-- Menampilkan tombol buka/tutup sidebar dan logo aplikasi pada bagian atas sidebar. --}}
    <div class="flex items-center gap-3 px-4 mb-8 shrink-0" :class="collapsed ? 'justify-center' : ''">
        <button @click="toggleSidebar()" class="hidden lg:flex w-9 h-9 shrink-0 items-center justify-center rounded-lg text-secondary hover:bg-surface-container-low transition-all" :class="collapsed ? 'mx-auto' : ''" title="Buka/tutup menu">
            <span class="material-symbols-outlined">menu</span>
        </button>
        <div x-show="!collapsed || mobileOpen" x-cloak class="flex-1 -ml-2">
            <img src="{{ asset('assets/img/logo-tipografi.png') }}" alt="KlikHadir" class="h-20 w-auto object-contain">
        </div>
        <button @click="closeMobile()" class="lg:hidden w-9 h-9 shrink-0 flex items-center justify-center rounded-lg text-secondary hover:bg-surface-container-low transition-all" title="Tutup menu">
            <span class="material-symbols-outlined">close</span>
        </button>
    </div>

    {{-- Menampilkan daftar menu navigasi sesuai role pengguna. --}}
    <nav class="flex-1 min-h-0 overflow-y-auto overflow-x-hidden">
        <div class="space-y-1 px-2">
            {{-- Menyiapkan fungsi penentu status aktif menu dan role pengguna yang sedang login. --}}
            @php
                // Menentukan status aktif tautan menu berdasarkan nama rute yang sedang dibuka.
                $isActive = fn (string $pattern) => request()->routeIs($pattern);
                // Menentukan kelas tampilan tautan menu sesuai status aktifnya.
                $linkClasses = fn (bool $active) => $active
                    ? 'flex items-center gap-3 rounded-lg text-primary bg-primary/10 px-3 py-2.5 font-semibold transition-all'
                    : 'flex items-center gap-3 rounded-lg text-secondary px-3 py-2.5 opacity-80 hover:bg-surface-container-low transition-all';
                // Mengambil role pengguna yang sedang login dari sesi untuk membatasi menu yang tampil.
                $role = session('auth_user')['role'];
            @endphp

            {{-- Membatasi tampilan menu Dashboard hanya untuk admin. --}}
            @if($role === 'admin')
            <a href="{{ route('dashboard') }}" class="{{ $linkClasses($isActive('dashboard')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Dashboard">
                <span class="material-symbols-outlined shrink-0">dashboard</span>
                <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Dashboard</span>
            </a>
            @endif

            {{-- Membatasi tampilan kelompok menu Master Data (Data Karyawan, Jabatan, dan Shift) hanya untuk admin. --}}
            @if($role === 'admin')
            <div>
                <button @click="toggleGroup('master')" class="w-full {{ $linkClasses($isActive('karyawan.*') || $isActive('jabatan.*') || $isActive('shift.*')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : 'justify-between'" title="Master Data">
                    <span class="flex items-center gap-3">
                        <span class="material-symbols-outlined shrink-0">groups</span>
                        <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Master Data</span>
                    </span>
                    <span class="material-symbols-outlined text-lg transition-transform" x-show="!collapsed || mobileOpen" x-cloak :class="groups.master ? 'rotate-180' : ''">expand_more</span>
                </button>
                <div x-show="groups.master && (!collapsed || mobileOpen)" x-cloak x-transition class="pl-11 pt-1 space-y-1">
                    <a href="{{ route('karyawan.index') }}" class="block py-2 text-body-md rounded-lg px-3 {{ $isActive('karyawan.*') ? 'text-primary font-semibold bg-primary/5' : 'text-secondary hover:bg-surface-container-low' }}">Data Karyawan</a>
                    <a href="{{ route('jabatan.index') }}" class="block py-2 text-body-md rounded-lg px-3 {{ $isActive('jabatan.*') ? 'text-primary font-semibold bg-primary/5' : 'text-secondary hover:bg-surface-container-low' }}">Jabatan</a>
                    <a href="{{ route('shift.index') }}" class="block py-2 text-body-md rounded-lg px-3 {{ $isActive('shift.*') ? 'text-primary font-semibold bg-primary/5' : 'text-secondary hover:bg-surface-container-low' }}">Shift</a>
                </div>
            </div>
            @endif

            {{-- Membatasi tampilan kelompok menu Presensi (Hari Libur, Pengajuan, dan Riwayat Presensi) hanya untuk admin. --}}
            @if($role === 'admin')
                <div>
                    <button @click="toggleGroup('presensi')" class="w-full {{ $linkClasses($isActive('presensi.*') || $isActive('izin.*') || $isActive('hari-libur.*')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : 'justify-between'" title="Presensi">
                        <span class="flex items-center gap-3">
                            <span class="material-symbols-outlined shrink-0">how_to_reg</span>
                            <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Presensi</span>
                        </span>
                        <span class="material-symbols-outlined text-lg transition-transform" x-show="!collapsed || mobileOpen" x-cloak :class="groups.presensi ? 'rotate-180' : ''">expand_more</span>
                    </button>
                    <div x-show="groups.presensi && (!collapsed || mobileOpen)" x-cloak x-transition class="pl-11 pt-1 space-y-1">
                        <a href="{{ route('hari-libur.index') }}" class="block py-2 text-body-md rounded-lg px-3 {{ $isActive('hari-libur.*') ? 'text-primary font-semibold bg-primary/5' : 'text-secondary hover:bg-surface-container-low' }}">Hari Libur</a>
                        <a href="{{ route('izin.index') }}" class="block py-2 text-body-md rounded-lg px-3 {{ $isActive('izin.*') ? 'text-primary font-semibold bg-primary/5' : 'text-secondary hover:bg-surface-container-low' }}">Pengajuan</a>
                        <a href="{{ route('presensi.riwayat') }}" class="block py-2 text-body-md rounded-lg px-3 {{ $isActive('presensi.riwayat*') ? 'text-primary font-semibold bg-primary/5' : 'text-secondary hover:bg-surface-container-low' }}">Riwayat Presensi</a>
                    </div>
                </div>
            @else
                {{-- Menampilkan menu Presensi Hari Ini, Pengajuan, dan Riwayat Presensi untuk karyawan. --}}
                <a href="{{ route('presensi.index') }}" class="{{ $linkClasses($isActive('presensi.index')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Presensi Hari Ini">
                    <span class="material-symbols-outlined shrink-0">how_to_reg</span>
                    <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Presensi Hari Ini</span>
                </a>
                <a href="{{ route('izin.index') }}" class="{{ $linkClasses($isActive('izin.*')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Pengajuan">
                    <span class="material-symbols-outlined shrink-0">event_note</span>
                    <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Pengajuan</span>
                </a>
                <a href="{{ route('presensi.riwayat') }}" class="{{ $linkClasses($isActive('presensi.riwayat*')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Riwayat Presensi">
                    <span class="material-symbols-outlined shrink-0">history</span>
                    <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Riwayat Presensi</span>
                </a>
            @endif

            {{-- Membatasi tampilan menu Rekap Presensi hanya untuk admin. --}}
            @if($role === 'admin')
            <a href="{{ route('laporan.rekap') }}" class="{{ $linkClasses($isActive('laporan.*')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Laporan">
                <span class="material-symbols-outlined shrink-0">bar_chart</span>
                <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Rekap Presensi</span>
            </a>
            @endif

            {{-- Membatasi tampilan menu Setting hanya untuk admin. --}}
            @if ($role === 'admin')
                <a href="{{ route('setting.edit') }}" class="{{ $linkClasses($isActive('setting.*')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Pengaturan">
                    <span class="material-symbols-outlined shrink-0">settings</span>
                    <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Pengaturan</span>
                </a>
            @endif
        </div>
    </nav>

    {{-- Menampilkan menu Profile dan tombol Logout pada bagian bawah sidebar. --}}
    <div class="mt-auto shrink-0 px-2 pt-4 space-y-1 border-t border-outline-variant/20">
        <a href="{{ route('profil.show') }}" class="flex items-center gap-3 text-secondary px-3 py-2.5 rounded-lg opacity-80 hover:bg-surface-container-low transition-all" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Profil">
            <span class="material-symbols-outlined shrink-0">person</span>
            <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Profil</span>
        </a>
        {{-- Menampilkan tombol/aksi untuk keluar dari sistem melalui permintaan logout. --}}
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="w-full flex items-center gap-3 text-error px-3 py-2.5 rounded-lg opacity-90 hover:bg-error-container/40 transition-all" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Logout">
                <span class="material-symbols-outlined shrink-0">logout</span>
                <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Logout</span>
            </button>
        </form>
    </div>
</aside>

{{-- Menampilkan area utama halaman dengan lebar yang menyesuaikan status sidebar. --}}
<main class="min-h-screen flex flex-col transition-all duration-200 ml-0" :class="collapsed ? 'lg:ml-sidebar_width_collapsed' : 'lg:ml-sidebar_width'">
    {{-- Menampilkan header berisi tombol menu mobile, tanggal hari ini, serta foto, nama, dan role pengguna. --}}
    <header class="sticky top-0 h-16 shrink-0 w-full bg-surface-container-lowest z-30 border-b border-outline-variant/30 shadow-sm transition-all duration-200">
        <div class="flex items-center justify-between w-full px-4 lg:px-container_padding h-full gap-3">
            <button @click="openMobile()" class="lg:hidden shrink-0 w-9 h-9 flex items-center justify-center rounded-lg text-secondary hover:bg-surface-container-high transition-all" title="Buka menu">
                <span class="material-symbols-outlined">menu</span>
            </button>
            {{-- Menampilkan tanggal hari ini dalam format bahasa Indonesia. --}}
            <div class="flex-1 flex items-center gap-2" x-data="{ now: '' }" x-init="now = new Date().toLocaleDateString('id-ID', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })">
                <span class="material-symbols-outlined text-primary text-[20px]">calendar_today</span>
                <span class="font-label-md text-label-md text-on-surface-variant hidden sm:inline" x-text="now"></span>
            </div>
            {{-- Mengarahkan pengguna ke halaman profil melalui foto dan nama pada header. --}}
            <div class="flex items-center gap-3">
                <a href="{{ route('profil.show') }}" class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-full bg-secondary-container overflow-hidden border border-outline-variant flex items-center justify-center">
                        {{-- Menampilkan foto profil pengguna, atau ikon bawaan ketika foto belum tersedia. --}}
                        @if($fotoHeader = \App\Support\FotoProfil::url())
                            <img src="{{ $fotoHeader }}" alt="Foto profil" class="w-full h-full object-cover">
                        @else
                            <span class="material-symbols-outlined text-on-secondary-container text-lg" style="font-variation-settings: 'FILL' 1;">person</span>
                        @endif
                    </div>
                    <div class="text-left hidden md:block">
                        <p class="text-body-md font-semibold leading-tight">{{ session('auth_user')['nama'] }}</p>
                        <p class="text-caption text-on-surface-variant capitalize">{{ session('auth_user')['role'] }}</p>
                    </div>
                </a>
            </div>
        </div>
    </header>

    {{-- Menampilkan konten halaman turunan pada area utama. --}}
    <div class="flex-1 w-full pb-6 px-4 lg:px-container_padding max-w-[1600px] mx-auto space-y-card_gap mt-6">
        @yield('content')
    </div>

    {{-- Menampilkan footer hak cipta aplikasi. --}}
    <footer class="text-center text-caption text-on-surface-variant/50 py-6">
        &copy; {{ now()->year }} KlikHadir. All rights reserved.
    </footer>
</main>

{{-- Menampilkan komponen toast untuk pesan sukses atau error dari sesi. --}}
@include('components.toast')
{{-- Menyediakan titik untuk menambahkan skrip tambahan dari halaman turunan. --}}
@stack('scripts')
</body>
</html>