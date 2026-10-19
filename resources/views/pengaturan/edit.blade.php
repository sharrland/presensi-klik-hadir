{{-- Menampilkan halaman Setting Presensi untuk admin, berisi pengaturan foto selfi dan radius lokasi presensi, serta pemberian izin akses galeri sementara bagi karyawan. --}}
@extends('layouts.app')
@section('title', 'Pengaturan Presensi')

@push('styles')
{{-- Memuat gaya tampilan (CSS) pustaka Leaflet yang disajikan lokal agar peta interaktif pada halaman ini tampil dengan benar. --}}
<link rel="stylesheet" href="{{ asset('assets/vendor/leaflet/leaflet.css') }}" />
@endpush

@section('content')
{{-- Menampilkan judul dan subjudul halaman Setting Presensi. --}}
<x-page-header title="Pengaturan" subtitle="Atur bagaimana karyawan melakukan presensi." />

{{-- Menampilkan card Setting Presensi yang berisi form pengaturan foto selfi, radius lokasi, dan titik lokasi presensi. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    <p class="font-bold text-lg mb-1">Pengaturan Presensi</p>
    {{-- Menampilkan subjudul card dengan jarak bawah (mb-6) yang sengaja dilebihkan dari card lain agar baris pertama (foto selfi, radius lokasi, jarak radius) tidak terlihat mepet. --}}
    <p class="text-caption text-on-surface-variant mb-6">Kelola pengaturan dan ketentuan presensi karyawan.</p>

    {{-- Menyediakan form untuk mengirim perubahan pengaturan presensi ke proses pembaruan (route setting.update) dengan method PUT; komponen Alpine pengaturanLokasi mengelola peta dan status radius lokasi. --}}
    <form method="POST" action="{{ route('setting.update') }}"
        x-data="pengaturanLokasi({{ $pengaturan->latitude ?? -6.595038 }}, {{ $pengaturan->longitude ?? 106.816635 }}, '{{ $pengaturan->gunakan_radius_lokasi ? 1 : 0 }}')"
        x-init="init()">
        @csrf
        @method('PUT')

        {{-- Menyediakan pengaturan penggunaan foto selfi dan radius lokasi presensi, beserta input jarak radius yang tampil di kolom ketiga hanya ketika radius lokasi diaktifkan. --}}
        <div class="grid grid-cols-1 gap-6" :class="radiusAktif === '1' ? 'md:grid-cols-3' : 'md:grid-cols-2'">
            <div>
                {{-- Menyediakan pilihan untuk mewajibkan foto selfi saat presensi. --}}
                <label class="block text-body-md font-semibold mb-2">Gunakan Foto Selfi</label>
                <select name="gunakan_foto_selfie" class="w-full max-w-[200px] px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
                    <option value="1" @selected($pengaturan->gunakan_foto_selfie)>Ya</option>
                    <option value="0" @selected(!$pengaturan->gunakan_foto_selfie)>Tidak</option>
                </select>
            </div>

            <div>
                {{-- Menyediakan pilihan untuk mewajibkan presensi dilakukan di dalam radius lokasi tertentu. --}}
                <label class="block text-body-md font-semibold mb-2">Gunakan Radius Lokasi</label>
                <select name="gunakan_radius_lokasi" x-model="radiusAktif" class="w-full max-w-[200px] px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
                    <option value="1" @selected($pengaturan->gunakan_radius_lokasi)>Ya</option>
                    <option value="0" @selected(!$pengaturan->gunakan_radius_lokasi)>Tidak</option>
                </select>
            </div>

            {{-- Menyediakan input nilai dan satuan (Meter/Kilometer) jarak radius yang ditampilkan hanya ketika radius lokasi diaktifkan. --}}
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
                <p class="text-caption text-on-surface-variant mt-1.5">Jarak maksimal presensi dari titik lokasi</p>
            </div>
        </div>

        {{-- Menampilkan peta untuk menentukan titik lokasi presensi beserta input latitude/longitude, hanya ketika radius lokasi diaktifkan. --}}
        <div class="mt-6" x-show="radiusAktif === '1'" x-cloak>
            <label class="block text-body-md font-semibold mb-2">Tentukan Lokasi</label>
            {{-- Menampilkan peta interaktif Leaflet tempat marker lokasi presensi dapat diklik atau digeser. --}}
            <div id="peta-lokasi" class="w-full h-80 rounded-t-xl border border-outline-variant overflow-hidden"></div>
            {{-- Menyediakan input latitude dan longitude secara manual yang tersinkron dengan posisi marker pada peta. --}}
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

        {{-- Menampilkan tombol aksi untuk mengirim pengaturan presensi, diletakkan di sisi kanan card. --}}
        <div class="mt-6 flex justify-end">
            <button type="submit" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Perbarui</button>
        </div>
    </form>
</div>

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8 mt-6"
    {{-- Menampilkan card Izin Akses Galeri yang memakai komponen Alpine izinGaleriPanel, dengan daftar karyawan, daftar izin aktif, token CSRF, dan alamat route setting.izinGaleri dari server. --}}
    x-data='izinGaleriPanel(@json($karyawanList, JSON_HEX_APOS | JSON_HEX_AMP), @json($izinAktif, JSON_HEX_APOS | JSON_HEX_AMP), "{{ csrf_token() }}", "{{ route('setting.izinGaleri') }}")'>
    <p class="font-bold text-lg">Izin Akses Galeri</p>
    <p class="text-caption text-on-surface-variant mb-4">Izinkan penggunaan foto galeri saat presensi untuk sementara waktu.</p>

    {{-- Menyediakan form pemberian izin akses galeri baru, yaitu memilih karyawan (atau semua karyawan aktif), menentukan masa berlaku dalam hari, lalu mengaktifkan izin. --}}
    <div class="grid grid-cols-1 md:grid-cols-[1fr_auto_auto] gap-3 items-end p-4 rounded-lg border border-outline-variant/40 bg-surface-container-low/40">
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Karyawan</label>
            <select x-model="form.idKaryawan" :disabled="loading"
                class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus disabled:opacity-60 disabled:cursor-not-allowed">
                <option value="">Pilih karyawan</option>
                <template x-for="k in daftarKaryawan" :key="k.id">
                    <option :value="k.id" x-text="k.nama"></option>
                </template>
                <option value="semua">Semua Karyawan Aktif</option>
            </select>
        </div>

        <div>
            <label class="block text-body-md font-semibold mb-1.5">Berlaku Izin Akses Galeri</label>
            <div class="flex items-center rounded-lg border border-outline-variant overflow-hidden w-full md:w-56">
                <input type="number" min="1" max="30" placeholder="cth. 3" x-model="form.durasiHari" :disabled="loading"
                    class="w-full px-4 py-2.5 bg-surface-container-lowest text-body-md form-input-focus border-0 disabled:opacity-60 disabled:cursor-not-allowed">
                <span class="px-3 text-body-md text-on-surface-variant bg-surface-container-low border-l border-outline-variant whitespace-nowrap">hari</span>
            </div>
        </div>

        <button type="button" @click="aktifkan()"
            :disabled="loading || !form.idKaryawan || !form.durasiHari"
            class="bg-primary text-on-primary font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed">
            <span x-show="!loading">Aktifkan Izin</span>
            <span x-show="loading" x-cloak>Memproses...</span>
        </button>
    </div>
    {{-- Menampilkan keterangan aturan durasi izin akses galeri, yaitu termasuk hari ini dan maksimal 30 hari. --}}
    <p class="text-caption text-on-surface-variant mt-2">Durasi izin termasuk hari ini, maksimal 30 hari. Izin yang diberikan kembali akan memperbarui masa berlaku.</p>

    <div class="mt-6">
        {{-- Menampilkan daftar izin akses galeri yang sedang berlaku dari data server (database), sehingga tetap tampil setelah halaman dimuat ulang. --}}
        <p class="text-body-md font-semibold mb-2">Izin yang sedang berlaku <span class="text-on-surface-variant font-normal" x-text="'(' + izinAktif.length + ')'"></span></p>

        {{-- Menampilkan pesan informasi ketika belum ada karyawan yang diberi izin akses galeri. --}}
        <template x-if="izinAktif.length === 0">
            <p class="text-caption text-on-surface-variant py-4 text-center border border-dashed border-outline-variant/60 rounded-lg">Belum ada karyawan yang diberi izin akses galeri.</p>
        </template>

        <div class="space-y-2">
            {{-- Menampilkan setiap izin yang berlaku beserta nama karyawan, masa berlaku, pemberi izin, dan tombol Cabut Izin untuk mencabutnya. --}}
            <template x-for="izin in izinAktif" :key="izin.id">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-lg border border-outline-variant/40">
                    <div class="min-w-0">
                        <p class="font-semibold text-body-md truncate" x-text="izin.nama"></p>
                        <p class="text-caption text-on-surface-variant">
                            Berlaku sampai <span class="font-semibold" x-text="izin.sampai"></span>
                            <span x-show="izin.diberikan_oleh && izin.diberikan_oleh !== '-'">
                                &middot; diberikan oleh <span x-text="izin.diberikan_oleh"></span>
                                <span x-show="izin.diberikan_pada" x-text="'(' + izin.diberikan_pada + ')'"></span>
                            </span>
                        </p>
                    </div>
                    <button type="button" @click="cabut(izin)" :disabled="loading"
                        class="shrink-0 border border-error/40 text-error font-semibold px-4 py-2 rounded-lg hover:bg-error/5 transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                        Cabut Izin
                    </button>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection

@push('scripts')
{{-- Memuat pustaka Leaflet yang disajikan lokal untuk menampilkan peta interaktif penentuan lokasi presensi. --}}
<script src="{{ asset('assets/vendor/leaflet/leaflet.js') }}"></script>

<script>
    // Digunakan untuk mengelola panel "Izin Akses Galeri" pada halaman Setting Presensi.
    // Daftar izin yang sedang berlaku dibaca dari database saat halaman dimuat (parameter izinAwal, dari PengaturanController::edit()) sehingga tetap tampil setelah halaman dimuat ulang.
    // Setiap kali admin mengaktifkan atau mencabut izin, server mengembalikan daftar izin terbaru (respons JSON "izin") dan tampilan langsung disinkronkan tanpa memuat ulang halaman.
    function izinGaleriPanel(daftarKaryawan, izinAwal, csrfToken, endpointUrl) {
        return {
            daftarKaryawan: daftarKaryawan,
            izinAktif: izinAwal,
            form: { idKaryawan: '', durasiHari: '' },
            loading: false,

            // Mengirim permintaan aktifkan/cabut izin ke server, lalu memperbarui daftar izin dari respons server.
            async kirim(idKaryawan, aktifkan, durasiHari) {
                if (this.loading) return false;
                this.loading = true;

                try {
                    const res = await fetch(endpointUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            id_karyawan: idKaryawan,
                            aktifkan: aktifkan ? '1' : '0',
                            durasi_hari: durasiHari,
                        }),
                    });

                    const data = await res.json().catch(() => null);

                    // Menampilkan pesan error ketika server menolak permintaan, dengan prioritas pesan validasi, pesan server, lalu pesan bawaan (termasuk sesi berakhir untuk status 419).
                    if (!res.ok) {
                        const pesan = (data && data.errors && Object.values(data.errors)[0][0])
                            || (data && data.message)
                            || (res.status === 419 ? 'Sesi Anda berakhir. Muat ulang halaman lalu coba lagi.' : 'Gagal memproses izin akses galeri.');
                        showToast('error', pesan);
                        return false;
                    }

                    // Memperbarui daftar izin aktif dari respons server dan menampilkan pesan berhasil.
                    if (data && Array.isArray(data.izin)) this.izinAktif = data.izin;
                    if (data && data.message) showToast('success', data.message);
                    return true;
                } catch (e) {
                    // Menangani kondisi ketika koneksi ke server gagal dengan menampilkan pesan error.
                    showToast('error', 'Gagal terhubung ke server. Silakan coba lagi.');
                    return false;
                } finally {
                    this.loading = false;
                }
            },

            // Memberikan izin sesuai isian form; form dikosongkan hanya bila permintaan berhasil.
            async aktifkan() {
                const ok = await this.kirim(this.form.idKaryawan, true, this.form.durasiHari);
                if (ok) this.form = { idKaryawan: '', durasiHari: '' };
            },

            // Mencabut izin akses galeri milik satu karyawan pada daftar.
            async cabut(izin) {
                await this.kirim(izin.id, false, '');
            },
        };
    }
</script>
@endpush