<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'Dashboard') - KlikHadir</title>
<link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block">
<script src="{{ asset('assets/vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
{{-- Menambahkan query string versi (mtime file) pada URL SETIAP asset LOKAL (bukan CDN pihak
     ketiga, yang sudah otomatis ter-versi lewat nomor rilisnya sendiri di URL) - sidebar.js,
     ui.js, presensi.js, app.js, tailwind-config.js, app.css. Tanpa ini, asset() menghasilkan
     URL yang SELALU SAMA walau isi filenya berubah, sehingga browser boleh saja terus memakai
     salinan lama dari cache tanpa pernah sadar ada versi baru - persis kerawanan yang sama yang
     sebelumnya membuat .h-app-sidebar terpaksa didefinisikan ulang inline di bawah (lihat
     komentarnya). Dampak paling parah dari cache basi pada skrip Alpine (sidebar.js/ui.js) BUKAN
     sekadar tampilan lama - begitu salah satu skrip ini gagal ter-muat/ter-eksekusi versi
     terbarunya, Alpine.data('sidebarState'/'searchableSelect') tidak pernah terdaftar, sehingga
     SELURUH x-data yang bergantung padanya rusak total: tombol (mis. toggle submenu Presensi di
     sidebar) berhenti merespons klik sama sekali, dan elemen yang seharusnya tersembunyi sampai
     Alpine memprosesnya (x-cloak/x-show, mis. panel dropdown "Cari bulan/tahun") malah tetap
     tampil apa adanya sejak halaman dimuat - dua gejala yang justru cocok dengan cache basi. --}}
@php
    $assetV = fn (string $path) => asset($path) . '?v=' . (file_exists(public_path($path)) ? filemtime(public_path($path)) : time());
@endphp
{{-- Memuat skrip pendaftar komponen Alpine.data() sebelum skrip inti Alpine di bawahnya.
     Skrip Alpine yang dimuat dengan defer akan langsung memanggil start() begitu proses
     loading selesai (tidak menunggu DOMContentLoaded), sehingga pendaftaran Alpine.data()
     yang dimuat setelahnya akan terlambat dan memicu error "X is not defined" pada x-data. --}}
<script src="{{ $assetV('assets/js/sidebar.js') }}" defer></script>

<script src="{{ $assetV('assets/js/ui.js') }}" defer></script>
<script src="{{ $assetV('assets/js/presensi.js') }}" defer></script>
{{-- Modul Face Recognition: hanya memuat pustaka + model saat benar-benar dibutuhkan (presensi karyawan dan form foto karyawan). --}}
<script src="{{ $assetV('assets/js/face-verifier.js') }}" defer></script>
<script src="{{ $assetV('assets/js/app.js') }}" defer></script>
{{-- Alpine.js SEKARANG DISAJIKAN LOKAL (bukan dari CDN cdn.jsdelivr.net) memakai file
     public/assets/js/alpinejs.min.js - salinan identik dari build resmi yang sebelumnya
     dimuat dari CDN (npm alpinejs@3.17.4, dist/cdn.min.js). Sebelumnya, KALAU koneksi ke
     cdn.jsdelivr.net gagal/diblokir (firewall kantor/kampus, ad-blocker, DNS bermasalah,
     dsb), Alpine TIDAK PERNAH ter-load SAMA SEKALI - dan karena Alpine adalah satu-satunya
     mesin di balik x-data/x-show/x-cloak/@click di SELURUH halaman (termasuk hal sesederhana
     ikon mata show/hide password di halaman Login, yang x-data-nya inline dan tidak
     bergantung pada sidebar.js/ui.js sama sekali), kegagalan itu membuat SEMUA fitur
     interaktif mati total tanpa satu pun baris kode aplikasi yang sebenarnya salah - persis
     gejala yang terjadi (submenu sidebar tidak merespons klik, ikon mata password hilang,
     elemen x-cloak yang seharusnya tersembunyi malah tetap tampil). Menyajikannya dari server
     sendiri menghilangkan sepenuhnya risiko itu, sekaligus mempercepat pemuatan halaman
     (tidak perlu request tambahan ke domain luar). --}}
