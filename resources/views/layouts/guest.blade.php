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
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="{{ asset('assets/js/app.js') }}" defer></script>
<script src="{{ asset('assets/js/tailwind-config.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
<link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
</head>
<body class="bg-surface h-full overflow-hidden flex items-stretch justify-center text-on-surface">
    {{-- Menampilkan konten halaman spesifik (mis. halaman login) yang menggunakan layout guest ini. --}}
    @yield('content')
    {{-- Menampilkan komponen notifikasi toast pada halaman guest, digunakan untuk pesan sukses/gagal dari proses login. --}}
    @include('components.toast')
</body>
</html>