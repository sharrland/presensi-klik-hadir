{{-- Menampilkan judul halaman beserta breadcrumb, subjudul, dan slot aksi. --}}
@props(['title', 'subtitle' => null, 'breadcrumb' => null])
<div>
    {{-- Menampilkan navigasi breadcrumb jika data breadcrumb disediakan. --}}
    @if($breadcrumb)
        <x-breadcrumb :items="$breadcrumb" />
    @endif
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-on-surface">{{ $title }}</h1>
            {{-- Menampilkan subjudul halaman jika disediakan. --}}
            @if($subtitle)
                <p class="text-body-md text-on-surface-variant mt-0.5">{{ $subtitle }}</p>
            @endif
        </div>
        {{-- Menampilkan slot aksi (tombol/aksi) halaman jika disediakan. --}}
        @isset($action)
            <div class="shrink-0 no-print">{{ $action }}</div>
        @endisset
    </div>
</div>