<script src="{{ $assetV('assets/js/alpinejs.min.js') }}" defer></script>
<link rel="stylesheet" href="{{ $assetV('assets/css/app.css') }}">
{{-- Tailwind hasil build lokal (menggantikan Tailwind Play CDN); dimuat setelah app.css agar urutan cascade sama seperti sebelumnya. --}}
<link rel="stylesheet" href="{{ $assetV('assets/css/tailwind.css') }}">
{{-- Mendefinisikan ulang .h-app-sidebar di sini (bukan hanya di app.css) secara sengaja duplikat: blok
     <style> inline ini SELALU ikut termuat bersama HTML halaman itu sendiri, sehingga aturan tinggi drawer
     mobile ini tidak pernah bergantung pada file app.css eksternal berhasil ter-upload/ter-deploy bersamaan
     dengan perubahan file ini. app.css di atas SUDAH memakai query string versi ($assetV, lihat komentar
     di bagian atas <head>) sehingga risiko tersangkut cache lama sudah jauh berkurang, tapi duplikasi
     inline ini tetap dipertahankan sebagai lapisan pengaman tambahan yang sama sekali tidak bergantung
     pada file eksternal manapun berhasil dimuat.
     Tanpa aturan tinggi ini, elemen <aside> yang position:fixed tanpa CSS height eksplisit hanya akan
     setinggi kontennya sendiri (shrink-to-fit) alih-alih memenuhi layar, sehingga drawer terlihat berhenti
     di tengah layar dengan area kosong/backdrop gelap di bawahnya - persis seperti yang terjadi ketika
     aturan ini belum ikut ter-deploy. --}}
<style>
.h-app-sidebar {
    height: 100vh;
    height: 100dvh;
}
</style>
{{-- Menyediakan slot tambahan bagi halaman turunan untuk memuat CSS khusus halaman tersebut. --}}
@stack('styles')
</head>
{{-- Menentukan status awal grup menu sidebar (terbuka/tertutup) berdasarkan rute yang sedang aktif. --}}
<body class="text-on-surface bg-background"
      x-data="sidebarState({
        master: {{ request()->routeIs(['karyawan.*', 'jabatan.*', 'shift.*']) ? 'true' : 'false' }},
        presensi: {{ request()->routeIs(['presensi.*', 'izin.*', 'hari-libur.*']) ? 'true' : 'false' }},
        laporan: {{ request()->routeIs('laporan.*') ? 'true' : 'false' }},
        pengaturan: {{ request()->routeIs(['setting.*']) ? 'true' : 'false' }},
      })">

{{-- Menampilkan backdrop drawer sidebar pada tampilan mobile.
     Menggunakan z-index yang sangat tinggi agar backdrop dan drawer selalu
     tampil di atas komponen pihak ketiga yang memiliki z-index tinggi pada
     area konten, misalnya peta Leaflet di halaman Setting Presensi >
     Tentukan Lokasi yang memakai z-index hingga sekitar 700-1000. --}}
<div x-show="mobileOpen" x-cloak @click="closeMobile()" x-transition.opacity class="fixed inset-0 bg-black/40 z-[9998] lg:hidden"></div>

{{-- Menampilkan sidebar navigasi utama, dapat dilipat (collapsed) pada layar besar dan berupa drawer pada layar mobile.
     Menggunakan h-app-sidebar (100dvh dengan fallback 100vh, lihat app.css) alih-alih h-screen (100vh) bawaan
     Tailwind, agar tinggi drawer selalu pas dengan viewport yang benar-benar terlihat di browser mobile
     (address bar tidak ikut dihitung sebagai area tersembunyi), sehingga footer Profile/Logout di bagian
     bawah selalu terlihat dan tidak pernah terdorong ke luar layar. --}}
