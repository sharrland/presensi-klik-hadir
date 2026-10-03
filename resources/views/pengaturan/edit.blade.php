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
    x-data='izinGaleriPanel(@json($karyawanList, JSON_HEX_APOS | JSON_HEX_AMP), @json($izinAktif, JSON_HEX_APOS | JSON_HEX_AMP), "{{ csrf_token() }}", "{{ route('setting.izinGaleri') }}")'>
    <p class="font-bold text-lg">Izin Akses Galeri</p>
    <p class="text-caption text-on-surface-variant mb-4">Izinkan karyawan mengunggah foto presensi dari galeri (mis. kamera HP rusak). Izin berlaku sementara dan otomatis berakhir pada tanggal yang tertera.</p>

    {{-- Form pemberian izin baru --}}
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
    <p class="text-caption text-on-surface-variant mt-2">Durasi dihitung termasuk hari ini (1 hari = hanya hari ini), maksimal 30 hari. Memberi izin ke karyawan yang sudah punya izin akan memperbarui masa berlakunya.</p>

    {{-- Daftar izin yang sedang berlaku (dibaca dari database, tetap tampil setelah halaman di-refresh) --}}
    <div class="mt-6">
        <p class="text-body-md font-semibold mb-2">Izin yang sedang berlaku <span class="text-on-surface-variant font-normal" x-text="'(' + izinAktif.length + ')'"></span></p>

        <template x-if="izinAktif.length === 0">
            <p class="text-caption text-on-surface-variant py-4 text-center border border-dashed border-outline-variant/60 rounded-lg">Belum ada karyawan yang diberi izin akses galeri.</p>
        </template>

        <div class="space-y-2">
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
{{-- Memuat pustaka Leaflet untuk menampilkan peta interaktif penentuan lokasi presensi. --}}
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
    // Mengelola panel "Izin Akses Galeri" pada halaman Setting Presensi. Daftar izin yang sedang berlaku
    // DIBACA DARI DATABASE saat halaman dimuat (parameter izinAwal, dari PengaturanController::edit()),
    // sehingga tetap tampil setelah halaman di-refresh. Setiap kali admin mengaktifkan/mencabut izin,
    // server mengembalikan daftar izin terbaru (respons JSON 'izin') dan tampilan langsung disinkronkan
    // dengannya - tanpa memuat ulang halaman.
    function izinGaleriPanel(daftarKaryawan, izinAwal, csrfToken, endpointUrl) {
        return {
            daftarKaryawan: daftarKaryawan,
            izinAktif: izinAwal,
            form: { idKaryawan: '', durasiHari: '' },
            loading: false,

            // Mengirim permintaan aktifkan/cabut ke server, lalu memperbarui daftar dari respons server.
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

                    if (!res.ok) {
                        const pesan = (data && data.errors && Object.values(data.errors)[0][0])
                            || (data && data.message)
                            || (res.status === 419 ? 'Sesi Anda berakhir. Muat ulang halaman lalu coba lagi.' : 'Gagal memproses izin akses galeri.');
                        showToast('error', pesan);
                        return false;
                    }

                    if (data && Array.isArray(data.izin)) this.izinAktif = data.izin;
                    if (data && data.message) showToast('success', data.message);
                    return true;
                } catch (e) {
                    showToast('error', 'Gagal terhubung ke server. Silakan coba lagi.');
                    return false;
                } finally {
                    this.loading = false;
                }
            },

            // Memberikan izin sesuai isian form; form dikosongkan hanya bila berhasil.
            async aktifkan() {
                const ok = await this.kirim(this.form.idKaryawan, true, this.form.durasiHari);
                if (ok) this.form = { idKaryawan: '', durasiHari: '' };
            },

            // Mencabut izin milik satu karyawan pada daftar.
            async cabut(izin) {
                await this.kirim(izin.id, false, '');
            },
        };
    }
</script>
@endpush