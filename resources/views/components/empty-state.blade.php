{{-- Menampilkan tampilan khusus ketika data tidak tersedia. --}}
@props(['icon' => 'inventory_2', 'title' => 'Belum ada data', 'caption' => null])
<div class="py-16 flex flex-col items-center justify-center text-center">
    <span class="material-symbols-outlined text-4xl text-on-surface-variant/30 mb-2">{{ $icon }}</span>
    <p class="font-semibold text-on-surface-variant">{{ $title }}</p>
    {{-- Menampilkan keterangan tambahan jika disediakan. --}}
    @if($caption)
        <p class="text-caption text-primary mt-1">{{ $caption }}</p>
    @endif
</div>