<aside class="fixed left-0 top-0 h-app-sidebar flex flex-col py-6 border-r border-outline-variant/30 bg-surface-container-lowest z-[9999] transition-all duration-200 w-[260px]"
       :class="[
            collapsed ? 'lg:w-sidebar_width_collapsed' : 'lg:w-sidebar_width',
            mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
       ]">

    {{-- Menampilkan logo aplikasi beserta tombol untuk melipat/menutup sidebar. --}}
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

    <nav class="flex-1 min-h-0 overflow-y-auto overflow-x-hidden">
        <div class="space-y-1 px-2">
            @php
                // Menentukan status aktif tautan menu berdasarkan nama rute saat
                // ini, kelas tampilan tautan sesuai status aktifnya, dan role
                // pengguna yang sedang login untuk membatasi menu yang tampil.
                $isActive = fn (string $pattern) => request()->routeIs($pattern);
                $linkClasses = fn (bool $active) => $active
                    ? 'flex items-center gap-3 rounded-lg text-primary bg-primary/10 px-3 py-2.5 font-semibold transition-all'
                    : 'flex items-center gap-3 rounded-lg text-secondary px-3 py-2.5 opacity-80 hover:bg-surface-container-low transition-all';
                $role = session('auth_user')['role'];
            @endphp

            {{-- Membatasi tampilan menu Dashboard berdasarkan role admin; karyawan langsung diarahkan ke menu Presensi. --}}
            @if($role === 'admin')
            <a href="{{ route('dashboard') }}" class="{{ $linkClasses($isActive('dashboard')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Dashboard">
                <span class="material-symbols-outlined shrink-0">dashboard</span>
                <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Dashboard</span>
            </a>
            @endif

            {{-- Membatasi tampilan menu Master Data (Data Karyawan, Jabatan, Shift) berdasarkan role admin. --}}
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

            {{-- Mengarahkan tampilan menu Presensi ke struktur berbeda sesuai role pengguna. --}}
            @if($role === 'admin')
                {{-- Menampilkan submenu Presensi (Hari Libur, Pengajuan, Riwayat Presensi) untuk role admin. --}}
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
                {{-- Menampilkan menu Presensi berupa tiga tautan datar tanpa submenu untuk role karyawan. --}}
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

            {{-- Membatasi tampilan menu Laporan/Rekap Presensi berdasarkan role admin. --}}
            @if($role === 'admin')
            <a href="{{ route('laporan.rekap') }}" class="{{ $linkClasses($isActive('laporan.*')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Laporan">
                <span class="material-symbols-outlined shrink-0">bar_chart</span>
                <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Rekap Presensi</span>
            </a>
            @endif

            {{-- Membatasi tampilan menu Setting berdasarkan role admin. --}}
            @if ($role === 'admin')
                <a href="{{ route('setting.edit') }}" class="{{ $linkClasses($isActive('setting.*')) }}" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Setting">
                    <span class="material-symbols-outlined shrink-0">settings</span>
                    <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Setting</span>
                </a>
            @endif
        </div>
    </nav>

    {{-- Menampilkan tautan ke halaman Profile beserta tombol Logout di bagian bawah sidebar. --}}
    <div class="mt-auto shrink-0 px-2 pt-4 space-y-1 border-t border-outline-variant/20">
        <a href="{{ route('profil.show') }}" class="flex items-center gap-3 text-secondary px-3 py-2.5 rounded-lg opacity-80 hover:bg-surface-container-low transition-all" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Profile">
            <span class="material-symbols-outlined shrink-0">person</span>
            <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Profile</span>
        </a>
        {{-- Mengarahkan pengguna keluar dari aplikasi melalui proses logout. --}}
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="w-full flex items-center gap-3 text-error px-3 py-2.5 rounded-lg opacity-90 hover:bg-error-container/40 transition-all" :class="(collapsed && !mobileOpen) ? 'justify-center' : ''" title="Logout">
                <span class="material-symbols-outlined shrink-0">logout</span>
                <span class="font-label-md text-label-md whitespace-nowrap" x-show="!collapsed || mobileOpen" x-cloak>Logout</span>
            </button>
        </form>
    </div>
</aside>

{{-- Menampilkan area konten utama beserta header atas dan footer aplikasi.
     Menggunakan flex flex-col (bukan sekadar block) agar <header> di bawah ini, walau
     position-nya sticky, tetap ikut dihitung dalam alur normal dokumen oleh flexbox,
     sehingga ruang yang disediakan untuk header SELALU sama dengan tinggi asli
     elemennya - lihat penjelasan lengkap pada komentar di <header>. --}}
