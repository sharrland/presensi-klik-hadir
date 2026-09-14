@props(['paginator', 'itemLabel' => 'items'])
{{-- Menampilkan navigasi halaman untuk daftar data yang dipaginasi. --}}
<div class="flex items-center justify-between px-5 py-4 border-t border-outline-variant/20 flex-wrap gap-3">
    {{-- Menampilkan data jumlah item dari hasil paginasi. --}}
    <span class="text-caption text-on-surface-variant">
        Showing {{ $paginator->firstItem() ?? 0 }} to {{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }} {{ $itemLabel }}
    </span>

    {{-- Menampilkan navigasi halaman berdasarkan jumlah halaman yang tersedia. --}}
    @if($paginator->hasPages())
        <div class="flex items-center gap-1">
            {{-- Menampilkan tombol/aksi untuk berpindah ke halaman sebelumnya. --}}
            <a href="{{ $paginator->previousPageUrl() ?? '#' }}"
               class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary {{ $paginator->onFirstPage() ? 'opacity-40 pointer-events-none' : 'hover:bg-surface-container-low' }}">
                <span class="material-symbols-outlined text-[18px]">chevron_left</span>
            </a>

            @php
                // Menghitung rentang nomor halaman berdasarkan halaman aktif.
                $current = $paginator->currentPage();
                $last = $paginator->lastPage();
                $window = 1;
            @endphp
            {{-- Menampilkan daftar nomor halaman berdasarkan rentang yang ditentukan. --}}
            @for($p = max(1, $current - $window); $p <= min($last, $current + $window); $p++)
                <a href="{{ $paginator->url($p) }}"
                   class="w-8 h-8 flex items-center justify-center rounded-lg text-caption font-bold {{ $p === $current ? 'bg-primary-container text-on-primary-container' : 'border border-outline-variant text-secondary hover:bg-surface-container-low' }}">
                    {{ $p }}
                </a>
            @endfor

            {{-- Menampilkan tombol/aksi untuk berpindah ke halaman berikutnya. --}}
            <a href="{{ $paginator->nextPageUrl() ?? '#' }}"
               class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary {{ $paginator->hasMorePages() ? 'hover:bg-surface-container-low' : 'opacity-40 pointer-events-none' }}">
                <span class="material-symbols-outlined text-[18px]">chevron_right</span>
            </a>
        </div>
    @else
        <div class="flex items-center gap-1">
            <span class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary opacity-40">
                <span class="material-symbols-outlined text-[18px]">chevron_left</span>
            </span>
            <span class="w-8 h-8 flex items-center justify-center rounded-lg bg-primary-container text-on-primary-container text-caption font-bold">1</span>
            <span class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary opacity-40">
                <span class="material-symbols-outlined text-[18px]">chevron_right</span>
            </span>
        </div>
    @endif
</div>