{{-- Menampilkan header tabel dengan tautan untuk mengurutkan data berdasarkan kolom. --}}
@props(['field', 'label', 'align' => 'left', 'sortParam' => 'sort', 'dirParam' => 'dir'])
@php
    // Menentukan status pengurutan aktif serta arah pengurutan berikutnya berdasarkan kondisi kolom saat ini.
    $currentSort = request($sortParam);
    $currentDir = request($dirParam, 'asc');
    $isActive = $currentSort === $field;
    $nextDir = $isActive && $currentDir === 'asc' ? 'desc' : 'asc';
    $url = request()->fullUrlWithQuery([$sortParam => $field, $dirParam => $nextDir]);
@endphp
<th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase {{ $align === 'center' ? 'text-center' : ($align === 'right' ? 'text-right' : 'text-left') }}">
    {{-- Mengarahkan pengguna untuk mengurutkan tabel melalui tautan header kolom. --}}
    <a href="{{ $url }}" class="inline-flex items-center gap-1 hover:text-primary transition-all {{ $isActive ? 'text-primary' : '' }}">
        {{ $label }}
        <span class="material-symbols-outlined text-[16px]">
            {{ $isActive ? ($currentDir === 'asc' ? 'arrow_upward' : 'arrow_downward') : 'unfold_more' }}
        </span>
    </a>
</th>