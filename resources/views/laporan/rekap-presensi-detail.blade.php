{{-- Menampilkan halaman rekap detail satu karyawan untuk admin, meliputi rekap presensi bulanan, riwayat presensi, dan rekap lembur berdasarkan jenis rekap, bulan, dan tahun yang dipilih. --}}
@extends('layouts.app')
@section('title', 'Detail Rekap Presensi')

@section('content')
{{-- Menampilkan judul halaman beserta nama dan jabatan karyawan serta navigasi breadcrumb. --}}
<x-page-header title="Detail Rekap Presensi" subtitle="{{ $karyawan->user->nama ?? 'Karyawan Dihapus' }} - {{ $karyawan->jabatan->nama_jabatan ?? '-' }}"
    :breadcrumb="[['label' => 'Laporan'], ['label' => 'Rekap Presensi', 'url' => route('laporan.rekap')], ['label' => 'Detail']]">
    <x-slot:action>
        <div class="flex gap-2">
            {{-- Mengarahkan pengguna ke unduhan file Excel rekap detail melalui tombol Ekspor Excel, sesuai jenis rekap, tahun, dan bulan terpilih. --}}
            <a href="{{ route('laporan.rekap.detail.export', ['karyawan' => $karyawan->id_karyawan, 'jenis_rekap' => $jenisRekap, 'tahun' => $tahun ?? 'semua', 'bulan' => $bulan ?? 'semua']) }}" class="bg-surface-container-low border border-outline-variant font-semibold px-4 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">download</span> Ekspor Excel
            </a>
            {{-- Menampilkan tombol/aksi untuk mencetak rekap detail sebagai PDF dengan membawa filter dan pengurutan yang sedang dipakai. --}}
            <button type="button" onclick="cetakPdfRekapDetail('{{ route('laporan.rekap.detail.print', ['karyawan' => $karyawan->id_karyawan, 'jenis_rekap' => $jenisRekap, 'tahun' => $tahun ?? 'semua', 'bulan' => $bulan ?? 'semua', 'sort_riwayat' => request('sort_riwayat'), 'dir_riwayat' => request('dir_riwayat'), 'sort_lembur' => request('sort_lembur'), 'dir_lembur' => request('dir_lembur')]) }}')"
                class="bg-primary-container text-on-primary-container font-semibold px-4 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">print</span> Cetak / PDF
            </button>
        </div>
    </x-slot:action>
</x-page-header>

{{-- Menyediakan bingkai tersembunyi yang memuat halaman cetak rekap detail untuk proses cetak PDF tanpa berpindah halaman. --}}
<iframe id="cetak-pdf-frame" style="position: fixed; width: 0; height: 0; border: 0; visibility: hidden;" aria-hidden="true"></iframe>
{{-- Menyediakan skrip untuk memuat halaman cetak ke bingkai tersembunyi lalu memicu dialog cetak setelah bingkai selesai dimuat. --}}
<script>
    // Digunakan untuk memuat halaman cetak ke bingkai tersembunyi lalu memicu dialog cetak setelah bingkai selesai dimuat.
    function cetakPdfRekapDetail(url) {
        const frame = document.getElementById('cetak-pdf-frame');
        frame.onload = function () {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        };
        frame.src = url;
    }
</script>

