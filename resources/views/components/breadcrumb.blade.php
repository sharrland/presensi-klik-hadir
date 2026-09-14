@props(['items' => []])
{{-- Menampilkan navigasi halaman berdasarkan urutan breadcrumb. --}}
<nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-caption text-on-surface-variant mb-1">
    @foreach($items as $i => $item)
        @if($i > 0)
            <span class="material-symbols-outlined text-[14px] text-on-surface-variant/40">chevron_right</span>
        @endif
        {{-- Menampilkan tautan atau halaman aktif berdasarkan urutan item. --}}
        @if(!empty($item['url']) && !$loop->last)
            <a href="{{ $item['url'] }}" class="hover:text-primary hover:underline underline-offset-2 transition-all">{{ $item['label'] }}</a>
        @else
            <span class="font-semibold text-primary" @if($loop->last) aria-current="page" @endif>{{ $item['label'] }}</span>
        @endif
    @endforeach
</nav>