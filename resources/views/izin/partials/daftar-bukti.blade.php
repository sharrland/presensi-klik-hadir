{{-- Menampilkan daftar bukti (foto) sebuah pengajuan izin, sakit, atau cuti (maksimal 3 gambar) beserta tombol pratinjau dan unduhan. --}}
@php
    // Mengambil daftar bukti dari data pengajuan, atau daftar kosong apabila data pengajuan tidak tersedia.
    $daftarBukti = isset($izin) && $izin ? $izin->daftarBukti() : [];
@endphp

{{-- Menampilkan pesan informasi ketika pengajuan tidak memiliki bukti. --}}
@if(count($daftarBukti) === 0)
    @php
        // Mengambil nama file bukti yang sudah diarsipkan (berkasnya dihapus sesuai masa simpan) untuk ditampilkan sebagai kotak abu-abu.
        $buktiArsip = isset($izin) && $izin ? $izin->buktiDiarsipkan() : [];
    @endphp
    @if(count($buktiArsip) > 0)
        {{-- Menampilkan setiap bukti yang sudah diarsipkan dengan ikon abu-abu, nama file asli, dan tanggal arsip; berkasnya tidak dapat dibuka lagi. --}}
        <div class="space-y-2">
            @foreach($buktiArsip as $namaArsip)
                <div class="flex items-center gap-2">
                    <span class="shrink-0 w-8 h-8 flex items-center justify-center rounded-lg bg-surface-container-low border border-dashed border-outline-variant text-on-surface-variant/60">
                        <span class="material-symbols-outlined text-lg">image</span>
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-body-md text-on-surface-variant">{{ $namaArsip }}</p>
                        <p class="text-caption text-on-surface-variant/70">Sudah diarsipkan &middot; {{ $izin->bukti_diarsipkan_pada->translatedFormat('d M Y') }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <p class="text-body-md text-on-surface-variant">Tidak ada bukti</p>
    @endif
@else
    {{-- Menampilkan daftar bukti beserta modal pratinjau; pratinjau ditutup menggunakan tombol Escape. --}}
    <div x-data="{ pratinjau: null }" @keydown.escape.window="pratinjau = null" class="space-y-2">
        {{-- Menampilkan setiap bukti beserta ikon, nama file, dan tombol unduh. --}}
        @foreach($daftarBukti as $i => $bukti)
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-lg shrink-0 text-on-surface-variant">{{ $bukti['gambar'] ? 'image' : 'description' }}</span>
                {{-- Menampilkan tombol untuk membuka pratinjau gambar ukuran penuh dalam modal apabila bukti berupa gambar. --}}
                @if($bukti['gambar'])
                    <button type="button" @click="pratinjau = {{ $i }}" title="Lihat bukti: {{ $bukti['nama'] }}"
                        class="flex-1 min-w-0 truncate text-left text-body-md font-semibold text-primary hover:underline">{{ $bukti['nama'] }}</button>
                @else
                    {{-- Mengarahkan pengguna ke file bukti pada tab baru apabila bukti bukan gambar. --}}
                    <a href="{{ route('izin.bukti', [$izin, $i, 'v' => $bukti['versi']]) }}" target="_blank" rel="noopener" title="Buka bukti: {{ $bukti['nama'] }}"
                        class="flex-1 min-w-0 truncate text-body-md font-semibold text-primary hover:underline">{{ $bukti['nama'] }}</a>
                @endif
                {{-- Menampilkan tombol/aksi untuk mengunduh bukti dengan nama file asli yang dilampirkan karyawan. --}}
                <a href="{{ route('izin.bukti.unduh', [$izin, $i, 'v' => $bukti['versi']]) }}" title="Unduh bukti"
                    class="shrink-0 w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-on-surface-variant hover:bg-surface-container-low transition-all">
                    <span class="material-symbols-outlined text-lg">download</span>
                </a>
            </div>
        @endforeach

        {{-- Menampilkan modal pratinjau gambar bukti ukuran penuh; ditutup lewat tombol x, klik area gelap, atau tombol Escape. --}}
        @foreach($daftarBukti as $i => $bukti)
            @if($bukti['gambar'])
                <div x-show="pratinjau === {{ $i }}" x-cloak @click.self="pratinjau = null"
                    class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
                    <div class="bg-surface-container-lowest rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-auto p-4 relative">
                        <div class="flex items-center justify-between gap-4 mb-3">
                            <p class="text-body-md font-semibold truncate">{{ $bukti['nama'] }}</p>
                            <button type="button" @click="pratinjau = null" title="Tutup"
                                class="shrink-0 w-9 h-9 rounded-full bg-surface-container hover:bg-surface-container-high flex items-center justify-center">
                                <span class="material-symbols-outlined">close</span>
                            </button>
                        </div>
                        {{-- Memuat gambar hanya saat modal pertama kali dibuka agar halaman detail tidak memuat semua bukti sekaligus. --}}
                        <template x-if="pratinjau === {{ $i }}">
                            <img src="{{ route('izin.bukti', [$izin, $i, 'v' => $bukti['versi']]) }}" alt="Bukti {{ $bukti['nama'] }}" class="w-full h-auto rounded-xl">
                        </template>
                    </div>
                </div>
            @endif
        @endforeach
    </div>
@endif