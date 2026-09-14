{{-- Menampilkan halaman kerangka (layout) bersama untuk semua tampilan error (403, 404, 419, 429, 500, 503). --}}
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title', 'Terjadi Kesalahan') - KlikHadir</title>
<link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block">
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script src="{{ asset('assets/js/tailwind-config.js') }}"></script>
<link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
</head>
<body class="bg-surface h-full text-on-surface">
    <div class="min-h-screen flex items-center justify-center px-4 py-10">
        <div class="w-full max-w-md text-center">
            <img src="{{ asset('assets/img/logo-tipografi.png') }}" alt="KlikHadir" class="h-16 mx-auto mb-8 object-contain">

            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
                <span class="material-symbols-outlined text-5xl text-primary/60 mb-3">@yield('icon', 'error')</span>
                <p class="text-2xl font-bold mb-2">@yield('heading', 'Terjadi Kesalahan')</p>
                <p class="text-body-md text-on-surface-variant mb-6">@yield('message', 'Silakan coba lagi.')</p>

                {{-- Menampilkan konten tambahan opsional milik masing-masing halaman error (mis. keterangan waktu tunggu pada 429). --}}
                @hasSection('extra')
                    <div class="mb-6">@yield('extra')</div>
                @endif

                {{-- Menentukan tujuan tombol kembali berdasarkan status login dan role pengguna. --}}
                @php
                    $sudahLogin = session('auth_user') !== null;
                    $tujuan = $sudahLogin
                        ? (session('auth_user')['role'] === 'admin' ? route('dashboard') : route('presensi.index'))
                        : route('login');
                    $labelTombol = $sudahLogin ? 'Kembali ke Beranda' : 'Kembali ke Halaman Login';
                @endphp
                {{-- Mengarahkan pengguna ke beranda atau halaman login melalui tombol ini. --}}
                <a href="{{ $tujuan }}"
                    class="inline-flex items-center justify-center gap-2 bg-primary text-on-primary font-semibold px-6 py-3 rounded-lg hover:shadow-md transition-all w-full">
                    <span class="material-symbols-outlined text-[20px]">home</span>
                    {{ $labelTombol }}
                </a>
            </div>
        </div>
    </div>
</body>
</html>