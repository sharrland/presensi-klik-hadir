{{-- Menampilkan halaman Uji Coba Presensi (sementara) khusus admin untuk mengevaluasi verifikasi lokasi serta verifikasi foto kamera dan galeri (termasuk optimalisasi foto) tanpa menyimpan presensi atau foto apa pun; hapus halaman ini setelah evaluasi selesai (lihat routes/uji-coba.php). --}}
@extends('layouts.app')
@section('title', 'Uji Coba Presensi')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb. --}}
<x-page-header title="Uji Coba Presensi" subtitle="Halaman sementara untuk evaluasi verifikasi lokasi, verifikasi foto, dan optimasi foto"
    :breadcrumb="[['label' => 'Uji Coba (Sementara)']]" />

{{-- Menyediakan data untuk skrip halaman ini dalam bentuk JSON (bukan skrip yang dijalankan) agar sesuai dengan kebijakan keamanan konten. --}}
<script type="application/json" id="uji-coba-data">@json($data)</script>

{{-- Menyiapkan daftar karyawan (hanya yang memiliki foto referensi wajah) dalam format item untuk komponen pilihan karyawan dengan pencarian. --}}
@php
    $itemKaryawan = collect($karyawan)->map(fn ($k) => ['value' => $k['id'], 'label' => $k['nama']])->values();
@endphp

