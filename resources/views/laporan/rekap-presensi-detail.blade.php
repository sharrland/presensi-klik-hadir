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
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase w-14">No</th>
                    <x-sortable-th field="tanggal" label="Tanggal" sort-param="sort_riwayat" dir-param="dir_riwayat" />
                    <x-sortable-th field="shift" label="Shift" sort-param="sort_riwayat" dir-param="dir_riwayat" />
                    <x-sortable-th field="jam_masuk" label="Jam Masuk" sort-param="sort_riwayat" dir-param="dir_riwayat" />
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase">Foto Masuk</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase">Sumber Foto Masuk</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase">Lokasi Masuk</th>
                    <x-sortable-th field="jam_pulang" label="Jam Pulang" sort-param="sort_riwayat" dir-param="dir_riwayat" />
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase">Foto Pulang</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase">Sumber Foto Keluar</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase">Lokasi Keluar</th>
                    <x-sortable-th field="status" label="Status Presensi" sort-param="sort_riwayat" dir-param="dir_riwayat" />
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                @forelse($riwayatData as $row)
                    @php $p = $row['presensi']; @endphp
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-3 px-4 text-on-surface-variant align-top">{{ $riwayatData->firstItem() + $loop->index }}</td>
                        <td class="py-3 px-4 whitespace-nowrap align-top">{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                        <td class="py-3 px-4 align-top">{{ $row['shift_label'] }}</td>
                        <td class="py-3 px-4 align-top">{{ $row['jam_masuk']?->format('H:i') ?? '-' }}</td>
                        {{-- Menampilkan status presensi masuk dengan pola tampilan foto/lokasi yang SAMA
                             seperti halaman Riwayat Presensi > Detail Presensi (peringatan
                             foto mirip, modal pratinjau ukuran penuh, dan peta lokasi tertanam). --}}
                        <td class="py-3 px-4 align-top">
                            @if($p->foto_masuk)
                                <div class="flex flex-wrap items-center gap-1 mb-1.5">
                                    @if($p->foto_masuk_mirip_sebelumnya)
                                        <span class="inline-flex items-center gap-1 text-caption font-semibold text-error bg-error/10 px-2 py-0.5 rounded-full" title="Foto ini terdeteksi mirip dengan salah satu foto presensi sebelumnya milik karyawan ini - periksa manual, ini bukan bukti pasti kecurangan.">
                                            <span class="material-symbols-outlined text-[14px]">warning</span> Mirip Foto Lama
                                        </span>
                                    @endif
                                </div>
                                <div x-data="{ previewFoto: false }">
                                    <button type="button" @click="previewFoto = true" title="Lihat foto ukuran penuh" class="block">
                                        <img src="{{ route('presensi.foto', [$p, 'masuk']) }}" alt="Foto Presensi Masuk" class="w-14 h-14 object-cover rounded-lg border border-outline-variant/30 hover:opacity-90 transition-opacity">
                                    </button>
                                    <div x-show="previewFoto" x-cloak @keydown.escape.window="previewFoto = false" @click.self="previewFoto = false"
                                        class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
                                        <div class="bg-surface-container-lowest rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-auto p-4 relative">
                                            <div class="flex items-center justify-between gap-4 mb-3">
                                                <p class="text-body-md font-semibold">Foto Presensi Masuk - {{ $row['tanggal']->translatedFormat('d M Y') }}</p>
                                                <button type="button" @click="previewFoto = false" title="Tutup"
                                                    class="shrink-0 w-9 h-9 rounded-full bg-surface-container hover:bg-surface-container-high flex items-center justify-center">
                                                    <span class="material-symbols-outlined">close</span>
                                                </button>
                                            </div>
                                            <img src="{{ route('presensi.foto', [$p, 'masuk']) }}" alt="Foto Presensi Masuk" class="w-full h-auto rounded-xl">
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div class="w-14 h-14 rounded-lg bg-surface-container-low flex items-center justify-center text-on-surface-variant/40">
                                    <span class="material-symbols-outlined text-lg">image</span>
                                </div>
                            @endif
                        </td>
                        {{-- Menampilkan sumber foto presensi masuk (Kamera/Galeri) pada kolom tersendiri di kanan foto masuk. --}}
                        <td class="py-3 px-4 align-top">{{ $p->foto_masuk ? $row['sumber_foto_masuk'] : '-' }}</td>
                        {{-- Menampilkan lokasi presensi masuk (Latitude, Longitude) secara terpisah dari foto. --}}
                        <td class="py-3 px-4 align-top">
                            @if($p->latitude_masuk && $p->longitude_masuk)
                                <div class="w-36 h-20 rounded-lg overflow-hidden border border-outline-variant/30">
                                    <iframe src="https://www.google.com/maps?q={{ $p->latitude_masuk }},{{ $p->longitude_masuk }}&z=17&output=embed"
                                        width="100%" height="100%" style="border:0;" loading="lazy"
                                        referrerpolicy="no-referrer-when-downgrade" title="Peta lokasi presensi masuk"></iframe>
                                </div>
                                <p class="text-caption text-on-surface-variant/70 mt-1">Lat: {{ $p->latitude_masuk }}, Long: {{ $p->longitude_masuk }}</p>
                            @else
                                <p class="text-caption text-on-surface-variant/70">Lokasi tidak tercatat</p>
                            @endif
                        </td>
                        <td class="py-3 px-4 align-top">{{ $row['jam_pulang']?->format('H:i') ?? '-' }}</td>
                        {{-- Menampilkan status presensi keluar (pulang) dengan pola yang sama seperti status presensi masuk di atas. --}}
                        <td class="py-3 px-4 align-top">
                            @if($p->foto_pulang)
                                <div class="flex flex-wrap items-center gap-1 mb-1.5">
                                    @if($p->foto_pulang_mirip_sebelumnya)
                                        <span class="inline-flex items-center gap-1 text-caption font-semibold text-error bg-error/10 px-2 py-0.5 rounded-full" title="Foto ini terdeteksi mirip dengan salah satu foto presensi sebelumnya milik karyawan ini - periksa manual, ini bukan bukti pasti kecurangan.">
                                            <span class="material-symbols-outlined text-[14px]">warning</span> Mirip Foto Lama
                                        </span>
                                    @endif
                                </div>
                                <div x-data="{ previewFoto: false }">
                                    <button type="button" @click="previewFoto = true" title="Lihat foto ukuran penuh" class="block">
                                        <img src="{{ route('presensi.foto', [$p, 'pulang']) }}" alt="Foto Presensi Pulang" class="w-14 h-14 object-cover rounded-lg border border-outline-variant/30 hover:opacity-90 transition-opacity">
                                    </button>
                                    <div x-show="previewFoto" x-cloak @keydown.escape.window="previewFoto = false" @click.self="previewFoto = false"
                                        class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
                                        <div class="bg-surface-container-lowest rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-auto p-4 relative">
                                            <div class="flex items-center justify-between gap-4 mb-3">
                                                <p class="text-body-md font-semibold">Foto Presensi Pulang - {{ $row['tanggal']->translatedFormat('d M Y') }}</p>
                                                <button type="button" @click="previewFoto = false" title="Tutup"
                                                    class="shrink-0 w-9 h-9 rounded-full bg-surface-container hover:bg-surface-container-high flex items-center justify-center">
                                                    <span class="material-symbols-outlined">close</span>
                                                </button>
                                            </div>
                                            <img src="{{ route('presensi.foto', [$p, 'pulang']) }}" alt="Foto Presensi Pulang" class="w-full h-auto rounded-xl">
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div class="w-14 h-14 rounded-lg bg-surface-container-low flex items-center justify-center text-on-surface-variant/40">
                                    <span class="material-symbols-outlined text-lg">image</span>
                                </div>
                            @endif
                        </td>
                        {{-- Menampilkan sumber foto presensi keluar (Kamera/Galeri) pada kolom tersendiri di kanan foto pulang. --}}
                        <td class="py-3 px-4 align-top">{{ $p->foto_pulang ? $row['sumber_foto_pulang'] : '-' }}</td>
                        {{-- Menampilkan lokasi presensi keluar (Latitude, Longitude) secara terpisah dari foto. --}}
                        <td class="py-3 px-4 align-top">
                            @if($p->latitude_pulang && $p->longitude_pulang)
                                <div class="w-36 h-20 rounded-lg overflow-hidden border border-outline-variant/30">
                                    <iframe src="https://www.google.com/maps?q={{ $p->latitude_pulang }},{{ $p->longitude_pulang }}&z=17&output=embed"
                                        width="100%" height="100%" style="border:0;" loading="lazy"
                                        referrerpolicy="no-referrer-when-downgrade" title="Peta lokasi presensi pulang"></iframe>
                                </div>
                                <p class="text-caption text-on-surface-variant/70 mt-1">Lat: {{ $p->latitude_pulang }}, Long: {{ $p->longitude_pulang }}</p>
                            @else
                                <p class="text-caption text-on-surface-variant/70">Lokasi tidak tercatat</p>
                            @endif
                        </td>
                        <td class="py-3 px-4 align-top">
                            {{-- Status presensi final dihitung dengan rumus yang sama dengan kalender Rekap Presensi Bulanan (LaporanController::kodeHari()), agar selalu konsisten. --}}
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-caption font-semibold {{ $row['status_kelas'] }}">{{ $row['status_label'] }}</span>
                        </td>
                    </tr>
                {{-- Menampilkan tampilan khusus ketika data riwayat presensi tidak tersedia. --}}
                @empty
                    <tr><td colspan="12"><x-empty-state icon="event_busy" title="Tidak ada riwayat presensi" /></td></tr>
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
                        <td class="py-3 px-4">{{ $row['shift'] }}</td>
                        <td class="py-3 px-4">{{ $row['mulai_lembur'] ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['selesai_lembur'] ?? '-' }}</td>
                        <td class="py-3 px-4 font-semibold text-primary">{{ $row['total_jam_lembur'] ?? '-' }}</td>
                        <td class="py-3 px-4">{{ $row['alasan_lembur'] ?? '-' }}</td>
                    </tr>
                {{-- Menampilkan tampilan khusus ketika data lembur tidak tersedia. --}}
                @empty
                    <tr><td colspan="7"><x-empty-state icon="schedule" title="Tidak ada data lembur" /></td></tr>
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