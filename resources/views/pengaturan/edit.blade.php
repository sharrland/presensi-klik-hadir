@extends('layouts.app')
@section('title', 'Setting Presensi')

@push('styles')
{{-- Memuat gaya tampilan (CSS) pustaka Leaflet untuk peta interaktif pada halaman ini. --}}
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
@endpush

@section('content')
{{-- Menampilkan judul dan sub-judul halaman Setting Presensi. --}}
<x-page-header title="Setting Presensi" subtitle="Atur bagaimana karyawan melakukan presensi." />

{{-- Menyediakan formulir pengaturan presensi mencakup foto selfi, radius lokasi, dan titik lokasi presensi.
     Inisialisasi Alpine pengaturanLokasi() membawa nilai latitude/longitude/status radius saat ini
     sebagai state awal peta dan input koordinat di bawah. Fallback default mengarah ke pusat Kota
     Bogor jika admin belum pernah mengatur titik lokasi presensi. --}}
<form method="POST" action="{{ route('setting.update') }}"
    x-data="pengaturanLokasi({{ $pengaturan->latitude ?? -6.595038 }}, {{ $pengaturan->longitude ?? 106.816635 }}, '{{ $pengaturan->gunakan_radius_lokasi ? 1 : 0 }}')"
    x-init="init()">
    @csrf
    @method('PUT')

    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
        <div class="p-6 space-y-6">
            {{-- Menyediakan pengaturan penggunaan foto selfi dan radius lokasi presensi, beserta input jarak
                 radius yang tampil kolom ketiga hanya ketika radius lokasi diaktifkan. --}}
            <div class="grid grid-cols-1 gap-6" :class="radiusAktif === '1' ? 'md:grid-cols-3' : 'md:grid-cols-2'">
                {{-- Menyediakan pilihan mewajibkan foto selfi saat presensi. --}}
                <div>
                    <label class="block text-body-md font-semibold mb-2">Gunakan Foto Selfi</label>
                    <select name="gunakan_foto_selfie" class="w-full max-w-[200px] px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
                        <option value="1" @selected($pengaturan->gunakan_foto_selfie)>Ya</option>
                        <option value="0" @selected(!$pengaturan->gunakan_foto_selfie)>Tidak</option>
                    </select>
                    <p class="text-caption text-on-surface-variant mt-1.5">Jika Tidak, presensi cukup dengan klik tombol tanpa foto selfi</p>
                </div>

                {{-- Menyediakan pilihan mewajibkan presensi dilakukan di dalam radius lokasi tertentu. --}}
                <div>
                    <label class="block text-body-md font-semibold mb-2">Gunakan Radius Lokasi</label>
                    <select name="gunakan_radius_lokasi" x-model="radiusAktif" class="w-full max-w-[200px] px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
                        <option value="1" @selected($pengaturan->gunakan_radius_lokasi)>Ya</option>
                        <option value="0" @selected(!$pengaturan->gunakan_radius_lokasi)>Tidak</option>
                    </select>
                    <p class="text-caption text-on-surface-variant mt-1.5">Jika Ya, maka presensi harus dilakukan didalam radius yang telah ditetapkan</p>
                </div>

                {{-- Menyediakan input nilai dan satuan jarak radius, ditampilkan hanya ketika radius lokasi diaktifkan. --}}
                <div x-show="radiusAktif === '1'" x-cloak>
                    <label class="block text-body-md font-semibold mb-2">Tentukan Jarak Radius</label>
                    <div class="grid grid-cols-2 rounded-lg border border-outline-variant overflow-hidden">
                        <input type="number" step="0.01" min="0" name="radius_nilai" value="{{ old('radius_nilai', $pengaturan->radius_nilai) }}"
                            class="w-full px-4 py-2.5 bg-surface-container-lowest text-body-md form-input-focus border-0">
                        <select name="radius_satuan" class="w-full px-4 py-2.5 bg-surface-container-low text-body-md border-0 border-l border-outline-variant form-input-focus">
                            <option value="Meter" @selected($pengaturan->radius_satuan === 'Meter')>Meter</option>
                            <option value="Kilometer" @selected($pengaturan->radius_satuan === 'Kilometer')>Kilometer</option>
                        </select>
                    </div>
                    <p class="text-caption text-on-surface-variant mt-1.5">Jarak maksimal lokasi presensi dari titik yang ditentukan dibawah. Isi 0 jika presensi harus dilakukan tepat di tempat kerja.</p>
                </div>
            </div>

            {{-- Menampilkan peta untuk menentukan titik lokasi presensi beserta input latitude/longitude,
                 ditampilkan hanya ketika radius lokasi diaktifkan. --}}
            <div x-show="radiusAktif === '1'" x-cloak>
                <label class="block text-body-md font-semibold mb-2">Tentukan Lokasi</label>
                {{-- Menampilkan peta interaktif Leaflet tempat marker lokasi presensi dapat diklik/digeser. --}}
                <div id="peta-lokasi" class="w-full h-80 rounded-t-xl border border-outline-variant overflow-hidden"></div>
                {{-- Menyediakan input latitude dan longitude secara manual, tersinkron dua arah dengan posisi marker pada peta. --}}
                <div class="grid grid-cols-2 border border-t-0 border-outline-variant rounded-b-xl overflow-hidden">
                    <div class="flex items-center bg-surface-container-low px-4">
                        <span class="text-body-md font-semibold text-secondary">Latitude</span>
                    </div>
                    <div class="px-4 py-2.5">
                        <input type="number" step="any" min="-90" max="90" name="latitude" x-model="latitude" @change="pindahDariInput()" class="w-full bg-transparent text-body-md outline-none form-input-focus">
                    </div>
                    <div class="flex items-center bg-surface-container-low px-4 border-t border-outline-variant">
                        <span class="text-body-md font-semibold text-secondary">Longitude</span>
                    </div>
                    <div class="px-4 py-2.5 border-t border-outline-variant">
                        <input type="number" step="any" min="-180" max="180" name="longitude" x-model="longitude" @change="pindahDariInput()" class="w-full bg-transparent text-body-md outline-none form-input-focus">
                    </div>
                </div>
                <p class="text-caption text-on-surface-variant mt-1.5">Klik/geser marker pada peta, atau ketik Latitude/Longitude secara manual jika sudah tahu titik koordinatnya.</p>
            </div>
        </div>
    </div>

    <div class="mt-4 flex justify-end">
        {{-- Menampilkan tombol aksi untuk menyimpan pengaturan presensi. --}}
        <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Submit</button>
    </div>
</form>
@endsection

@push('scripts')
{{-- Memuat pustaka Leaflet untuk menampilkan peta interaktif penentuan lokasi presensi. --}}
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
@endpush