<div id="uji-coba" class="space-y-5">
    {{-- Menampilkan penjelasan bahwa halaman ini hanya untuk pengujian dan tidak menyimpan data apa pun. --}}
    <div class="flex items-start gap-3 bg-tertiary-container/40 text-on-tertiary-container rounded-xl p-4">
        <span class="material-symbols-outlined text-xl shrink-0">info</span>
        <div>
            <p class="text-body-md font-semibold mb-1">Halaman uji coba sementara</p>
            <p class="text-body-md">Pengujian di sini tidak menyimpan presensi, foto, atau data apa pun ke database; gambar yang diunggah hanya diproses sementara lalu langsung dihapus. Gunakan ponsel karyawan untuk hasil yang mewakili kondisi sebenarnya, lalu salin ringkasan hasil di bagian bawah sebagai bahan evaluasi.</p>
        </div>
    </div>

    {{-- Menampilkan uji verifikasi lokasi: membaca GPS seperti halaman presensi lalu menilainya dengan aturan server (akurasi dan radius). --}}
    <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
        <h2 class="text-body-lg font-semibold mb-1">1. Verifikasi lokasi</h2>
        <p class="text-caption text-on-surface-variant mb-3">
            Titik presensi:
            @if($data['titik']['lat'] !== null && $data['titik']['lon'] !== null)
                {{ $data['titik']['lat'] }}, {{ $data['titik']['lon'] }} &middot; radius {{ (int) round($data['titik']['radius']) }} m
            @else
                belum diatur
            @endif
            &middot; pembatasan radius {{ $data['titik']['radius_aktif'] ? 'aktif' : 'tidak aktif' }} pada Pengaturan
        </p>
        <button type="button" id="uc-lok-btn" class="bg-primary text-on-primary font-semibold text-caption px-4 py-2 rounded-full hover:shadow-md transition-all inline-flex items-center gap-1.5">
            <span class="material-symbols-outlined text-[18px]">my_location</span> Cari lokasi
        </button>
        <p id="uc-lok-live" class="text-caption text-on-surface-variant mt-3"></p>
        <div id="uc-lok-hasil" class="mt-2"></div>
    </section>

    {{-- Menampilkan uji verifikasi foto kamera: pilihan karyawan dan card foto seperti halaman presensi di kiri, hasil utama di card kanan, lalu detail hasil verifikasi dan optimalisasi foto di dua card bawah. --}}
    <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
        <h2 class="text-body-lg font-semibold mb-1">2. Verifikasi foto kamera</h2>
        <p class="text-caption text-on-surface-variant mb-4">Foto kamera dinilai Face Recognition dan Liveness Detection terhadap foto referensi karyawan yang dipilih, lalu dikecilkan dan dikompres seperti pada presensi. Hanya karyawan yang sudah memiliki foto referensi wajah yang tampil.</p>
        @if(count($karyawan) === 0)
            <p class="text-body-md text-on-surface-variant">Belum ada karyawan dengan foto referensi wajah.</p>
        @else
            {{-- Menampilkan pilihan karyawan di kolom kiri bagian atas, dengan lebar yang sama seperti card foto di bawahnya. --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div class="min-w-0">
                    {{-- Menyediakan pilihan karyawan dengan pencarian nama; nama terpilih dipotong rapi sehingga tidak menimpa ikon panah dropdown, dan kolom pencarian di dalam daftar memungkinkan karyawan diketik manual. --}}
                    <div>
                        <label class="block text-body-md font-semibold mb-1.5">Karyawan <span class="text-error">*</span></label>
                        <x-searchable-select
                            name="uc_karyawan_kamera"
                            :items="$itemKaryawan"
                            placeholder="Pilih karyawan"
                            search-placeholder="Ketik nama karyawan..." />
                        <p class="text-caption text-on-surface-variant mt-1">Pilih dari daftar, atau ketik nama pada kolom pencarian di dalam daftar.</p>
                        <p id="uc-kam-galat" class="hidden text-caption text-error mt-1"></p>
                    </div>
                </div>
            </div>

            {{-- Menampilkan card foto di kolom kiri dan hasil utama di card sebelahnya sejajar dengan card foto (pada layar sempit card foto tampil lebih dulu). --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                <div class="min-w-0">
                    {{-- Menampilkan card foto yang sama seperti halaman presensi: tampilan awal berisi tombol Buka Kamera, tampilan kamera langsung beserta arahan liveness, dan pratinjau foto beserta tombol Ambil Ulang. --}}
                    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-4 sm:p-6">
                        <div id="uc-kam-awal">
                            <div class="border-2 border-dashed border-outline-variant rounded-xl aspect-[3/4] sm:aspect-video flex flex-col items-center justify-center gap-3 bg-surface-container-low px-4 text-center">
                                <span class="material-symbols-outlined text-4xl text-secondary">photo_camera</span>
                                <p class="text-body-md text-on-surface-variant">Ambil foto selfi untuk diuji</p>
                                <button type="button" id="uc-kam-buka" class="bg-primary text-on-primary font-semibold text-caption px-4 py-2 rounded-full hover:shadow-md transition-all flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-[18px]">photo_camera</span> Buka Kamera
                                </button>
                                <p id="uc-kam-error" class="hidden text-error text-caption"></p>
                            </div>
                        </div>

                        {{-- Menampilkan tampilan kamera dengan arahan liveness di atasnya; video dibalik seperti cermin sama seperti halaman presensi. --}}
                        <div id="uc-kam-kotak" class="hidden">
                            <div class="relative rounded-xl overflow-hidden bg-black aspect-[3/4] sm:aspect-video">
                                <video id="uc-video" autoplay playsinline muted class="w-full h-full object-cover [transform:scaleX(-1)]"></video>
                                <div class="absolute inset-x-0 top-0 p-3 flex justify-center pointer-events-none">
                                    <span id="uc-liveness-pesan" class="hidden text-caption font-semibold text-white bg-primary/90 px-3 py-2 rounded-full text-center"></span>
                                </div>
                            </div>
                            <div class="flex items-center justify-center gap-3 mt-3">
                                <button type="button" id="uc-kam-batal" class="border border-outline-variant text-secondary font-semibold text-caption px-4 py-2.5 rounded-full hover:bg-surface-container-low transition-all">
                                    Batal
                                </button>
                                <button type="button" id="uc-kam-ambil" disabled title="Ambil Foto" class="w-14 h-14 rounded-full bg-primary text-on-primary flex items-center justify-center shadow-md hover:shadow-lg transition-all ring-4 ring-primary/20 disabled:opacity-50">
                                    <span class="material-symbols-outlined text-2xl">photo_camera</span>
                                </button>
                            </div>
                        </div>

                        {{-- Menampilkan pratinjau foto setelah berhasil diambil beserta tombol Ambil Ulang untuk mengulanginya. --}}
                        <div id="uc-kam-foto" class="hidden relative">
                            <img id="uc-foto-preview" alt="Foto uji kamera" class="w-full aspect-[3/4] sm:aspect-video object-cover rounded-xl">
                            <button type="button" id="uc-kam-ulang" class="absolute bottom-3 right-3 bg-surface-container-lowest/95 text-secondary text-caption font-semibold px-3.5 py-2 rounded-full shadow-sm hover:bg-surface-container-lowest flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[16px]">refresh</span> Ambil Ulang
                            </button>
                        </div>
                    </div>
                </div>
                <div class="rounded-xl border border-outline-variant/30 bg-surface-container-low p-4 min-w-0">
                    <p class="text-body-md font-semibold mb-2">Hasil utama</p>
                    <div id="uc-kam-hasil"><p class="text-body-md text-on-surface-variant">Hasil verifikasi akan tampil di sini setelah foto diuji.</p></div>
                </div>
            </div>

            {{-- Menampilkan detail hasil setelah foto diuji dalam dua card kiri dan kanan: Face Recognition dan Liveness Detection di kiri dan optimalisasi foto di kanan. --}}
            <div id="uc-kam-bawah" class="hidden grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                <div class="rounded-xl border border-outline-variant/30 bg-surface-container-low p-4 min-w-0">
                    <p class="text-body-md font-semibold mb-1">Detail hasil verifikasi</p>
                    <div id="uc-kam-detail"></div>
                </div>
                <div class="rounded-xl border border-outline-variant/30 bg-surface-container-low p-4 min-w-0">
                    <p class="text-body-md font-semibold mb-1">Optimalisasi foto</p>
                    <div id="uc-kam-optimasi"></div>
                </div>
            </div>
        @endif
    </section>

    {{-- Menampilkan uji verifikasi foto galeri: pilihan karyawan dan card foto seperti halaman presensi di kiri, hasil utama di card kanan, lalu detail hasil verifikasi dan optimalisasi foto di dua card bawah. --}}
    <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
        <h2 class="text-body-lg font-semibold mb-1">3. Verifikasi foto galeri</h2>
        <p class="text-caption text-on-surface-variant mb-4">Foto galeri dinilai Face Recognition dan dHash (deteksi foto lama) terhadap foto referensi dan riwayat foto karyawan yang dipilih; liveness tidak dipakai pada foto galeri. Foto yang sudah diuji pada sesi ini ikut menjadi pembanding sehingga foto lama dapat dicoba tanpa presensi sungguhan.</p>
        @if(count($karyawan) === 0)
            <p class="text-body-md text-on-surface-variant">Belum ada karyawan dengan foto referensi wajah.</p>
        @else
            {{-- Menampilkan pilihan karyawan di kolom kiri bagian atas, dengan lebar yang sama seperti card foto di bawahnya. --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div class="min-w-0">
                    {{-- Menyediakan pilihan karyawan dengan pencarian nama; nama terpilih dipotong rapi sehingga tidak menimpa ikon panah dropdown, dan kolom pencarian di dalam daftar memungkinkan karyawan diketik manual. --}}
                    <div>
                        <label class="block text-body-md font-semibold mb-1.5">Karyawan <span class="text-error">*</span></label>
                        <x-searchable-select
                            name="uc_karyawan_galeri"
                            :items="$itemKaryawan"
                            placeholder="Pilih karyawan"
                            search-placeholder="Ketik nama karyawan..." />
                        <p class="text-caption text-on-surface-variant mt-1">Pilih dari daftar, atau ketik nama pada kolom pencarian di dalam daftar.</p>
                        <p id="uc-gal-galat" class="hidden text-caption text-error mt-1"></p>
                    </div>
                </div>
            </div>

            {{-- Menampilkan card foto di kolom kiri dan hasil utama di card sebelahnya sejajar dengan card foto (pada layar sempit card foto tampil lebih dulu). --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                <div class="min-w-0">
                    {{-- Menampilkan card foto yang sama seperti halaman presensi: tampilan awal berisi tombol Pilih dari Galeri, dan pratinjau foto beserta tombol Ganti Foto. --}}
                    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-4 sm:p-6">
                        <input type="file" id="uc-gal-input" accept="image/*" class="hidden">
                        <div id="uc-gal-awal">
                            <div class="border-2 border-dashed border-outline-variant rounded-xl aspect-[3/4] sm:aspect-video flex flex-col items-center justify-center gap-3 bg-surface-container-low px-4 text-center">
                                <span class="material-symbols-outlined text-4xl text-secondary">image</span>
                                <p class="text-body-md text-on-surface-variant">Pilih foto dari galeri untuk diuji</p>
                                <button type="button" id="uc-gal-pilih" class="bg-primary text-on-primary font-semibold text-caption px-4 py-2 rounded-full hover:shadow-md transition-all flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-[18px]">image</span> Pilih dari Galeri
                                </button>
                                <p id="uc-gal-error" class="hidden text-error text-caption"></p>
                            </div>
                        </div>

                        {{-- Menampilkan pratinjau foto galeri setelah dipilih beserta tombol Ganti Foto untuk memilih foto lain. --}}
                        <div id="uc-gal-foto" class="hidden relative">
                            <img id="uc-gal-preview" alt="Foto uji galeri" class="w-full aspect-[3/4] sm:aspect-video object-cover rounded-xl">
                            <button type="button" id="uc-gal-ulang" class="absolute bottom-3 right-3 bg-surface-container-lowest/95 text-secondary text-caption font-semibold px-3.5 py-2 rounded-full shadow-sm hover:bg-surface-container-lowest flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[16px]">refresh</span> Ganti Foto
                            </button>
                        </div>
                    </div>

                    {{-- Menyediakan tombol untuk menghapus riwayat dHash foto uji galeri pada sesi ini agar deteksi foto lama dapat dicoba dari awal. --}}
                    <div class="mt-3 flex flex-wrap items-center justify-center gap-2 text-caption text-on-surface-variant">
                        <button type="button" id="uc-gal-reset" class="border border-outline-variant text-on-surface-variant font-semibold text-caption px-3.5 py-1.5 rounded-full hover:bg-surface-container-low transition-all">Hapus riwayat foto uji</button>
                        <span id="uc-gal-reset-info"></span>
                    </div>
                </div>
                <div class="rounded-xl border border-outline-variant/30 bg-surface-container-low p-4 min-w-0">
                    <p class="text-body-md font-semibold mb-2">Hasil utama</p>
                    <div id="uc-gal-hasil"><p class="text-body-md text-on-surface-variant">Hasil verifikasi akan tampil di sini setelah foto diuji.</p></div>
                </div>
            </div>

            {{-- Menampilkan detail hasil setelah foto diuji dalam dua card kiri dan kanan: Face Recognition dan dHash di kiri dan optimalisasi foto di kanan. --}}
            <div id="uc-gal-bawah" class="hidden grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                <div class="rounded-xl border border-outline-variant/30 bg-surface-container-low p-4 min-w-0">
                    <p class="text-body-md font-semibold mb-1">Detail hasil verifikasi</p>
                    <div id="uc-gal-detail"></div>
                </div>
                <div class="rounded-xl border border-outline-variant/30 bg-surface-container-low p-4 min-w-0">
                    <p class="text-body-md font-semibold mb-1">Optimalisasi foto</p>
                    <div id="uc-gal-optimasi"></div>
                </div>
            </div>
        @endif
    </section>

    {{-- Menampilkan ringkasan seluruh hasil uji yang dapat disalin sebagai bahan evaluasi. --}}
    <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
        <h2 class="text-body-lg font-semibold mb-1">Ringkasan hasil uji</h2>
        <p class="text-caption text-on-surface-variant mb-3">Terisi otomatis setiap pengujian dijalankan; salin lalu tempel pada dokumen evaluasi.</p>
        <textarea id="uc-ringkasan" readonly rows="10" class="w-full px-3 py-2 rounded-lg border border-outline-variant bg-surface-container-low text-caption font-mono"></textarea>
        <div class="mt-3 flex gap-2">
            <button type="button" id="uc-salin" class="bg-primary text-on-primary font-semibold text-caption px-4 py-2 rounded-full hover:shadow-md transition-all inline-flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[18px]">content_copy</span> Salin hasil
            </button>
            <button type="button" id="uc-reset" class="border border-outline-variant text-on-surface-variant font-semibold text-caption px-4 py-2 rounded-full hover:bg-surface-container-low transition-all">Kosongkan</button>
        </div>
    </section>
</div>
@endsection

@push('scripts')
{{-- Memuat skrip halaman uji coba (hapus bersama halaman ini setelah evaluasi selesai). --}}
<script src="{{ asset('assets/js/uji-coba.js') }}?v={{ filemtime(public_path('assets/js/uji-coba.js')) }}" defer></script>
@endpush