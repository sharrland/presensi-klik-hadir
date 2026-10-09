{{-- Menampilkan halaman cetak/print Rekap Presensi seluruh karyawan. Isi tabel dan filter (pencarian nama/jabatan, bulan, tahun)
     sama persis dengan tabel di halaman Rekap Presensi, hanya tanpa paginasi dan tanpa kolom Aksi.
     Variabel: $rekap (koleksi karyawan beserta jumlah_hadir/terlambat/izin/sakit/cuti/alpha), $judulPeriode, $q. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap Presensi - {{ $judulPeriode }}</title>
<style>
    * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    @page { size: A4 landscape; margin: 10mm; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #1a1a1a; padding: 24px; }
    h1 { font-size: 18px; margin: 0 0 4px; }
    p.sub { margin: 0 0 4px; color: #555; }
    p.kaki { margin: 16px 0 0; color: #555; }
    .header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 12px; }
    .btn-print { padding: 8px 16px; background: #0961d9; color: #fff; border: none; border-radius: 6px; cursor: pointer; }
    .info { display: grid; grid-template-columns: 140px 1fr; row-gap: 4px; margin-bottom: 16px; }
    /* Tabel mengikuti tampilan tabel di halaman Rekap Presensi: header abu-abu huruf kapital, hanya garis pemisah antarbaris. */
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: none; border-bottom: 1px solid #ddd; padding: 7px 6px; text-align: left; vertical-align: middle; }
    th { background: #f0f0f0; text-transform: uppercase; font-size: 10px; font-weight: 700; color: #444; }
    th.tengah, td.tengah { text-align: center; }
    td.angka { text-align: center; font-weight: 700; }
    tr { page-break-inside: avoid; }
    thead { display: table-header-group; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body>
    {{-- Menampilkan judul laporan beserta tombol/aksi untuk mencetak halaman. --}}
    <div class="header">
        <div>
            <h1>Laporan Rekap Presensi</h1>
            <p class="sub no-print">Jendela cetak akan terbuka otomatis. Kalau tidak muncul, klik tombol di kanan.</p>
        </div>
        <button class="btn-print no-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    {{-- Menampilkan filter yang dipakai pada halaman Rekap Presensi (periode dan kata kunci pencarian) agar isi laporan sesuai filter. --}}
    <div class="info">
        <strong>Periode</strong><span>: {{ $judulPeriode }}</span>
        <strong>Pencarian</strong><span>: {{ $q !== '' ? $q : '-' }}</span>
        <strong>Jumlah Karyawan</strong><span>: {{ count($rekap) }}</span>
    </div>

    {{-- Menampilkan daftar rekap presensi seluruh karyawan dalam bentuk tabel cetak. --}}
    <table>
        <thead>
            <tr>
                <th style="width:32px;">No</th>
                <th>Nama Karyawan</th>
                <th>Jabatan</th>
                <th class="tengah">Jumlah Hadir</th>
                <th class="tengah">Jumlah Terlambat</th>
                <th class="tengah">Jumlah Izin</th>
                <th class="tengah">Jumlah Sakit</th>
                <th class="tengah">Jumlah Cuti</th>
                <th class="tengah">Jumlah Tidak Presensi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rekap as $k)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td style="font-weight:600;">{{ $k->user->nama ?? 'Karyawan Dihapus' }}</td>
                    <td>{{ $k->jabatan->nama_jabatan ?? '-' }}</td>
                    <td class="angka" style="color:#2e7d32;">{{ $k->jumlah_hadir }}</td>
                    <td class="angka" style="color:#ef6c00;">{{ $k->jumlah_terlambat }}</td>
                    <td class="angka" style="color:#7b1fa2;">{{ $k->jumlah_izin }}</td>
                    <td class="angka" style="color:#0277bd;">{{ $k->jumlah_sakit }}</td>
                    <td class="angka" style="color:#546e7a;">{{ $k->jumlah_cuti }}</td>
                    <td class="angka" style="color:#c62828;">{{ $k->jumlah_alpha }}</td>
                </tr>
            {{-- Menampilkan pesan ketika data rekap karyawan tidak tersedia. --}}
            @empty
                <tr><td colspan="9" style="text-align:center;">Tidak ada karyawan / data pada periode ini</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="kaki">Dicetak pada {{ now()->translatedFormat('d F Y H:i') }}</p>

    <script>
        // Menampilkan dialog cetak secara otomatis setelah halaman selesai dirender, kecuali bila dimuat di dalam iframe tersembunyi
        // (dipicu dari tombol "Cetak / PDF"), karena dialog Print sudah dipicu oleh halaman induk.
        if (window.self === window.top) {
            window.addEventListener('load', () => setTimeout(() => window.print(), 300));
        }
    </script>
</body>
</html>