{{-- Menampilkan halaman rekap presensi seluruh karyawan untuk admin, berupa tabel ringkasan per karyawan berdasarkan bulan dan tahun, dengan ekspor Excel dan cetak PDF. --}}
@extends('layouts.app')
@section('title', 'Rekap Presensi')

@section('content')
{{-- Menampilkan judul halaman beserta navigasi breadcrumb dan keterangan periode rekap. --}}
<x-page-header title="Rekap Presensi" subtitle="Ringkasan presensi karyawan - {{ $namaBulan }}."
    :breadcrumb="[['label' => 'Laporan'], ['label' => 'Rekap Presensi']]">
    <x-slot:action>
        <div class="flex gap-2">
            {{-- Mengarahkan pengguna ke unduhan file Excel rekap presensi melalui tombol Ekspor Excel, dengan filter yang sedang dipakai. --}}
            <a href="{{ route('laporan.rekap.export', request()->query()) }}" class="bg-surface-container-low border border-outline-variant font-semibold px-4 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">download</span> Ekspor Excel
            </a>
            {{-- Menampilkan tombol/aksi untuk mencetak rekap presensi sebagai PDF melalui dialog cetak browser. --}}
            <button type="button" onclick="cetakPdfRekap('{{ route('laporan.rekap.print', request()->query()) }}')"
                class="bg-primary-container text-on-primary-container font-semibold px-4 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">print</span> Cetak / PDF
            </button>
        </div>
    </x-slot:action>
</x-page-header>

{{-- Menyediakan bingkai tersembunyi yang memuat halaman cetak rekap presensi untuk proses cetak PDF tanpa berpindah halaman. --}}
<iframe id="cetak-pdf-frame" style="position: fixed; width: 0; height: 0; border: 0; visibility: hidden;" aria-hidden="true"></iframe>
{{-- Menyediakan skrip untuk memuat halaman cetak ke bingkai tersembunyi lalu memicu dialog cetak setelah bingkai selesai dimuat. --}}
<script>
    // Digunakan untuk memuat halaman cetak ke bingkai tersembunyi lalu memicu dialog cetak setelah bingkai selesai dimuat.
    function cetakPdfRekap(url) {
        const frame = document.getElementById('cetak-pdf-frame');
        frame.onload = function () {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        };
        frame.src = url;
    }
</script>

{{-- Menampilkan wadah utama yang memuat filter, tabel rekap, dan navigasi halaman. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    {{-- Menyediakan pencarian berdasarkan nama atau jabatan serta filter berdasarkan bulan dan tahun; form dikirim otomatis saat nilai berubah. --}}
    <div class="p-5 border-b border-outline-variant/20">
        <form method="GET" class="flex flex-col gap-3 md:flex-row md:flex-wrap md:items-end">
            <div class="relative w-full md:w-auto">
                {{-- Menyediakan pencarian berdasarkan nama karyawan atau jabatan. --}}
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px] z-10">search</span>
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama atau jabatan..." onchange="this.form.submit()"
                    class="w-full md:w-auto pl-10 pr-4 py-2 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all">
            </div>
            <div class="flex gap-3 md:contents">
                {{-- Menyediakan filter berdasarkan bulan, dengan pilihan Semua Bulan. --}}
                <select name="bulan" onchange="this.form.submit()" class="flex-1 min-w-0 md:flex-none md:min-w-[160px] px-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
                    <option value="semua" @selected(!$bulan)>Semua Bulan</option>
                    @foreach(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $i => $nama)
                        <option value="{{ $i + 1 }}" @selected($bulan === $i + 1)>{{ $nama }}</option>
                    @endforeach
                </select>
                {{-- Menyediakan filter berdasarkan tahun yang memiliki data presensi, dengan pilihan Semua Tahun. --}}
                <select name="tahun" onchange="this.form.submit()" class="flex-1 min-w-0 md:flex-none md:min-w-[140px] px-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
                    <option value="semua" @selected(!$tahun)>Semua Tahun</option>
                    @foreach($tahunTersedia as $t)
                        <option value="{{ $t }}" @selected($tahun === $t)>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>

    {{-- Menampilkan daftar rekap presensi karyawan dalam bentuk tabel yang dapat digulir secara horizontal pada layar kecil. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase w-12">No</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase">Nama Karyawan</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase">Jabatan</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase text-center">Jumlah Hadir</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase text-center">Jumlah Terlambat</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase text-center">Jumlah Izin</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase text-center">Jumlah Sakit</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase text-center">Jumlah Cuti</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase text-center">Jumlah Tidak Presensi</th>
                    <th class="py-3 px-4 font-label-md text-label-md text-secondary uppercase text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                {{-- Menampilkan setiap karyawan sebagai satu baris tabel, atau tampilan kosong ketika belum ada data. --}}
                @forelse($rekap as $k)
                    {{-- Menampilkan nomor urut, nama, jabatan, serta jumlah hadir, terlambat, izin, sakit, cuti, dan tidak presensi setiap karyawan. --}}
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-3 px-4 text-on-surface-variant">{{ $rekap->firstItem() + $loop->index }}</td>
                        <td class="py-3 px-4 font-medium">{{ $k->user->nama ?? 'Karyawan Dihapus' }}</td>
                        <td class="py-3 px-4">{{ $k->jabatan->nama_jabatan ?? '-' }}</td>
                        <td class="py-3 px-4 text-center font-semibold text-success">{{ $k->jumlah_hadir }}</td>
                        <td class="py-3 px-4 text-center font-semibold text-warning">{{ $k->jumlah_terlambat }}</td>
                        <td class="py-3 px-4 text-center font-semibold text-on-tertiary-container">{{ $k->jumlah_izin }}</td>
                        <td class="py-3 px-4 text-center font-semibold text-on-secondary-container">{{ $k->jumlah_sakit }}</td>
                        <td class="py-3 px-4 text-center font-semibold text-on-surface-variant">{{ $k->jumlah_cuti }}</td>
                        <td class="py-3 px-4 text-center font-semibold text-error">{{ $k->jumlah_alpha }}</td>
                        <td class="py-3 px-4 text-center">
                            {{-- Mengarahkan pengguna ke halaman rekap detail karyawan melalui tombol Lihat Detail, dengan tahun dan bulan yang sedang dipilih. --}}
                            <a href="{{ route('laporan.rekap.detail', ['karyawan' => $k->id_karyawan, 'tahun' => $tahun, 'bulan' => $bulan]) }}"
                                title="Lihat Detail" aria-label="Lihat Detail"
                                class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-outline-variant text-primary hover:bg-primary-container">
                                <span class="material-symbols-outlined text-[18px]">visibility</span>
                            </a>
                        </td>
                    </tr>
                {{-- Menampilkan tampilan khusus ketika tidak ada data karyawan pada periode yang dipilih. --}}
                @empty
                    <tr><td colspan="10"><x-empty-state icon="groups" title="Tidak ada karyawan / data pada bulan ini" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk daftar rekap karyawan. --}}
    <x-pagination :paginator="$rekap" item-label="karyawan" />
</div>
@endsection