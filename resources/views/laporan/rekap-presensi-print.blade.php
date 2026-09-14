{{-- Menampilkan halaman cetak/print rekap presensi seluruh karyawan. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap Presensi - {{ $namaBulan }}</title>
<style>
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #1a1a1a; padding: 24px; }
    h1 { font-size: 18px; margin: 0 0 4px; }
    p.sub { margin: 0 0 4px; color: #555; }
    table { width: 100%; border-collapse: collapse; margin-top: 16px; }
    th, td { border: 1px solid #999; padding: 6px 8px; text-align: left; }
    th { background: #f0f0f0; }
    td.center, th.center { text-align: center; }
    .header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 4px; }
    .btn-print { padding: 8px 16px; background: #0961d9; color: #fff; border: none; border-radius: 6px; cursor: pointer; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body>
    {{-- Menampilkan judul laporan beserta tombol/aksi untuk mencetak halaman. --}}
    <div class="header">
        <div>
            <h1>Pratinjau Laporan &mdash; Rekap Presensi Karyawan</h1>
            <p class="sub">Periode: {{ $namaBulan }}</p>
            <p class="sub no-print">Jendela cetak akan terbuka otomatis. Kalau tidak muncul, klik tombol di kanan.</p>
        </div>
        <button class="btn-print no-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    {{-- Menampilkan daftar rekap presensi karyawan dalam bentuk tabel cetak. --}}
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Karyawan</th>
                <th>Jabatan</th>
                <th class="center">Jumlah Hadir</th>
                <th class="center">Jumlah Terlambat</th>
                <th class="center">Jumlah Izin</th>
                <th class="center">Jumlah Sakit</th>
                <th class="center">Jumlah Cuti</th>
                <th class="center">Jumlah Tidak Presensi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($karyawan as $k)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $k->user->nama ?? 'Karyawan Dihapus' }}</td>
                    <td>{{ $k->jabatan->nama_jabatan ?? '-' }}</td>
                    <td class="center">{{ $k->jumlah_hadir }}</td>
                    <td class="center">{{ $k->jumlah_terlambat }}</td>
                    <td class="center">{{ $k->jumlah_izin }}</td>
                    <td class="center">{{ $k->jumlah_sakit }}</td>
                    <td class="center">{{ $k->jumlah_cuti }}</td>
                    <td class="center">{{ $k->jumlah_alpha }}</td>
                </tr>
            {{-- Menampilkan pesan ketika data rekap presensi tidak tersedia. --}}
            @empty
                <tr><td colspan="9">Tidak ada data</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="sub" style="margin-top: 24px;">Dicetak pada {{ now()->translatedFormat('d F Y H:i') }}</p>

    <script>
        // Menampilkan dialog cetak secara otomatis setelah halaman selesai dirender, agar admin tidak perlu
        // mengklik tombol cetak secara manual. Ketika halaman ini dimuat di dalam iframe tersembunyi (dipicu
        // dari tombol "Cetak / PDF"), dialog Print dipicu langsung oleh halaman induk (parent) begitu iframe
        // selesai load, sehingga pemicu otomatis di sini dilewati agar dialog Print tidak muncul dua kali.
        if (window.self === window.top) {
            window.addEventListener('load', () => setTimeout(() => window.print(), 300));
        }
    </script>
</body>
</html>