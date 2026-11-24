{{-- Menampilkan halaman Uji Coba Presensi (sementara) khusus admin untuk mengevaluasi verifikasi lokasi, verifikasi wajah dan liveness, serta optimasi foto tanpa menyimpan presensi atau foto apa pun; hapus halaman ini setelah evaluasi selesai (lihat routes/uji-coba.php). --}}
@extends('layouts.app')
@section('title', 'Uji Coba Presensi')

@section('content')
{{-- Menampilkan judul halaman beserta breadcrumb. --}}
<x-page-header title="Uji Coba Presensi" subtitle="Halaman sementara untuk evaluasi verifikasi lokasi, verifikasi foto, dan optimasi foto"
    :breadcrumb="[['label' => 'Uji Coba (Sementara)']]" />

{{-- Menyediakan data untuk skrip halaman ini dalam bentuk JSON (bukan skrip yang dijalankan) agar sesuai dengan kebijakan keamanan konten. --}}
<script type="application/json" id="uji-coba-data">@json($data)</script>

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

    {{-- Menampilkan uji verifikasi foto: kamera, tantangan liveness, lalu penilaian wajah dan liveness oleh server terhadap foto referensi karyawan terpilih. --}}
    <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
        <h2 class="text-body-lg font-semibold mb-1">2. Verifikasi foto (wajah dan liveness)</h2>
        <p class="text-caption text-on-surface-variant mb-3">Foto dibandingkan dengan foto referensi karyawan yang dipilih. Hanya karyawan yang sudah memiliki foto referensi wajah yang tampil.</p>
        @if(count($karyawan) === 0)
            <p class="text-body-md text-on-surface-variant">Belum ada karyawan dengan foto referensi wajah.</p>
        @else
            <div class="flex flex-wrap items-center gap-3 mb-3">
                <select id="uc-wajah-karyawan" class="px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
                    @foreach($karyawan as $k)
                        <option value="{{ $k['id'] }}">{{ $k['nama'] }}</option>
                    @endforeach
                </select>
                <button type="button" id="uc-kam-buka" class="bg-primary text-on-primary font-semibold text-caption px-4 py-2 rounded-full hover:shadow-md transition-all inline-flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-[18px]">photo_camera</span> Buka kamera
                </button>
                <button type="button" id="uc-kam-ambil" disabled class="bg-secondary-container text-on-secondary-container font-semibold text-caption px-4 py-2 rounded-full disabled:opacity-40 transition-all inline-flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-[18px]">verified_user</span> Ambil foto dan verifikasi
                </button>
            </div>
            {{-- Menampilkan tampilan kamera dengan arahan liveness di atasnya; video dibalik seperti cermin sama seperti halaman presensi. --}}
            <div id="uc-kam-kotak" class="hidden relative max-w-sm rounded-xl overflow-hidden bg-black mb-3">
                <video id="uc-video" autoplay playsinline muted class="w-full h-auto [transform:scaleX(-1)]"></video>
                <div class="absolute inset-x-0 top-0 p-3 flex justify-center pointer-events-none">
                    <span id="uc-liveness-pesan" class="hidden text-caption font-semibold text-white bg-primary/90 px-3 py-2 rounded-full text-center"></span>
                </div>
            </div>
            <div class="flex flex-wrap items-start gap-4">
                <img id="uc-foto-preview" alt="Foto uji" class="hidden w-32 h-32 object-cover rounded-xl border border-outline-variant/30">
                <div id="uc-wajah-hasil" class="min-w-0 flex-1"></div>
            </div>
        @endif
    </section>

    {{-- Menampilkan uji optimasi foto: gambar dikecilkan di peramban lalu dikompres oleh server, dengan perbandingan ukuran, waktu proses, dan proyeksi penyimpanan. --}}
    <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
        <h2 class="text-body-lg font-semibold mb-1">3. Optimasi foto</h2>
        <p class="text-caption text-on-surface-variant mb-3">Diagnosa server (hosting): </p>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1 text-caption mb-4">
            @foreach($diagnosa as $nama => $nilai)
                <div class="flex justify-between gap-3 border-b border-outline-variant/20 py-1">
                    <dt class="text-on-surface-variant">{{ $nama }}</dt>
                    <dd class="font-semibold text-right">{{ $nilai }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="flex flex-wrap items-center gap-3 mb-3">
            <input type="file" id="uc-opt-file" accept="image/jpeg,image/png,image/webp" class="text-caption">
            <select id="uc-opt-jenis" class="px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
                <option value="presensi">Foto presensi</option>
                <option value="bukti">Bukti izin</option>
            </select>
            {{-- Memilih karyawan pembanding untuk uji Face Recognition pada gambar; tanpa pembanding, hanya wajah sebelum dan sesudah kompres yang dibandingkan. --}}
            <select id="uc-opt-karyawan" class="px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
                <option value="">Tanpa pembanding (bandingkan sebelum dan sesudah kompres)</option>
                @foreach($karyawan as $k)
                    <option value="{{ $k['id'] }}">Bandingkan dengan {{ $k['nama'] }}</option>
                @endforeach
            </select>
            <label class="flex items-center gap-1.5 text-caption">
                <input type="checkbox" id="uc-opt-wajah-cek" checked> Ikut uji Face Recognition
            </label>
            <button type="button" id="uc-opt-jalan" class="bg-primary text-on-primary font-semibold text-caption px-4 py-2 rounded-full hover:shadow-md transition-all inline-flex items-center gap-1.5">
                <span class="material-symbols-outlined text-[18px]">compress</span> Jalankan uji
            </button>
        </div>
        <div id="uc-opt-hasil"></div>
        {{-- Menampilkan hasil Face Recognition pada gambar asli, hasil peramban, dan hasil server. --}}
        <div id="uc-opt-wajah" class="mt-3"></div>
        <div id="uc-opt-proyeksi" class="hidden mt-4 border-t border-outline-variant/20 pt-4">
            <p class="text-body-md font-semibold mb-2">Proyeksi penyimpanan</p>
            <div class="flex flex-wrap items-center gap-3 text-caption mb-2">
                <label class="flex items-center gap-1.5">Karyawan
                    <input type="number" id="uc-proy-karyawan" value="20" min="1" class="w-20 px-2 py-1.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md">
                </label>
                <label class="flex items-center gap-1.5">Foto per karyawan per hari
                    <input type="number" id="uc-proy-foto" value="2" min="1" class="w-16 px-2 py-1.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md">
                </label>
                <label class="flex items-center gap-1.5">Hari kerja per bulan
                    <input type="number" id="uc-proy-hari" value="26" min="1" class="w-16 px-2 py-1.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md">
                </label>
            </div>
            <div id="uc-proy-hasil" class="text-body-md"></div>
        </div>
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