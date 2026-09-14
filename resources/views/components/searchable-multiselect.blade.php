{{-- Menyediakan komponen dropdown pencarian dengan pilihan lebih dari satu (multi-select). --}}
@props([
    'name' => null,
    'items' => [],           // Menampilkan daftar opsi: [['value' => ..., 'label' => ...], ...]
    'selected' => [],         // Menyimpan array nilai yang terpilih di awal
    'placeholder' => 'Pilih',
    'searchPlaceholder' => 'Cari...',
])
<div {{ $attributes->except('class') }}
     class="relative {{ $attributes->get('class', 'w-full') }}"
     x-data="searchableMultiSelect({{ Js::from(collect($items)->values()) }}, {{ Js::from(collect($selected)->map(fn ($v) => (string) $v)->values()) }}, {{ Js::from($placeholder) }})"
     @click.outside="closeList()">
    {{-- Menyediakan input tersembunyi untuk setiap nilai yang terpilih agar terkirim bersama form. --}}
    @if($name)
        <template x-for="v in selected" :key="v">
            <input type="hidden" name="{{ $name }}[]" :value="v">
        </template>
    @endif
    {{-- Menampilkan tombol/aksi untuk membuka atau menutup daftar pilihan. --}}
    <button type="button" @click="open ? closeList() : openList()"
        class="flex items-center gap-2 w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md text-left">
        <span x-text="selectedLabel" :class="hasSelection ? '' : 'text-on-surface-variant/50'" class="flex-1 min-w-0 truncate"></span>
        <span class="material-symbols-outlined text-[18px] text-on-surface-variant/50 flex-shrink-0">expand_more</span>
    </button>
    {{-- Menampilkan daftar pilihan beserta kolom pencarian ketika dropdown terbuka. --}}
    <div x-show="open" x-cloak x-transition
        class="absolute z-20 mt-1 w-full min-w-[240px] bg-surface-container-lowest border border-outline-variant rounded-lg shadow-lg overflow-hidden">
        <div class="p-2 border-b border-outline-variant/30">
            <input x-ref="searchInput" x-model="query" type="text" placeholder="{{ $searchPlaceholder }}"
                class="w-full px-3 py-2 rounded-md border border-outline-variant text-body-sm form-input-focus"
                @keydown.escape="closeList()" @keydown.down.prevent="highlightNext()" @keydown.up.prevent="highlightPrev()" @keydown.enter.prevent="toggleHighlighted()">
        </div>
        <ul class="max-h-60 overflow-y-auto">
            <template x-for="(item, idx) in filteredItems" :key="item.value">
                <li @click="toggle(item)"
                    class="px-3 py-2 text-body-sm cursor-pointer hover:bg-surface-container-low flex items-center gap-2"
                    :class="idx === highlighted ? 'bg-surface-container-low' : ''">
                    <input type="checkbox" :checked="isSelected(item)" tabindex="-1"
                        class="w-4 h-4 rounded border-outline-variant text-primary focus:ring-primary pointer-events-none">
                    <span x-text="item.label" :class="isSelected(item) ? 'font-semibold text-primary' : ''"></span>
                </li>
            </template>
            {{-- Menampilkan pesan ketika hasil pencarian tidak ditemukan. --}}
            <li x-show="filteredItems.length === 0" class="px-3 py-2 text-body-sm text-on-surface-variant/50 italic">Tidak ditemukan</li>
        </ul>
    </div>
</div>