@extends('layouts.app')
@section('title', 'Setting Presensi')

@push('styles')
{{-- Memuat gaya tampilan (CSS) pustaka Leaflet untuk peta interaktif pada halaman ini. --}}
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
@endpush

@section('content')
{{-- Menampilkan judul dan sub-judul halaman Setting Presensi. --}}
<x-page-header title="Setting" subtitle="Atur bagaimana karyawan melakukan presensi." />

{{-- Setting Presensi--}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    <p class="font-bold text-lg mb-1">Setting Presensi</p>
    {{-- Jarak (mb-6) sengaja dilebihkan dari kartu lain agar baris 1 (foto selfi/radius/jarak radius)
         tidak terlihat mepet dengan subjudul kartu. --}}
    <p class="text-caption text-on-surface-variant mb-6">Kelola pengaturan dan ketentuan presensi karyawan.</p>

    <form method="POST" action="{{ route('setting.update') }}"
        x-data="pengaturanLokasi({{ $pengaturan->latitude ?? -6.595038 }}, {{ $pengaturan->longitude ?? 106.816635 }}, '{{ $pengaturan->gunakan_radius_lokasi ? 1 : 0 }}')"
        x-init="init()">
        @csrf
        @method('PUT')

        {{-- Menyediakan pengaturan penggunaan foto selfi dan radius lokasi presensi, beserta
             input jarak radius yang tampil kolom ketiga hanya ketika radius lokasi diaktifkan. --}}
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

        {{-- Menampilkan peta untuk menentukan titik lokasi presensi beserta input
             latitude/longitude, ditampilkan hanya ketika radius lokasi diaktifkan. --}}
        <div class="mt-6" x-show="radiusAktif === '1'" x-cloak>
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

        {{-- Tombol submit diletakkan di kanan sesuai desain kartu Setting Presensi. --}}
        <div class="mt-6 flex justify-end">
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Submit</button>
        </div>
    </form>
</div>

{{-- Izin Akses Galeri --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8 mt-6"
    x-data='izinGaleriPanel(@json($karyawanList), "{{ csrf_token() }}", "{{ route('setting.izinGaleri') }}")'>
    <div class="flex items-center justify-between gap-4">
        <p class="font-bold text-lg">Izin Akses Galeri</p>
        {{-- Tombol tambah baris --}}
        <button type="button" @click="tambahBaris()"
            class="shrink-0 bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
            <span class="material-symbols-outlined text-lg">add</span> Tambah Izin Akses
        </button>
    </div>
    <p class="text-caption text-on-surface-variant mb-4">Izinkan akses galeri untuk mengunggah foto presensi.</p>

    <div class="space-y-3">
        {{-- Baris dinamis --}}
        <template x-for="(baris, index) in rows" :key="baris.key">
            <div class="grid grid-cols-1 md:grid-cols-[1fr_auto_auto] gap-3 items-end p-4 rounded-lg border border-outline-variant/40 bg-surface-container-low/40">
                {{-- Dropdown karyawan --}}
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Karyawan</label>
                    <select x-model="baris.idKaryawan" :disabled="baris.aktif || baris.loading"
                        class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus disabled:opacity-60 disabled:cursor-not-allowed">
                        <option value="">Pilih karyawan</option>
                        <template x-for="k in daftarKaryawan" :key="k.id">
                            <option :value="k.id" x-text="k.nama"></option>
                        </template>
                        <option value="semua">Semua Karyawan</option>
                    </select>
                </div>

                {{-- Input durasi berlaku izin akses Galeri, dalam satuan hari (maksimal 30 hari). --}}
                <div>
                    <label class="block text-body-md font-semibold mb-1.5">Berlaku Izin Akses Galeri</label>
                    <div class="flex items-center rounded-lg border border-outline-variant overflow-hidden w-full md:w-56">
                        <input type="number" min="1" max="30" placeholder="cth. 3" x-model="baris.durasiHari" :disabled="baris.aktif || baris.loading"
                            class="w-full px-4 py-2.5 bg-surface-container-lowest text-body-md form-input-focus border-0 disabled:opacity-60 disabled:cursor-not-allowed">
                        <span class="px-3 text-body-md text-on-surface-variant bg-surface-container-low border-l border-outline-variant whitespace-nowrap">hari</span>
                    </div>
                </div>

                {{-- "Aktifkan Izin" ketika belum aktif, berganti menjadi "Cabut Izin"
                     setelah diaktifkan. Mencabut izin mengembalikan baris ke kondisi default (baris 1). --}}
                <button type="button" @click="toggleIzin(index)"
                    :disabled="baris.loading || !baris.idKaryawan || (!baris.aktif && !baris.durasiHari)"
                    :class="baris.aktif
                        ? 'border border-error/40 text-error hover:bg-error/5'
                        : 'bg-primary text-on-primary hover:shadow-md'"
                    class="font-semibold px-5 py-2.5 rounded-lg transition-all whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">
                    <span x-show="!baris.loading" x-text="baris.aktif ? 'Cabut Izin' : 'Aktifkan Izin'"></span>
                    <span x-show="baris.loading" x-cloak>Memproses...</span>
                </button>
            </div>
        </template>
    </div>
</div>
@endsection

@push('scripts')
{{-- Memuat pustaka Leaflet untuk menampilkan peta interaktif penentuan lokasi presensi. --}}
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
    // Mengelola baris-baris dinamis pemberian/pencabutan izin akses Galeri pada "Izin Akses
    // Galeri" di halaman Setting Presensi. Setiap baris independen: mengaktifkan/mencabut izin pada
    // satu baris tidak memengaruhi baris lain, dan langsung memanggil endpoint
    // PengaturanController::izinGaleri() lewat fetch() tanpa memuat ulang halaman.
    function izinGaleriPanel(daftarKaryawan, csrfToken, endpointUrl) {
        return {
            daftarKaryawan: daftarKaryawan,
            rows: [{ key: 1, idKaryawan: '', durasiHari: '', aktif: false, loading: false }],
            counter: 1,

            // Menambahkan baris baru dengan kondisi default yang sama seperti baris pertama.
            tambahBaris() {
                this.counter++;
                this.rows.push({ key: this.counter, idKaryawan: '', durasiHari: '', aktif: false, loading: false });
            },

            // Mengaktifkan izin (jika baris belum aktif) atau mencabutnya (jika baris sedang aktif),
            // lalu memperbarui tampilan baris sesuai hasil dari server.
            async toggleIzin(index) {
                const baris = this.rows[index];
                if (baris.loading) return;

                const akanMencabut = baris.aktif;
                baris.loading = true;

                try {
                    const res = await fetch(endpointUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            id_karyawan: baris.idKaryawan,
                            aktifkan: akanMencabut ? '0' : '1',
                            durasi_hari: baris.durasiHari,
                        }),
                    });

                    const data = await res.json().catch(() => null);

                    if (!res.ok) {
                        const pesan = (data && data.message) || (data && data.errors && Object.values(data.errors)[0][0]) || 'Gagal memproses izin akses galeri.';
                        showToast('error', pesan);
                        return;
                    }

                    if (akanMencabut) {
                        // Izin dicabut - kembalikan baris ke kondisi default (seperti baris 1).
                        baris.idKaryawan = '';
                        baris.durasiHari = '';
                        baris.aktif = false;
                    } else {
                        // Izin diaktifkan - tombol berganti menjadi "Cabut Izin".
                        baris.aktif = true;
                    }

                    // Menampilkan pesan validasi (aktifkan/cabut) dari server, mis. "Budi diizinkan
                    // memilih foto dari galeri untuk presensi." atau "Izin akses galeri Budi telah dicabut."
                    if (data && data.message) {
                        showToast('success', data.message);
                    }
                } catch (e) {
                    showToast('error', 'Gagal terhubung ke server. Silakan coba lagi.');
                } finally {
                    baris.loading = false;
                }
            },
        };
    }
</script>
@endpush