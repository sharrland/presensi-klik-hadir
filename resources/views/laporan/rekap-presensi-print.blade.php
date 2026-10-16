{{-- Menampilkan halaman cetak rekap presensi seluruh karyawan untuk admin, dalam format A4 lanskap yang siap dicetak atau disimpan sebagai PDF. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap Presensi - {{ $judulPeriode }}</title>
{{-- Menyediakan gaya khusus halaman cetak: ukuran kertas A4 lanskap, tabel ringkas, dan penyembunyian elemen yang tidak perlu saat dicetak. --}}
<style>
    /* Memastikan warna latar ikut tercetak pada PDF. */
    * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    /* Mengatur ukuran kertas A4 lanskap dengan margin 10 mm. */
    @page { size: A4 landscape; margin: 10mm; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #1a1a1a; padding: 24px; }
    h1 { font-size: 18px; margin: 0 0 4px; }
    p.sub { margin: 0 0 4px; color: #555; }
    p.kaki { margin: 16px 0 0; color: #555; }
    .header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 12px; }
    .btn-print { padding: 8px 16px; background: #0961d9; color: #fff; border: none; border-radius: 6px; cursor: pointer; }
    .info { display: grid; grid-template-columns: 140px 1fr; row-gap: 4px; margin-bottom: 16px; }
    /* Mengatur tampilan tabel rekap: header abu-abu huruf kapital dan hanya garis pemisah antar baris. */
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: none; border-bottom: 1px solid #ddd; padding: 7px 6px; text-align: left; vertical-align: middle; }
    th { background: #f0f0f0; text-transform: uppercase; font-size: 10px; font-weight: 700; color: #444; }
    th.tengah, td.tengah { text-align: center; }
    td.angka { text-align: center; font-weight: 700; }
    /* Mencegah baris tabel terpotong antar halaman dan mengulang header tabel pada setiap halaman. */
    tr { page-break-inside: avoid; }
    thead { display: table-header-group; }
    /* Menyembunyikan elemen berkelas no-print (tombol dan petunjuk) saat dicetak. */
    @media print { .no-print { display: none; } }
</style>
</head>
{{-- Menampilkan isi halaman cetak berupa judul, informasi periode, dan tabel rekap. --}}
<body>
    {{-- Menampilkan judul laporan beserta petunjuk dan tombol cetak yang disembunyikan saat dicetak. --}}
    <div class="header">
        <div>
            <h1>Laporan Rekap Presensi</h1>
            <p class="sub no-print">Jendela cetak akan terbuka otomatis. Kalau tidak muncul, klik tombol di kanan.</p>
        </div>
        <button class="btn-print no-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    {{-- Menampilkan informasi periode, kata kunci pencarian, dan jumlah karyawan pada laporan. --}}
    <div class="info">
        <strong>Periode</strong><span>: {{ $judulPeriode }}</span>
        <strong>Pencarian</strong><span>: {{ $q !== '' ? $q : '-' }}</span>
        <strong>Jumlah Karyawan</strong><span>: {{ count($rekap) }}</span>
    </div>

    {{-- Menampilkan daftar rekap presensi karyawan dalam bentuk tabel tanpa pembagian halaman. --}}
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
            {{-- Menampilkan setiap karyawan sebagai satu baris tabel beserta jumlah hadir, terlambat, izin, sakit, cuti, dan tidak presensi. --}}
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
            {{-- Menampilkan tampilan khusus ketika tidak ada data karyawan pada periode yang dipilih. --}}
            @empty
                <tr><td colspan="9" style="text-align:center;">Tidak ada karyawan / data pada periode ini</td></tr>
            @endforelse
        </tbody>
    </table>

    {{-- Menampilkan waktu pencetakan laporan pada bagian bawah halaman. --}}
    <p class="kaki">Dicetak pada {{ now()->translatedFormat('d F Y H:i') }}</p>

    {{-- Menyediakan skrip untuk membuka dialog cetak secara otomatis. --}}
    <script>
        // Menampilkan dialog cetak secara otomatis setelah halaman selesai dirender, kecuali bila dimuat di dalam iframe tersembunyi karena dialog cetak sudah dipicu oleh halaman induk (tombol Cetak / PDF).
        if (window.self === window.top) {
            window.addEventListener('load', () => setTimeout(() => window.print(), 300));
        }
    </script>
</body>
</html>