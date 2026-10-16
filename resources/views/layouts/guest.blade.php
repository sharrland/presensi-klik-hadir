{{-- Digunakan sebagai kerangka halaman dasar untuk halaman tamu (belum login), seperti halaman login, yang memuat metadata, aset, dan area konten. --}}
<!DOCTYPE html>
<html lang="id" class="h-full overflow-hidden">
<head>
{{-- Menyediakan metadata dasar halaman dan judul yang dapat diatur oleh halaman turunan. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'Login') - KlikHadir</title>
{{-- Menampilkan ikon aplikasi (favicon) untuk berbagai ukuran dan perangkat. --}}
<link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
{{-- Memuat font Inter dan ikon Material Symbols dari Google Fonts untuk tampilan antarmuka. --}}
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block">
{{-- Memuat pustaka SweetAlert2 untuk dialog dan notifikasi pada halaman. --}}
<script src="{{ asset('assets/vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
{{-- Menyiapkan fungsi penambah versi aset berdasarkan waktu perubahan file agar browser memuat berkas terbaru. --}}
@php
    // Menyiapkan fungsi untuk menambahkan versi (waktu perubahan file) pada URL aset agar browser memuat berkas terbaru.
    $assetV = fn (string $path) => asset($path) . '?v=' . (file_exists(public_path($path)) ? filemtime(public_path($path)) : time());
@endphp
{{-- Memuat skrip aplikasi dan Alpine.js serta stylesheet aplikasi dan Tailwind dengan penanda versi aset. --}}
<script src="{{ $assetV('assets/js/app.js') }}" defer></script>
<script src="{{ $assetV('assets/js/alpinejs.min.js') }}" defer></script>
<link rel="stylesheet" href="{{ $assetV('assets/css/app.css') }}">
<link rel="stylesheet" href="{{ $assetV('assets/css/tailwind.css') }}">
</head>
{{-- Menampilkan badan halaman tamu dengan tampilan tanpa gulir dan konten berada di tengah. --}}
<body class="bg-surface h-full overflow-hidden flex items-stretch justify-center text-on-surface">
    {{-- Menampilkan konten halaman turunan pada area utama. --}}
    @yield('content')
    {{-- Menampilkan komponen toast untuk pesan sukses atau error dari sesi. --}}
    @include('components.toast')
</body>
</html>