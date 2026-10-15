{{-- Menampilkan halaman detail rekap presensi dan lembur per karyawan. --}}
@extends('layouts.app')
@section('title', 'Detail Rekap Presensi')

@section('content')
<x-page-header title="Detail Rekap Presensi" subtitle="{{ $karyawan->user->nama ?? 'Karyawan Dihapus' }} - {{ $karyawan->jabatan->nama_jabatan ?? '-' }}"
    :breadcrumb="[['label' => 'Laporan'], ['label' => 'Rekap Presensi', 'url' => route('laporan.rekap')], ['label' => 'Detail']]">
    <x-slot:action>
        {{-- Menampilkan tombol/aksi untuk ekspor data detail rekap ke Excel (satu sheet untuk satu jenis rekap, multi-sheet untuk jenis rekap "Semua Rekap") atau cetak ke PDF. --}}
        <div class="flex gap-2">
            <a href="{{ route('laporan.rekap.detail.export', ['karyawan' => $karyawan->id_karyawan, 'jenis_rekap' => $jenisRekap, 'tahun' => $tahun ?? 'semua', 'bulan' => $bulan ?? 'semua']) }}" class="bg-surface-container-low border border-outline-variant font-semibold px-4 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">download</span> Export Excel
            </a>
            {{-- Tombol Cetak/PDF memuat halaman cetak ke dalam iframe tersembunyi lalu langsung memicu dialog Print
                 bawaan browser, sehingga pengguna tetap berada di halaman ini (tidak pindah ke tab/halaman baru). --}}
            <button type="button" onclick="cetakPdfRekapDetail('{{ route('laporan.rekap.detail.print', ['karyawan' => $karyawan->id_karyawan, 'jenis_rekap' => $jenisRekap, 'tahun' => $tahun ?? 'semua', 'bulan' => $bulan ?? 'semua', 'sort_riwayat' => request('sort_riwayat'), 'dir_riwayat' => request('dir_riwayat'), 'sort_lembur' => request('sort_lembur'), 'dir_lembur' => request('dir_lembur')]) }}')"
                class="bg-primary-container text-on-primary-container font-semibold px-4 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">print</span> Cetak / PDF
            </button>
        </div>
    </x-slot:action>
</x-page-header>

{{-- Iframe tersembunyi yang menampung halaman cetak agar dialog Print browser dapat dipicu langsung tanpa berpindah halaman. --}}
<iframe id="cetak-pdf-frame" style="position: fixed; width: 0; height: 0; border: 0; visibility: hidden;" aria-hidden="true"></iframe>
<script>
    function cetakPdfRekapDetail(url) {
        const frame = document.getElementById('cetak-pdf-frame');
        frame.onload = function () {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        };
        frame.src = url;
    }
</script>

{{-- Menyediakan filter berdasarkan jenis rekap, bulan, dan tahun. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
    <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-3 md:items-end">
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Jenis Rekap</label>
            <select name="jenis_rekap" class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
                <option value="semua" @selected($jenisRekap === 'semua')>Semua Rekap</option>
                <option value="presensi" @selected($jenisRekap === 'presensi')>Presensi Bulanan</option>
                <option value="riwayat" @selected($jenisRekap === 'riwayat')>Riwayat Presensi</option>
                <option value="lembur" @selected($jenisRekap === 'lembur')>Lembur</option>
            </select>
        </div>
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Bulan</label>
            <x-searchable-select
                name="bulan"
                :items="collect(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'])->map(fn ($nama, $i) => ['value' => (string) ($i + 1), 'label' => $nama])->prepend(['value' => 'semua', 'label' => 'Semua Bulan'])"
                :selected="$bulan ? (string) $bulan : 'semua'"
                placeholder="Semua Bulan"
                search-placeholder="Cari bulan..." />
        </div>
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Tahun</label>
            <x-searchable-select
                name="tahun"
                :items="$tahunTersedia->map(fn ($t) => ['value' => (string) $t, 'label' => (string) $t])->prepend(['value' => 'semua', 'label' => 'Semua Tahun'])"
                :selected="$tahun ? (string) $tahun : 'semua'"
                placeholder="Semua Tahun"
                search-placeholder="Cari tahun..." />
        </div>
        <div>
            <button type="submit" class="w-full bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center justify-center gap-2">
                <span class="material-symbols-outlined text-lg">search</span> Tampilkan
            </button>
        </div>
    </form>
</div>

{{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Presensi Bulanan. --}}
@if(in_array($jenisRekap, ['presensi', 'semua'], true))
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-outline-variant/20">
        <h2 class="text-lg font-bold text-on-surface">Rekap Presensi Bulanan</h2>
        <p class="text-body-md text-on-surface-variant mt-0.5">Menampilkan {{ $namaPeriode }}</p>
    </div>

    {{-- Menampilkan daftar rekap presensi harian dalam bentuk tabel. --}}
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
                @forelse($bulanData as $blok)
                    <tr>
                        <td class="py-2 px-3 text-left font-medium sticky left-0 bg-surface-container-lowest whitespace-nowrap">{{ $blok['label'] }}</td>
                        @foreach($blok['hari'] as $h)
                            <td class="{{ $h['kelas'] }} py-2 px-1 font-semibold" @if(!empty($h['tooltip'])) title="{{ $h['tooltip'] }}" @endif>{{ $h['kode'] }}</td>
                        @endforeach
                    </tr>
                {{-- Menampilkan tampilan khusus ketika data presensi bulanan tidak tersedia. --}}
                @empty
                    <tr><td colspan="32"><x-empty-state icon="calendar_month" title="Tidak ada data" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan keterangan kode status presensi yang digunakan pada tabel. --}}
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

