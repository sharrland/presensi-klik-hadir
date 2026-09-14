{{-- Menyediakan input pencarian dan pemilihan tunggal (single-select) dengan daftar item yang dapat difilter. --}}
@props([
    'name' => null,
    // Menyediakan daftar opsi dalam bentuk array [['value' => ..., 'label' => ...], ...].
    'items' => [],
    'selected' => null,
    'placeholder' => 'Pilih',
    'searchPlaceholder' => 'Cari...',
    // Menyediakan opsi "kosongkan pilihan" (mis. "Tidak ada supplier" / "Semua Kategori").
    // Kosongkan untuk field wajib yang tidak memiliki opsi "tanpa pilihan".
    'clearLabel' => null,
    // Menentukan apakah form (filter GET) langsung disubmit begitu sebuah opsi dipilih.
    'autoSubmit' => false,
    // Menyediakan pengalihan browser ke URL tertentu saat opsi dipilih, sebagai pengganti submit form.
    // Contoh: "/laporan/rekap/detail/__VALUE__?tahun=2026" - "__VALUE__" diganti dengan nilai yang dipilih.
    // Lebih diprioritaskan daripada autoSubmit.
    'navigateTemplate' => null,
    // Menyediakan x-ref opsional agar komponen Alpine lain dapat membaca/mengatur nilai komponen ini melalui Alpine.$data().
    'ref' => null,
    // Menentukan gaya tampilan pill (rounded-full) agar selaras dengan filter bar (kotak pencarian, input tanggal);
    // default rounded-lg dipakai untuk field form biasa.
    'pill' => false,
    // Menentukan apakah clearLabel merupakan pilihan yang valid dan lengkap (mis. "Semua Karyawan" pada Hari Libur),
    // sehingga ditampilkan solid, bukan pudar seperti placeholder "belum dipilih".
    'clearIsValue' => false,
])
<div {{ $attributes->except('class') }}
     @if($ref) x-ref="{{ $ref }}" @endif
     class="relative {{ $attributes->get('class', 'w-full') }}"
     x-data="searchableSelect({{ Js::from(collect($items)->values()) }}, {{ Js::from((string) ($selected ?? '')) }}, {{ Js::from($clearLabel ?? $placeholder) }}, {{ $autoSubmit ? 'true' : 'false' }}, {{ Js::from($navigateTemplate) }}, {{ $clearIsValue ? 'true' : 'false' }})"
     @click.outside="closeList()">
    {{-- Menyediakan input tersembunyi untuk menyimpan nilai terpilih yang akan dikirim bersama form. --}}
    @if($name)
        <input type="hidden" name="{{ $name }}" :value="selectedValue">
    @endif
    <button type="button" @click="open ? closeList() : openList()"
        class="relative flex items-center w-full pl-4 pr-9 py-2.5 {{ $pill ? 'rounded-full' : 'rounded-lg' }} border border-outline-variant bg-surface-container-lowest text-body-md text-left">
        <span x-text="selectedLabel" :class="hasSelection ? '' : 'text-on-surface-variant/50'" class="block w-full truncate"></span>
        <span class="material-symbols-outlined text-[18px] text-on-surface-variant/50 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none">expand_more</span>
    </button>
    <div x-show="open" x-cloak x-transition
        class="absolute z-20 mt-1 w-full min-w-[240px] bg-surface-container-lowest border border-outline-variant rounded-lg shadow-lg overflow-hidden">
        <div class="p-2 border-b border-outline-variant/30">
            <input x-ref="searchInput" x-model="query" type="text" placeholder="{{ $searchPlaceholder }}"
                class="w-full px-3 py-2 rounded-md border border-outline-variant text-body-sm form-input-focus"
                @keydown.escape="closeList()" @keydown.down.prevent="highlightNext()" @keydown.up.prevent="highlightPrev()" @keydown.enter.prevent="selectHighlighted()">
        </div>
        <ul class="max-h-60 overflow-y-auto">
            {{-- Menampilkan opsi untuk mengosongkan pilihan jika clearLabel disediakan. --}}
            @if($clearLabel)
                <li @click="select(null)" class="px-3 py-2 text-body-sm cursor-pointer hover:bg-surface-container-low" :class="!selectedValue ? 'font-semibold text-primary' : ''">{{ $clearLabel }}</li>
            @endif
            <template x-for="(item, idx) in filteredItems" :key="item.value">
                <li @click="select(item)" x-text="item.label"
                    class="px-3 py-2 text-body-sm cursor-pointer hover:bg-surface-container-low"
                    :class="[String(selectedValue) === String(item.value) ? 'font-semibold text-primary' : '', idx === highlighted ? 'bg-surface-container-low' : '']"></li>
            </template>
            {{-- Menampilkan pesan ketika tidak ada item yang cocok dengan kata pencarian. --}}
            <li x-show="filteredItems.length === 0" class="px-3 py-2 text-body-sm text-on-surface-variant/50 italic">Tidak ditemukan</li>
        </ul>
    </div>
</div>