<main class="min-h-screen flex flex-col transition-all duration-200 ml-0" :class="collapsed ? 'lg:ml-sidebar_width_collapsed' : 'lg:ml-sidebar_width'">
    {{-- Menampilkan header berisi tombol buka menu (mobile), tanggal hari ini, dan informasi akun yang sedang login.
         SENGAJA memakai `sticky top-0`, BUKAN `fixed`. Sebelumnya header memakai `fixed` (dikeluarkan
         dari alur dokumen) dan konten di bawahnya "dipaksa" turun memakai margin angka tetap (mt-24)
         yang hanya menerka-nerka tinggi header (h-16 = 64px). Angka tebakan itu gampang meleset -
         misalnya saat nama/role pengguna yang panjang atau ukuran font browser yang diperbesar membuat
         header sesungguhnya lebih tinggi dari h-16 - dan begitu meleset, header (yang fixed, tidak
         didorong siapa pun) akan menimpa/menutupi bagian atas konten halaman.
         Dengan `sticky` di dalam <main> yang flex-col, header tetap mengambang di atas layar saat
         discroll (perilaku sama seperti fixed), TAPI ruang untuknya tetap dihitung otomatis oleh
         browser sesuai tinggi asli elemen - bukan angka tebakan - sehingga konten tidak akan pernah
         tertimpa berapa pun tinggi header itu berubah nantinya. Sebagai konsekuensinya, header kini
         otomatis mengikuti lebar <main> (yang sudah punya margin-left sesuai lebar sidebar di atas),
         sehingga kelas lebar/offset kiri yang sebelumnya harus disinkronkan manual dengan status
         collapsed sidebar (margin/lebar sidebar yang dihitung dengan calc, dst) tidak diperlukan lagi. --}}
    <header class="sticky top-0 h-16 shrink-0 w-full bg-surface-container-lowest z-30 border-b border-outline-variant/30 shadow-sm transition-all duration-200">
        <div class="flex items-center justify-between w-full px-4 lg:px-container_padding h-full gap-3">
            <button @click="openMobile()" class="lg:hidden shrink-0 w-9 h-9 flex items-center justify-center rounded-lg text-secondary hover:bg-surface-container-high transition-all" title="Buka menu">
                <span class="material-symbols-outlined">menu</span>
            </button>
            {{-- Menampilkan tanggal hari ini dalam format lengkap berbahasa Indonesia. --}}
            <div class="flex-1 flex items-center gap-2" x-data="{ now: '' }" x-init="now = new Date().toLocaleDateString('id-ID', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })">
                <span class="material-symbols-outlined text-primary text-[20px]">calendar_today</span>
                <span class="font-label-md text-label-md text-on-surface-variant hidden sm:inline" x-text="now"></span>
            </div>
            {{-- Menampilkan nama dan role pengguna yang sedang login sekaligus sebagai tautan ke halaman Profile. --}}
            <div class="flex items-center gap-3">
                <a href="{{ route('profil.show') }}" class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-full bg-secondary-container overflow-hidden border border-outline-variant flex items-center justify-center">
                        {{-- Menampilkan foto karyawan (diunggah admin) pada ikon profil di header untuk role karyawan; selain itu ikon orang. --}}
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

    {{-- Menampilkan konten halaman spesifik yang menggunakan layout ini.
         mt-6 di sini murni jarak visual (napas) antara header dan konten, BUKAN kompensasi
         tinggi header seperti mt-24 sebelumnya - ruang untuk header sendiri sudah otomatis
         disediakan oleh flexbox (lihat komentar pada <header> di atas), jadi nilai ini aman
         diubah bebas tanpa risiko konten jadi tertimpa header. --}}
    <div class="flex-1 w-full pb-6 px-4 lg:px-container_padding max-w-[1600px] mx-auto space-y-card_gap mt-6">
        @yield('content')
    </div>

    {{-- Menampilkan keterangan hak cipta aplikasi. --}}
    <footer class="text-center text-caption text-on-surface-variant/50 py-6">
        &copy; {{ now()->year }} KlikHadir. All rights reserved.
    </footer>
</main>

{{-- Menampilkan komponen notifikasi toast pada seluruh halaman yang menggunakan layout ini. --}}
@include('components.toast')
{{-- Menyediakan slot tambahan bagi halaman turunan untuk memuat skrip JavaScript khusus halaman tersebut. --}}
@stack('scripts')
</body>
</html>