{{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Riwayat Presensi. --}}
@if(in_array($jenisRekap, ['riwayat', 'semua'], true))
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-outline-variant/20">
        <h2 class="text-lg font-bold text-on-surface">Riwayat Presensi</h2>
        <p class="text-body-md text-on-surface-variant mt-0.5">Menampilkan {{ $namaPeriode }}</p>
    </div>

    {{-- Menampilkan daftar riwayat presensi harian karyawan beserta bukti foto, sumber foto, dan lokasi tercatat masuk/pulang. --}}
    <div class="overflow-x-auto">
        {{-- Susunan kolom: NO | TANGGAL | SHIFT | JENIS | JAM | FOTO | SUMBER FOTO | LOKASI | STATUS | KETERANGAN.
             Setiap tanggal tampil dua baris (Masuk dan Pulang); kolom No, Tanggal, Shift, Status, dan Keterangan digabung (rowspan=2).
             Format tanggal sama dengan tabel Rekap Lembur (d M Y). Peringatan "Mirip Foto Lama" (pHash) ditampilkan di kolom Verifikasi Foto. --}}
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
                @forelse($riwayatData as $row)
                    @php $p = $row['presensi']; @endphp
                    {{-- Menampilkan satu baris "Pengajuan" (Izin/Sakit/Cuti sehari penuh) berisi bukti foto dan alasan pengajuan,
                         atau dua baris (Presensi Masuk lalu Presensi Pulang) untuk presensi biasa. --}}
                    @if($row['tipe'] === 'pengajuan')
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
                            {{-- Menampilkan gambar bukti pengajuan (maksimal 3) atau keterangan bila tidak ada bukti. Cara melihatnya sama seperti
                                 foto presensi: klik gambar untuk membuka pratinjau ukuran penuh pada modal di halaman yang sama (tidak berpindah
                                 halaman); tutup lewat tombol x, klik area gelap, atau tombol Esc. --}}
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">
                                @if(count($row['bukti']) > 0)
                                    <div class="flex flex-wrap justify-center gap-1.5">
                                        @foreach($row['bukti'] as $bi => $bukti)
                                            <div x-data="{ previewFoto: false }" class="flex justify-center">
                                                <button type="button" @click="previewFoto = true" title="Lihat bukti ukuran penuh: {{ $bukti['nama'] }}" class="block">
                                                    @if($bukti['gambar'])
                                                        <img src="{{ route('izin.bukti', [$row['izin'], $bi]) }}" alt="{{ $bukti['nama'] }}" class="w-14 h-14 object-cover rounded-lg border border-outline-variant/30 hover:opacity-90 transition-opacity">
                                                    @else
                                                        <span class="inline-flex items-center gap-1 text-caption font-semibold text-primary hover:underline"><span class="material-symbols-outlined text-lg">description</span>{{ $bukti['nama'] }}</span>
                                                    @endif
                                                </button>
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
                                                        {{-- Memuat gambar hanya saat modal dibuka agar halaman tidak memuat ulang semua bukti sekaligus. --}}
                                                        <template x-if="previewFoto">
                                                            @if($bukti['gambar'])
                                                                <img src="{{ route('izin.bukti', [$row['izin'], $bi]) }}" alt="{{ $bukti['nama'] }}" class="w-full h-auto rounded-xl">
                                                            @else
                                                                <iframe src="{{ route('izin.bukti', [$row['izin'], $bi]) }}" title="{{ $bukti['nama'] }}" class="w-full h-[75vh] rounded-xl border border-outline-variant/30"></iframe>
                                                            @endif
                                                        </template>
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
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
                    @foreach(['masuk', 'pulang'] as $jenis)
                        @php
                            $adaFoto = (bool) $p->{'foto_' . $jenis};
                            $sumberFoto = $p->{'sumber_foto_' . $jenis};
                            $miripFoto = (bool) $p->{'foto_' . $jenis . '_mirip_sebelumnya'};
                            $lat = $p->{'latitude_' . $jenis};
                            $lng = $p->{'longitude_' . $jenis};
                            $jam = $row['jam_' . $jenis];
                            $judulFoto = $jenis === 'masuk' ? 'Foto Presensi Masuk' : 'Foto Presensi Pulang';
                        @endphp
                        <tr>
                            {{-- Menampilkan No, Tanggal (d M Y), dan Shift (nama + jam shift) hanya pada baris pertama dengan rowspan=2. --}}
                            @if($loop->first)
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center text-on-surface-variant">{{ $riwayatData->firstItem() + $loop->parent->index }}</td>
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center whitespace-nowrap">{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center">
                                    <p>{{ $row['shift_label'] ?: '-' }}</p>
                                    @if($row['shift_jam'])
                                        <p class="whitespace-nowrap">{{ $row['shift_jam'] }}</p>
                                    @endif
                                </td>
                            @endif
                            {{-- Menampilkan jenis presensi (Masuk/Pulang). --}}
                            <td class="py-3 px-3 border border-outline-variant/40 text-center font-semibold">Presensi {{ ucfirst($jenis) }}</td>
                            {{-- Menampilkan jam presensi tercatat pada kolom tersendiri. --}}
                            <td class="py-3 px-3 border border-outline-variant/40 text-center whitespace-nowrap">{{ $jam?->format('H:i') ?? '-' }}</td>
                            {{-- Menampilkan foto presensi beserta pratinjau ukuran penuh. --}}
                            <td class="py-3 px-3 border border-outline-variant/40 text-center">
                                @if($adaFoto)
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
                            {{-- Menampilkan sumber foto (Kamera/Galeri) beserta peringatan pHash "Mirip Foto Lama" di bawahnya. --}}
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
                                        {{-- Menampilkan hasil Face Recognition DI BAWAH informasi sumber foto (Kamera/Galeri). --}}
                                        <x-status-wajah :status="$p->{'status_wajah_' . $jenis}" :jarak="$p->{'jarak_wajah_' . $jenis}" />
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
                            {{-- Menampilkan lokasi: peta, lalu Lat dan Long; "-" bila lokasi tidak tercatat. --}}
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
                            {{-- Menampilkan Status final dan Keterangan final presensi (satu untuk dua baris, rowspan=2) hanya pada baris pertama. --}}
                            @if($loop->first)
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-caption font-semibold {{ $row['status_kelas'] }}">{{ $row['status_label'] }}</span>
                                </td>
                                <td rowspan="2" class="py-3 px-3 border border-outline-variant/40 text-center">{{ $row['keterangan'] ?: '-' }}</td>
                            @endif
                        </tr>
                    @endforeach
                    @endif
                {{-- Menampilkan tampilan khusus ketika data riwayat presensi tidak tersedia. --}}
                @empty
                    <tr><td colspan="10"><x-empty-state icon="event_busy" title="Tidak ada riwayat presensi" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk tabel Riwayat Presensi (5 data per halaman). --}}
    <x-pagination :paginator="$riwayatData" item-label="riwayat" />
</div>
@endif

{{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Lembur. --}}
@if(in_array($jenisRekap, ['lembur', 'semua'], true))
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-outline-variant/20">
        <h2 class="text-lg font-bold text-on-surface">Rekap Lembur</h2>
        <p class="text-body-md text-on-surface-variant mt-0.5">Menampilkan {{ $namaPeriode }}</p>
    </div>

    {{-- Menampilkan daftar rekap lembur karyawan dalam bentuk tabel. --}}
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
                {{-- Menampilkan tampilan khusus ketika data lembur tidak tersedia. --}}
                @empty
                    <tr><td colspan="9"><x-empty-state icon="schedule" title="Tidak ada data lembur" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk tabel Rekap Lembur (5 data per halaman). --}}
    <x-pagination :paginator="$lemburData" item-label="lembur" />
</div>
@endif

{{-- Mengarahkan pengguna kembali ke halaman rekap presensi. --}}
<div class="flex justify-end mt-4">
    <a href="{{ route('laporan.rekap', array_filter(['bulan' => $bulan, 'tahun' => $tahun])) }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all flex items-center gap-2">
        Kembali
    </a>
</div>
@endsection