{{-- Menampilkan wadah filter rekap detail. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
    {{-- Menyediakan filter berdasarkan jenis rekap, bulan, dan tahun, beserta tombol Tampilkan untuk menerapkannya. --}}
    <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-3 md:items-end">
        <div>
            {{-- Menyediakan filter berdasarkan jenis rekap (semua, presensi bulanan, riwayat presensi, atau lembur). --}}
            <label class="block text-body-md font-semibold mb-1.5">Jenis Rekap</label>
            <select name="jenis_rekap" class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
                <option value="semua" @selected($jenisRekap === 'semua')>Semua Rekap</option>
                <option value="presensi" @selected($jenisRekap === 'presensi')>Presensi Bulanan</option>
                <option value="riwayat" @selected($jenisRekap === 'riwayat')>Riwayat Presensi</option>
                <option value="lembur" @selected($jenisRekap === 'lembur')>Lembur</option>
            </select>
        </div>
        {{-- Menyediakan filter berdasarkan bulan dengan pencarian, dengan pilihan Semua Bulan. --}}
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Bulan</label>
            <x-searchable-select
                name="bulan"
                :items="collect(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'])->map(fn ($nama, $i) => ['value' => (string) ($i + 1), 'label' => $nama])->prepend(['value' => 'semua', 'label' => 'Semua Bulan'])"
                :selected="$bulan ? (string) $bulan : 'semua'"
                placeholder="Semua Bulan"
                search-placeholder="Cari bulan..." />
        </div>
        {{-- Menyediakan filter berdasarkan tahun yang memiliki data presensi dengan pencarian, dengan pilihan Semua Tahun. --}}
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Tahun</label>
            <x-searchable-select
                name="tahun"
                :items="$tahunTersedia->map(fn ($t) => ['value' => (string) $t, 'label' => (string) $t])->prepend(['value' => 'semua', 'label' => 'Semua Tahun'])"
                :selected="$tahun ? (string) $tahun : 'semua'"
                placeholder="Semua Tahun"
                search-placeholder="Cari tahun..." />
        </div>
        {{-- Menampilkan tombol/aksi untuk menerapkan filter rekap. --}}
        <div>
            <button type="submit" class="w-full bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-lg">search</span> Tampilkan
            </button>
        </div>
    </form>
</div>

{{-- Membatasi tampilan rekap presensi bulanan hanya ketika jenis rekap Presensi Bulanan atau Semua dipilih. --}}
@if(in_array($jenisRekap, ['presensi', 'semua'], true))
{{-- Menampilkan kartu rekap presensi bulanan beserta keterangan periode. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-outline-variant/20">
        <h2 class="text-lg font-bold text-on-surface">Rekap Presensi Bulanan</h2>
        <p class="text-body-md text-on-surface-variant mt-0.5">Menampilkan {{ $namaPeriode }}</p>
    </div>

    {{-- Menampilkan rekap presensi bulanan dalam bentuk tabel kalender: satu baris per bulan dan satu kolom per tanggal (1-31). --}}
    <div class="overflow-x-auto">
        <table class="w-full text-center border-collapse text-caption">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-2 px-3 font-label-md text-label-md text-secondary uppercase text-left sticky left-0 bg-surface-container-low z-10 w-28">Bulan</th>
                    @for($d = 1; $d <= 31; $d++)
                        <th class="py-2 px-2 font-label-md text-label-md text-secondary w-9">{{ $d }}</th>
                    @endfor
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                {{-- Menampilkan setiap bulan sebagai satu baris berisi kode presensi pada setiap tanggal, atau tampilan kosong ketika tidak ada data. --}}
                @forelse($bulanData as $blok)
                    <tr>
                        <td class="py-2 px-3 text-left font-medium sticky left-0 bg-surface-container-lowest whitespace-nowrap">{{ $blok['label'] }}</td>
                        {{-- Menampilkan kode presensi setiap tanggal beserta keterangan tooltip apabila tersedia. --}}
                        @foreach($blok['hari'] as $h)
                            <td class="{{ $h['kelas'] }} py-2 px-1 font-semibold" @if(!empty($h['tooltip'])) title="{{ $h['tooltip'] }}" @endif>{{ $h['kode'] }}</td>
                        @endforeach
                    </tr>
                @empty
                    {{-- Menampilkan tampilan khusus ketika tidak ada data presensi bulanan. --}}
                    <tr><td colspan="32"><x-empty-state icon="calendar_month" title="Tidak ada data" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan legenda keterangan kode presensi beserta warnanya. --}}
    <div class="px-5 py-4 border-t border-outline-variant/20">
        <p class="text-caption text-on-surface-variant mb-2">Keterangan:</p>
        <div class="flex flex-wrap gap-2">
            @foreach($keteranganKode as $k)
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-caption font-semibold {{ $k['kelas'] }}">
                    @if($k['kode'])
                        <span class="font-bold">{{ $k['kode'] }}</span>
                    @endif
                    {{ $k['label'] }}
                </span>
            @endforeach
        </div>
    </div>
</div>
@endif

{{-- Membatasi tampilan riwayat presensi hanya ketika jenis rekap Riwayat Presensi atau Semua dipilih. --}}
@if(in_array($jenisRekap, ['riwayat', 'semua'], true))
{{-- Menampilkan kartu riwayat presensi beserta keterangan periode. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-outline-variant/20">
        <h2 class="text-lg font-bold text-on-surface">Riwayat Presensi</h2>
        <p class="text-body-md text-on-surface-variant mt-0.5">Menampilkan {{ $namaPeriode }}</p>
    </div>

    {{-- Menampilkan riwayat presensi dalam bentuk tabel dengan kolom yang dapat diurutkan berdasarkan tanggal, shift, dan status. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse border border-outline-variant/40">
            <thead>
                <tr class="bg-surface-container-low/50">
                    <th class="py-3 px-3 border border-outline-variant/40 font-label-md text-label-md text-secondary uppercase text-center w-14">No</th>
                    <x-sortable-th field="tanggal" label="Tanggal" align="center" sort-param="sort_riwayat" dir-param="dir_riwayat" />
                    <x-sortable-th field="shift" label="Shift" align="center" sort-param="sort_riwayat" dir-param="dir_riwayat" />
                    <th class="py-3 px-3 border border-outline-variant/40 font-label-md text-label-md text-secondary uppercase text-center">Jenis</th>
                    <th class="py-3 px-3 border border-outline-variant/40 font-label-md text-label-md text-secondary uppercase text-center">Jam</th>
                    <th class="py-3 px-3 border border-outline-variant/40 font-label-md text-label-md text-secondary uppercase text-center">Foto</th>
                    <th class="py-3 px-3 border border-outline-variant/40 font-label-md text-label-md text-secondary uppercase text-center">Verifikasi Foto</th>
                    <th class="py-3 px-3 border border-outline-variant/40 font-label-md text-label-md text-secondary uppercase text-center">Lokasi</th>
                    <x-sortable-th field="status" label="Status" align="center" sort-param="sort_riwayat" dir-param="dir_riwayat" />
                    <th class="py-3 px-3 border border-outline-variant/40 font-label-md text-label-md text-secondary uppercase text-center">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                {{-- Menampilkan setiap data riwayat sebagai baris tabel, atau tampilan kosong ketika tidak ada riwayat. --}}
                @forelse($riwayatData as $row)
                    {{-- Mengambil data presensi dari baris riwayat yang sedang ditampilkan. --}}
                    @php $p = $row['presensi']; @endphp
                    @if($row['tipe'] === 'pengajuan')
                        {{-- Menampilkan baris pengajuan (izin, sakit, atau cuti) beserta nomor, tanggal, shift, bukti, status, dan keterangan. --}}
                        <tr>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center text-on-surface-variant">{{ $riwayatData->firstItem() + $loop->index }}</td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center whitespace-nowrap">{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">
                                <p>{{ $row['shift_label'] ?: '-' }}</p>
                                @if($row['shift_jam'])
                                    <p class="whitespace-nowrap">{{ $row['shift_jam'] }}</p>
                                @endif
                            </td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center font-semibold">Pengajuan {{ $row['jenis_pengajuan'] }}</td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">-</td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">
                                {{-- Menampilkan daftar bukti pengajuan berupa gambar kecil atau nama file dengan modal pratinjau ukuran penuh, atau pesan ketika tidak ada bukti. --}}
                                @if(count($row['bukti']) > 0)
                                    <div class="flex flex-wrap justify-center gap-1.5">
                                        @foreach($row['bukti'] as $bi => $bukti)
                                            <div x-data="{ previewFoto: false }" class="flex justify-center">
                                                <button type="button" @click="previewFoto = true" title="Lihat bukti ukuran penuh: {{ $bukti['nama'] }}" class="block">
                                                    @if($bukti['gambar'])
                                                        <img src="{{ route('izin.bukti', [$row['izin'], $bi, 'v' => $bukti['versi']]) }}" alt="{{ $bukti['nama'] }}" class="w-14 h-14 object-cover rounded-lg border border-outline-variant/30 hover:opacity-90 transition-opacity">
                                                    @else
                                                        <span class="inline-flex items-center gap-1 text-caption font-semibold text-primary hover:underline"><span class="material-symbols-outlined text-lg">description</span>{{ $bukti['nama'] }}</span>
                                                    @endif
                                                </button>
                                                {{-- Menampilkan modal untuk pratinjau bukti pengajuan ukuran penuh; ditutup lewat tombol x, klik area gelap, atau tombol Escape. --}}
                                                <div x-show="previewFoto" x-cloak @keydown.escape.window="previewFoto = false" @click.self="previewFoto = false"
                                                    class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
                                                    <div class="bg-surface-container-lowest rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-auto p-4 relative text-left">
                                                        <div class="flex items-center justify-between gap-4 mb-3">
                                                            <p class="text-body-md font-semibold">Bukti Pengajuan {{ $row['jenis_pengajuan'] }} - {{ $row['tanggal']->translatedFormat('d M Y') }}</p>
                                                            <button type="button" @click="previewFoto = false" title="Tutup"
                                                                class="shrink-0 w-9 h-9 rounded-full bg-surface-container hover:bg-surface-container-high flex items-center justify-center">
                                                                <span class="material-symbols-outlined">close</span>
                                                            </button>
                                                        </div>
                                                        <template x-if="previewFoto">
                                                            @if($bukti['gambar'])
                                                                <img src="{{ route('izin.bukti', [$row['izin'], $bi, 'v' => $bukti['versi']]) }}" alt="{{ $bukti['nama'] }}" class="w-full h-auto rounded-xl">
                                                            @else
                                                                <iframe src="{{ route('izin.bukti', [$row['izin'], $bi, 'v' => $bukti['versi']]) }}" title="{{ $bukti['nama'] }}" class="w-full h-[75vh] rounded-xl border border-outline-variant/30"></iframe>
                                                            @endif
                                                        </template>
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @elseif($row['izin'] && count($row['izin']->buktiDiarsipkan()) > 0)
                                    {{-- Menampilkan kotak abu-abu "Diarsipkan" pengganti bukti yang berkasnya sudah dihapus sesuai masa simpan. --}}
                                    <x-foto-arsip ukuran="kecil" :tanggal="$row['izin']->bukti_diarsipkan_pada" />
                                @else
                                    <span class="text-on-surface-variant">Tidak ada bukti</span>
                                @endif
                            </td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">-</td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">-</td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-caption font-semibold {{ $row['status_kelas'] }}">{{ $row['status_label'] }}</span>
                            </td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">{{ $row['keterangan'] ?: '-' }}</td>
                        </tr>
                    @else
                    {{-- Menampilkan baris presensi masuk dan presensi pulang untuk setiap tanggal yang memiliki data presensi. --}}
                    @foreach(['masuk', 'pulang'] as $jenis)
                        @php
                            // Menentukan data foto, sumber foto, status kemiripan foto, koordinat lokasi, dan jam presensi untuk sisi masuk atau pulang.
                            $adaFoto = (bool) $p->{'foto_' . $jenis};
                            $sumberFoto = $p->{'sumber_foto_' . $jenis};
                            $miripFoto = (bool) $p->{'foto_' . $jenis . '_mirip_sebelumnya'};
                            $lat = $p->{'latitude_' . $jenis};
                            $lng = $p->{'longitude_' . $jenis};
                            $jam = $row['jam_' . $jenis];
                            $judulFoto = $jenis === 'masuk' ? 'Foto Presensi Masuk' : 'Foto Presensi Pulang';
                        @endphp
                        {{-- Menampilkan satu baris untuk sisi presensi (masuk atau pulang) beserta jam, foto, verifikasi foto, dan lokasi. --}}
                        <tr>
                            @if($loop->first)
                                {{-- Menampilkan nomor, tanggal, dan shift pada baris pertama dengan rowspan agar berlaku untuk presensi masuk dan pulang. --}}
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center text-on-surface-variant">{{ $riwayatData->firstItem() + $loop->parent->index }}</td>
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center whitespace-nowrap">{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center">
                                    <p>{{ $row['shift_label'] ?: '-' }}</p>
                                    @if($row['shift_jam'])
                                        <p class="whitespace-nowrap">{{ $row['shift_jam'] }}</p>
                                    @endif
                                </td>
                            @endif
                            <td class="py-3 px-3 border border-outline-variant/40 text-center font-semibold">Presensi {{ ucfirst($jenis) }}</td>
                            <td class="py-3 px-3 border border-outline-variant/40 text-center whitespace-nowrap">{{ $jam?->format('H:i') ?? '-' }}</td>
                            {{-- Menampilkan foto presensi berupa gambar kecil dengan modal pratinjau ukuran penuh, atau tanda strip ketika tidak ada foto. --}}
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">
                                @if($adaFoto)
                                    {{-- Menampilkan modal untuk pratinjau foto presensi ukuran penuh; ditutup lewat tombol x, klik area gelap, atau tombol Escape. --}}
                                    <div x-data="{ previewFoto: false }" class="flex justify-center">
                                        <button type="button" @click="previewFoto = true" title="Lihat foto ukuran penuh" class="block">
                                            <img src="{{ route('presensi.foto', [$p, $jenis]) }}" alt="{{ $judulFoto }}" class="w-14 h-14 object-cover rounded-lg border border-outline-variant/30 hover:opacity-90 transition-opacity">
                                        </button>
                                        <div x-show="previewFoto" x-cloak @keydown.escape.window="previewFoto = false" @click.self="previewFoto = false"
                                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
                                            <div class="bg-surface-container-lowest rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-auto p-4 relative text-left">
                                                <div class="flex items-center justify-between gap-4 mb-3">
                                                    <p class="text-body-md font-semibold">{{ $judulFoto }} - {{ $row['tanggal']->translatedFormat('d M Y') }}</p>
                                                    <button type="button" @click="previewFoto = false" title="Tutup"
                                                        class="shrink-0 w-9 h-9 rounded-full bg-surface-container hover:bg-surface-container-high flex items-center justify-center">
                                                        <span class="material-symbols-outlined">close</span>
                                                    </button>
                                                </div>
                                                <img src="{{ route('presensi.foto', [$p, $jenis]) }}" alt="{{ $judulFoto }}" class="w-full h-auto rounded-xl">
                                            </div>
                                        </div>
                                    </div>
                                @else
                                    <span class="text-on-surface-variant">-</span>
                                @endif
                            </td>
                            {{-- Menampilkan informasi verifikasi foto, meliputi sumber foto (galeri atau kamera), status verifikasi wajah, dan peringatan apabila foto mirip foto lama. --}}
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">
                                @if($adaFoto)
                                    <div class="flex flex-col items-center gap-1.5">
                                        @if($sumberFoto === 'galeri')
                                            <span class="inline-flex items-center gap-1 text-caption font-semibold text-on-warning-container bg-warning-container/50 px-2 py-0.5 rounded-full">
                                                <span class="material-symbols-outlined text-[14px]">image</span> Dari Galeri
                                            </span>
                                        @elseif($sumberFoto === 'kamera')
                                            <span class="inline-flex items-center gap-1 text-caption font-semibold text-success bg-success/10 px-2 py-0.5 rounded-full">
                                                <span class="material-symbols-outlined text-[14px]">photo_camera</span> Dari Kamera
                                            </span>
                                        @else
                                            <span class="text-on-surface-variant">-</span>
                                        @endif
                                        <x-status-wajah :status="$p->{'status_wajah_' . $jenis}" :jarak="$p->{'jarak_wajah_' . $jenis}" />
                                        <x-status-liveness :status="$p->{'status_liveness_' . $jenis}" :tantangan="$p->{'tantangan_liveness_' . $jenis}" />
                                        {{-- Menampilkan pesan peringatan ketika foto terdeteksi mirip dengan foto presensi sebelumnya, sebagai bahan pemeriksaan manual. --}}
                                        @if($miripFoto)
                                            <span class="inline-flex items-center gap-1 text-caption font-semibold text-error bg-error/10 px-2 py-0.5 rounded-full" title="Foto ini terdeteksi mirip dengan salah satu foto presensi sebelumnya milik karyawan ini - periksa manual, ini bukan bukti pasti kecurangan.">
                                                <span class="material-symbols-outlined text-[14px]">warning</span> Mirip Foto Lama
                                            </span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-on-surface-variant">-</span>
                                @endif
                            </td>
                            {{-- Menampilkan lokasi presensi berupa peta Google Maps beserta koordinat lintang dan bujur apabila data lokasi tersedia. --}}
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">
                                @if($lat && $lng)
                                    <div class="w-36 h-20 mx-auto rounded-lg overflow-hidden border border-outline-variant/30">
                                        <iframe src="https://www.google.com/maps?q={{ $lat }},{{ $lng }}&z=17&output=embed"
                                            width="100%" height="100%" style="border:0;" loading="lazy"
                                            referrerpolicy="no-referrer-when-downgrade" title="Peta lokasi presensi {{ $jenis }}"></iframe>
                                    </div>
                                    <p class="text-caption text-on-surface-variant/70 mt-1">Lat: {{ $lat }}</p>
                                    <p class="text-caption text-on-surface-variant/70">Long: {{ $lng }}</p>
                                @else
                                    <span class="text-on-surface-variant">-</span>
                                @endif
                            </td>
                            @if($loop->first)
                                {{-- Menampilkan status dan keterangan pada baris pertama dengan rowspan agar berlaku untuk presensi masuk dan pulang. --}}
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-caption font-semibold {{ $row['status_kelas'] }}">{{ $row['status_label'] }}</span>
                                </td>
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center">{!! nl2br(e($row['keterangan'] ?: '-')) !!}</td>
                            @endif
                        </tr>
                    @endforeach
                    @endif
                @empty
                    {{-- Menampilkan tampilan khusus ketika tidak ada riwayat presensi. --}}
                    <tr><td colspan="10"><x-empty-state icon="event_busy" title="Tidak ada riwayat presensi" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk riwayat presensi. --}}
    <x-pagination :paginator="$riwayatData" item-label="riwayat" />
</div>
@endif

{{-- Membatasi tampilan rekap lembur hanya ketika jenis rekap Lembur atau Semua dipilih. --}}
@if(in_array($jenisRekap, ['lembur', 'semua'], true))
{{-- Menampilkan kartu rekap lembur beserta keterangan periode. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-outline-variant/20">
        <h2 class="text-lg font-bold text-on-surface">Rekap Lembur</h2>
        <p class="text-body-md text-on-surface-variant mt-0.5">Menampilkan {{ $namaPeriode }}</p>
    </div>

    {{-- Menampilkan rekap lembur dalam bentuk tabel dengan kolom yang dapat diurutkan berdasarkan tanggal, shift, jam, dan durasi lembur. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-4 px-4 font-label-md text-label-md text-secondary uppercase w-14">No</th>
                    <x-sortable-th field="tanggal" label="Tanggal" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="shift" label="Shift" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="jam_masuk" label="Jam Masuk" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="jam_pulang" label="Jam Pulang" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="mulai_lembur" label="Mulai Lembur" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="selesai_lembur" label="Selesai Lembur" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="total_jam_lembur" label="Total Lembur" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="alasan_lembur" label="Alasan Lembur" sort-param="sort_lembur" dir-param="dir_lembur" />
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                {{-- Menampilkan setiap lembur sebagai baris tabel beserta jam masuk, jam pulang, rentang lembur, total lembur, dan alasan, atau tampilan kosong ketika tidak ada data. --}}
                @forelse($lemburData as $row)
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-3 px-4 text-on-surface-variant">{{ $lemburData->firstItem() + $loop->index }}</td>
                        <td class="py-3 px-4">{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                        <td class="py-3 px-4">{{ $row['shift'] ?: '-' }}</td>
                        <td class="py-3 px-4">{{ $row['jam_masuk']?->format('H:i') ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['jam_pulang']?->format('H:i') ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['mulai_lembur'] ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['selesai_lembur'] ?? '-' }}</td>
                        <td class="py-3 px-4 font-semibold text-primary">{{ $row['total_jam_lembur'] ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['alasan_lembur'] ?: '-' }}</td>
                    </tr>
                @empty
                    {{-- Menampilkan tampilan khusus ketika tidak ada data lembur. --}}
                    <tr><td colspan="9"><x-empty-state icon="schedule" title="Tidak ada data lembur" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk rekap lembur. --}}
    <x-pagination :paginator="$lemburData" item-label="lembur" />
</div>
@endif

{{-- Mengarahkan pengguna kembali ke halaman rekap presensi melalui tombol Kembali, dengan bulan dan tahun yang sedang dipilih. --}}
<div class="flex justify-end mt-4">
    <a href="{{ route('laporan.rekap', array_filter(['bulan' => $bulan, 'tahun' => $tahun])) }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all flex items-center gap-2">
        Kembali
    </a>
</div>
@endsection