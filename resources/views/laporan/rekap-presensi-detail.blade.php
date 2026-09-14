{{-- Menampilkan halaman detail rekap presensi dan lembur per karyawan. --}}
@extends('layouts.app')
@section('title', 'Detail Rekap Presensi')

@section('content')
<x-page-header title="Detail Rekap Presensi" subtitle="{{ $karyawan->user->nama ?? 'Karyawan Dihapus' }} - {{ $karyawan->jabatan->nama_jabatan ?? '-' }}"
    :breadcrumb="[['label' => 'Laporan'], ['label' => 'Rekap Presensi', 'url' => route('laporan.rekap')], ['label' => 'Detail']]">
    <x-slot:action>
        {{-- Menampilkan tombol/aksi untuk ekspor data detail rekap ke CSV atau cetak ke PDF. --}}
        <div class="flex gap-2">
            <a href="{{ route('laporan.rekap.detail.export', ['karyawan' => $karyawan->id_karyawan, 'jenis_rekap' => $jenisRekap, 'tahun' => $tahun ?? 'semua', 'bulan' => $bulan ?? 'semua']) }}" class="bg-surface-container-low border border-outline-variant font-semibold px-4 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">download</span> Export CSV
            </a>
            {{-- Tombol Cetak/PDF memuat halaman cetak ke dalam iframe tersembunyi lalu langsung memicu dialog Print
                 bawaan browser, sehingga pengguna tetap berada di halaman ini (tidak pindah ke tab/halaman baru). --}}
            <button type="button" onclick="cetakPdfRekapDetail('{{ route('laporan.rekap.detail.print', ['karyawan' => $karyawan->id_karyawan, 'jenis_rekap' => $jenisRekap, 'tahun' => $tahun ?? 'semua', 'bulan' => $bulan ?? 'semua']) }}')"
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
                    <x-sortable-th field="tanggal" label="Tanggal" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="shift" label="Shift" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="jam_masuk" label="Jam Masuk" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="jam_pulang" label="Jam Pulang" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="total_jam_kerja" label="Total Jam Kerja" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="mulai_lembur" label="Mulai Lembur" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="selesai_lembur" label="Selesai Lembur" sort-param="sort_lembur" dir-param="dir_lembur" />
                    <x-sortable-th field="total_jam_lembur" label="Total Jam Lembur" sort-param="sort_lembur" dir-param="dir_lembur" />
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                @forelse($lemburData as $row)
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-3 px-4">{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                        <td class="py-3 px-4">{{ $row['shift'] }}</td>
                        <td class="py-3 px-4">{{ $row['jam_masuk']?->format('H:i') ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['jam_pulang']?->format('H:i') ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['total_jam_kerja'] ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['mulai_lembur'] ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['selesai_lembur'] ?? '-' }}</td>
                        <td class="py-3 px-4 font-semibold text-primary">{{ $row['total_jam_lembur'] ?? '-' }}</td>
                    </tr>
                {{-- Menampilkan tampilan khusus ketika data lembur tidak tersedia. --}}
                @empty
                    <tr><td colspan="8"><x-empty-state icon="schedule" title="Tidak ada data lembur" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

{{-- Mengarahkan pengguna kembali ke halaman rekap presensi. --}}
<div class="flex justify-end mt-4">
    <a href="{{ route('laporan.rekap', array_filter(['bulan' => $bulan, 'tahun' => $tahun])) }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all flex items-center gap-2">
        Kembali
    </a>
</div>
@endsection