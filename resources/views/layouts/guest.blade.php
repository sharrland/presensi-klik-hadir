{{-- Digunakan sebagai layout dasar untuk halaman tanpa otentikasi, seperti halaman login. --}}
<!DOCTYPE html>
<html lang="id" class="h-full overflow-hidden">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'Login') - KlikHadir</title>
<link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block">
<script src="{{ asset('assets/vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
{{-- Query string versi (mtime file) pada asset LOKAL, dan Alpine.js disajikan lokal
     (public/assets/js/alpinejs.min.js) alih-alih dari CDN - lihat komentar lengkap pada
     alasannya di resources/views/layouts/app.blade.php, tepat sebelum baris Alpine yang sama
     di sana. Halaman Login memakai layout INI (guest.blade.php), BUKAN app.blade.php, jadi
     perbaikan yang sama perlu diterapkan terpisah di sini juga - keduanya sebelumnya
     masing-masing memuat Alpine dari CDN secara independen. --}}
@php
    $assetV = fn (string $path) => asset($path) . '?v=' . (file_exists(public_path($path)) ? filemtime(public_path($path)) : time());
@endphp
<script src="{{ $assetV('assets/js/app.js') }}" defer></script>
<script src="{{ $assetV('assets/js/alpinejs.min.js') }}" defer></script>
<link rel="stylesheet" href="{{ $assetV('assets/css/app.css') }}">
{{-- Tailwind hasil build lokal (menggantikan Tailwind Play CDN); dimuat setelah app.css agar urutan cascade sama seperti sebelumnya. --}}
<link rel="stylesheet" href="{{ $assetV('assets/css/tailwind.css') }}">
</head>
<body class="bg-surface h-full overflow-hidden flex items-stretch justify-center text-on-surface">
    {{-- Menampilkan konten halaman spesifik (mis. halaman login) yang menggunakan layout guest ini. --}}
    @yield('content')
    {{-- Menampilkan komponen notifikasi toast pada halaman guest, digunakan untuk pesan sukses/gagal dari proses login. --}}
    @include('components.toast')
</body>
</html>