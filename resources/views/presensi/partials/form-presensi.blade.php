{{--
    Menyediakan form presensi masuk/pulang yang dipakai bersama pada halaman Presensi, dengan perilaku mengikuti Pengaturan Presensi:
    - gunakan_foto_selfie: mewajibkan foto dari kamera langsung (atau dari galeri bagi karyawan yang diizinkan admin) sebelum tombol submit aktif; bila nonaktif, presensi cukup dengan menekan tombol.
    - gunakan_radius_lokasi: mengambil koordinat GPS secara otomatis saat form dimuat dan mengirimnya melalui hidden input; validasi radius dilakukan di server (lihat PresensiController).
    Form dikirim melalui fetch() (lihat presensi.js) sehingga pesan penolakan tampil di form dan foto yang sudah diambil tidak hilang.
    Parameter: $aksi (URL route tujuan), $label (teks tombol), $ikon (ikon tombol), $tombolKelas (kelas warna tombol).
--}}
<form method="POST" action="{{ $aksi }}" enctype="multipart/form-data"
    x-data='presensiForm({{ $pengaturan->gunakan_radius_lokasi ? 'true' : 'false' }}, {{ $pengaturan->gunakan_foto_selfie ? 'true' : 'false' }}, {{ ($bolehGaleri ?? false) ? 'true' : 'false' }}, @json(['lat' => $pengaturan->latitude, 'lon' => $pengaturan->longitude, 'radius' => $pengaturan->radiusMeter()]), @json($liveness ?? null), @json($verifikasi ?? null))'
    @submit.prevent="kirim()">
    @csrf
    {{-- Menyediakan hidden input untuk mengirim koordinat GPS (latitude, longitude, accuracy) bersama form. --}}
    <input type="hidden" name="latitude" x-model="latitude">
    <input type="hidden" name="longitude" x-model="longitude">
    <input type="hidden" name="accuracy" x-model="accuracy">
    {{-- Menyediakan hidden input penanda asal foto (kamera/galeri) agar tercatat pada data presensi untuk ditinjau admin. --}}
    <input type="hidden" name="sumber_foto" x-model="sumberFoto">

    {{-- Menyediakan input dan alur pengambilan foto selfie ketika fitur foto selfie diaktifkan. --}}
    @if($pengaturan->gunakan_foto_selfie)
        <input type="file" name="foto" accept="image/*" x-ref="inputFoto" class="hidden" @change="onFilePicked($event)">

        <div class="mb-4">
            {{-- Menampilkan tampilan awal berisi tombol Buka Kamera (dan Pilih dari Galeri bagi yang diizinkan) ketika kamera belum dibuka dan foto belum diambil. --}}
            <div x-show="!kameraAktif && !fotoPreview" x-cloak>
                <div class="border-2 border-dashed border-outline-variant rounded-xl aspect-[3/4] sm:aspect-video flex flex-col items-center justify-center gap-3 bg-surface-container-low px-4 text-center">
                    <span class="material-symbols-outlined text-4xl text-secondary">photo_camera</span>
                    <p class="text-body-md text-on-surface-variant">Ambil foto selfi untuk presensi</p>
                    <div class="flex flex-wrap items-center justify-center gap-2">
                        <button type="button" @click="bukaKamera()" class="bg-primary text-on-primary font-semibold text-caption px-4 py-2 rounded-full hover:shadow-md transition-all flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-[18px]">photo_camera</span> Buka Kamera
                        </button>
                        {{-- Menampilkan tombol Pilih dari Galeri hanya jika karyawan diizinkan admin (lihat Karyawan::bolehGaleri()); izin ini juga diperiksa ulang di server sehingga menyembunyikan tombol bukan satu-satunya pengaman. --}}
                        <button type="button" x-show="galeriAktif" x-cloak @click="$refs.inputFoto.click()" class="border border-outline-variant text-secondary font-semibold text-caption px-4 py-2 rounded-full hover:bg-surface-container-lowest transition-all flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-[18px]">image</span> Pilih dari Galeri
                        </button>
                    </div>
                    <p x-show="kameraError" x-cloak class="text-error text-caption" x-text="kameraError"></p>
                </div>
            </div>

            {{-- Menampilkan tampilan kamera langsung beserta tombol Batal, Ambil Foto, dan Galeri ketika kamera sedang aktif. --}}
            <div x-show="kameraAktif" x-cloak>
                <div class="relative rounded-xl overflow-hidden bg-black aspect-[3/4] sm:aspect-video">
                    <video x-ref="video" autoplay playsinline muted class="w-full h-full object-cover [transform:scaleX(-1)]"></video>
                    {{-- Menampilkan arahan Liveness Detection (misalnya "Kedipkan mata 2 kali") di atas kamera; status Lolos atau Tidak Lolos tidak diberitahukan kepada karyawan sehingga tombol Ambil Foto tetap dapat dipakai kapan saja. --}}
                    <div x-show="livenessTantangan && livenessUI.pesan" x-cloak role="status" aria-live="polite" class="absolute inset-x-0 top-0 p-3 flex justify-center pointer-events-none">
                        <span class="text-caption font-semibold text-white px-3 py-2 rounded-full text-center"
                            :class="livenessUI.tahap === 'lolos' ? 'bg-success/90' : (livenessUI.tahap === 'tidak_didukung' ? 'bg-black/60' : 'bg-primary/90')"
                            x-text="livenessUI.pesan"></span>
                    </div>
                </div>
                <div class="flex items-center justify-center gap-3 mt-3">
                    <button type="button" @click="tutupKamera()" class="border border-outline-variant text-secondary font-semibold text-caption px-4 py-2.5 rounded-full hover:bg-surface-container-low transition-all">
                        Batal
                    </button>
                    <button type="button" @click="ambilFoto()" title="Ambil Foto" class="w-14 h-14 rounded-full bg-primary text-on-primary flex items-center justify-center shadow-md hover:shadow-lg transition-all ring-4 ring-primary/20">
                        <span class="material-symbols-outlined text-2xl">photo_camera</span>
                    </button>
                    <button type="button" x-show="galeriAktif" x-cloak @click="$refs.inputFoto.click()" class="border border-outline-variant text-secondary font-semibold text-caption px-4 py-2.5 rounded-full hover:bg-surface-container-low transition-all">
                        Galeri
                    </button>
                </div>
            </div>

            {{-- Menampilkan pratinjau foto setelah berhasil diambil beserta tombol Ambil Ulang untuk mengulanginya. --}}
            <div x-show="fotoPreview" x-cloak class="relative">
                <img :src="fotoPreview" alt="Pratinjau foto selfie presensi" class="w-full aspect-[3/4] sm:aspect-video object-cover rounded-xl">
                <button type="button" x-show="!mengirim" @click="ulangiFoto()" class="absolute bottom-3 right-3 bg-surface-container-lowest/95 text-secondary text-caption font-semibold px-3.5 py-2 rounded-full shadow-sm hover:bg-surface-container-lowest flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-[16px]">refresh</span> Ambil Ulang
                </button>
            </div>
            {{-- Menampilkan keterangan pemeriksaan wajah di perangkat untuk foto yang baru diambil; teks hanya muncul saat sedang diperiksa atau saat wajah tidak terdeteksi. --}}
            <p x-show="faceInfo" x-cloak x-text="faceInfo" class="text-caption text-on-surface-variant mt-2 flex items-center gap-1.5"></p>
            {{-- Menampilkan status pemeriksaan foto hanya saat sedang diperiksa atau saat hasilnya Tidak Dapat Diverifikasi (atau foto galeri sudah pernah digunakan) beserta pesan dan langkah mengulang foto; hasil Terverifikasi, Tidak Terverifikasi, Lolos, dan Tidak Lolos tidak diberitahukan kepada karyawan, dan tombol presensi aktif setelah hasilnya dapat diverifikasi. --}}
            <div x-show="verifikasiCfg && verifikasiCfg.wajib && (verifikasi.status === 'memeriksa' || verifikasi.status === 'gagal')" x-cloak role="status" aria-live="polite"
                class="mt-3 flex items-start gap-2 p-3 rounded-lg border text-caption"
                :class="verifikasi.status === 'gagal' ? 'border-error/40 bg-error/5 text-error' : 'border-outline-variant bg-surface-container-low text-on-surface-variant'">
                <span class="material-symbols-outlined text-[18px] shrink-0" x-text="verifikasi.status === 'gagal' ? 'gpp_bad' : 'hourglass_top'"></span>
                <p x-text="verifikasi.pesan"></p>
            </div>
            {{-- Menampilkan peringatan awal bila karyawan belum memiliki foto referensi wajah sehingga presensi dengan verifikasi wajib tidak dapat dilakukan. --}}
            <div x-show="verifikasiCfg && verifikasiCfg.wajib && !verifikasiCfg.adaReferensi" x-cloak role="alert"
                class="mt-3 flex items-start gap-2 p-3 rounded-lg border border-error/40 bg-error/5 text-error text-caption">
                <span class="material-symbols-outlined text-[18px] shrink-0">gpp_bad</span>
                <p>Foto referensi wajah Anda belum tersedia sehingga presensi tidak dapat dilakukan. Hubungi admin untuk mengunggah foto referensi Anda.</p>
            </div>
        </div>
    @endif

    {{-- Menampilkan status pengambilan lokasi GPS ketika fitur radius lokasi diaktifkan: sedang mencari (beserta akurasi saat ini), siap (beserta akurasi dan jarak ke titik presensi), atau gagal/kurang akurat (beserta langkah perbaikannya). --}}
    @if($pengaturan->gunakan_radius_lokasi)
        <div class="mb-4 text-caption space-y-1.5">
            <template x-if="lokasiStatus === 'mencari'">
                <p class="text-on-surface-variant flex items-center gap-1.5"><span class="material-symbols-outlined text-[16px] animate-spin">progress_activity</span>
                    <span x-text="accuracy !== '' ? 'Memperbaiki akurasi GPS... (saat ini ±' + akurasiTeks + ' m)' : 'Mengambil lokasi GPS Anda...'"></span></p>
            </template>
            <template x-if="lokasiStatus === 'siap'">
                <p class="text-success flex items-center gap-1.5"><span class="material-symbols-outlined text-[16px]">location_on</span>
                    <span x-text="'Lokasi GPS siap (akurasi ±' + akurasiTeks + ' m)' + (jarakKeTitik !== null ? ' · sekitar ' + jarakKeTitik + ' m dari titik presensi' : '')"></span></p>
            </template>
            {{-- Menampilkan peringatan ketika posisi karyawan tampak berada di luar radius presensi. --}}
            <template x-if="lokasiStatus === 'siap' && jelasDiLuarRadius">
                <p class="text-error flex items-start gap-1.5"><span class="material-symbols-outlined text-[16px]">warning</span>
                    <span x-text="'Posisi Anda tampaknya di luar radius presensi (batas ' + Math.round(titik.radius) + ' m). Mendekatlah ke lokasi kerja lalu tekan Perbarui Lokasi.'"></span></p>
            </template>
            <template x-if="lokasiStatus === 'kurang' || lokasiStatus === 'gagal'">
                <p class="text-error flex items-start gap-1.5"><span class="material-symbols-outlined text-[16px]">location_off</span>
                    <span x-text="lokasiPesan"></span></p>
            </template>
            {{-- Menampilkan tombol Perbarui Lokasi untuk mencari ulang lokasi GPS tanpa memuat ulang halaman. --}}
            <button type="button" x-show="lokasiStatus !== 'mencari' && !mengirim" x-cloak @click="perbaruiLokasi()" class="underline font-semibold text-secondary flex items-center gap-1">
                <span class="material-symbols-outlined text-[16px]">my_location</span> Perbarui Lokasi
            </button>
        </div>
    @endif

    {{-- Menampilkan pesan penolakan dari server (atau kegagalan kirim) secara tetap di form beserta tombol Muat Ulang Halaman ketika hasil pengiriman belum pasti, agar karyawan dapat memeriksa status presensi yang sebenarnya. --}}
    <div x-show="kesalahan" x-cloak role="alert" class="mb-4 p-3 rounded-lg border border-error/40 bg-error/5 text-error text-caption">
        <p x-text="kesalahan"></p>
        <button type="button" x-show="perluMuatUlang" x-cloak @click="muatUlang()" class="mt-2 underline font-semibold flex items-center gap-1">
            <span class="material-symbols-outlined text-[16px]">refresh</span> Muat Ulang Halaman
        </button>
    </div>

    {{-- Menampilkan tahap proses pengiriman yang sedang berjalan (memeriksa lokasi, memeriksa wajah, mengirim) agar karyawan mengetahui sistem sedang bekerja dan tidak menekan tombol berulang kali. --}}
    <div x-show="mengirim && !selesai && tahap" x-cloak role="status" aria-live="polite" class="mb-4 p-3 rounded-lg bg-primary/5 text-primary text-caption flex items-center gap-2">
        <span class="material-symbols-outlined text-[18px] animate-spin">progress_activity</span>
        <span x-text="tahap"></span>
    </div>

    {{-- Menampilkan konfirmasi ketika presensi sudah diterima server, sebelum halaman dimuat ulang untuk menampilkan status terbaru. --}}
    <div x-show="selesai" x-cloak role="status" aria-live="polite" class="mb-4 p-3 rounded-lg bg-success/10 text-success text-caption flex items-start gap-2">
        <span class="material-symbols-outlined text-[18px]">check_circle</span>
        <span><span class="font-semibold" x-text="pesanSelesai"></span> Memuat status terbaru...</span>
    </div>

    {{-- Menampilkan tombol aksi untuk mengirim presensi; dinonaktifkan sampai syarat foto dan lokasi terpenuhi, dan teks serta ikonnya berubah sesuai tahap pengiriman. --}}
    <button type="submit" :disabled="!bisaSubmit || mengirim"
        class="w-full {{ $tombolKelas }} font-semibold py-3.5 rounded-xl hover:shadow-md transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:shadow-none">
        <template x-if="!mengirim">
            <span class="material-symbols-outlined">{{ $ikon }}</span>
        </template>
        <span class="material-symbols-outlined animate-spin" x-show="mengirim && !selesai" x-cloak>progress_activity</span>
        <span class="material-symbols-outlined" x-show="selesai" x-cloak>check_circle</span>
        <span x-text="selesai ? 'Presensi Tercatat' : (mengirim ? 'Memproses...' : (memprosesFoto ? 'Memproses foto...' : '{{ $label }}'))"></span>
    </button>
</form>