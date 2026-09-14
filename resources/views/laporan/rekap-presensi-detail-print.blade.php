{{-- Menampilkan halaman cetak/print detail rekap presensi dan lembur per karyawan. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap Presensi {{ $karyawan->user->nama ?? 'Karyawan' }} - {{ $judulPeriode }}</title>
<style>
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #1a1a1a; padding: 24px; }
    h1 { font-size: 18px; margin: 0 0 4px; }
    p.sub { margin: 0 0 4px; color: #555; }
    p.keterangan { margin: 16px 0 0; color: #555; font-style: italic; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th, td { border: 1px solid #999; padding: 4px 3px; text-align: center; }
    th { background: #f0f0f0; }
    td.bulan, th.bulan { text-align: left; white-space: nowrap; padding-left: 6px; }
    .header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 12px; }
    .btn-print { padding: 8px 16px; background: #0961d9; color: #fff; border: none; border-radius: 6px; cursor: pointer; }
    .info { display: grid; grid-template-columns: 140px 1fr; row-gap: 4px; margin-bottom: 16px; }
    .ket-table { width: auto; margin-top: 6px; }
    .ket-table td { border: none; text-align: left; padding: 2px 16px 2px 0; }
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

    {{-- Menampilkan data karyawan beserta informasi jabatan dan periode laporan. --}}
    <div class="info">
        <strong>Nama Karyawan</strong><span>: {{ $karyawan->user->nama ?? 'Karyawan Dihapus' }}</span>
        <strong>Jabatan</strong><span>: {{ $karyawan->jabatan->nama_jabatan ?? '-' }}</span>
        <strong>Periode</strong><span>: {{ $judulPeriode }}</span>
    </div>

    {{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Presensi Bulanan. --}}
    @if(in_array($jenisRekap, ['presensi', 'semua'], true))
    <h2 style="font-size: 13px; margin: 16px 0 0;">Rekap Presensi Bulanan</h2>
    {{-- Menampilkan daftar rekap presensi harian dalam bentuk tabel cetak. --}}
    <table>
        <thead>
            <tr>
                <th class="bulan">Bulan</th>
                @for($d = 1; $d <= 31; $d++)
                    <th>{{ $d }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @foreach($bulanData as $blok)
                <tr>
                    <td class="bulan">{{ $blok['label'] }}</td>
                    @foreach($blok['hari'] as $h)
                        <td @if($h['bg'] ?? false) style="background:{{ $h['bg'] }}; color:{{ $h['text'] }}; font-weight:600;" @endif>{{ $h['kode'] }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    @php
        // Menentukan susunan baris keterangan kode status presensi untuk tampilan cetak.
        $ket = collect($keteranganKode)->keyBy('warna');
        $barisKeterangan = [
            ['TepatWaktu', 'Sakit', 'Alpha'],
            ['Terlambat', 'Izin', 'TidakMasuk'],
            ['Libur', 'Cuti', 'TidakPulang'],
        ];
    @endphp
    {{-- Menampilkan keterangan kode status presensi yang digunakan pada tabel. --}}
    <p class="keterangan">Keterangan:</p>
    <table class="ket-table">
        <tbody>
            @foreach($barisKeterangan as $baris)
                <tr>
                    @foreach($baris as $warna)
                        @php($k = $ket[$warna])
                        <td>
                            <span style="display:inline-block; padding:2px 8px; border-radius:999px; background:{{ $k['bg'] }}; color:{{ $k['text'] }}; font-weight:600;">
                                @if($k['kode']){{ $k['kode'] }} = @endif{{ $k['label'] }}
                            </span>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    {{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Lembur. --}}
    @if(in_array($jenisRekap, ['lembur', 'semua'], true))
    <h2 style="font-size: 13px; margin: 20px 0 0;">Rekap Lembur</h2>
    {{-- Menampilkan daftar rekap lembur karyawan dalam bentuk tabel cetak. --}}
    <table>
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Shift</th>
                <th>Jam Masuk</th>
                <th>Jam Pulang</th>
                <th>Total Jam Kerja</th>
                <th>Mulai Lembur</th>
                <th>Selesai Lembur</th>
                <th>Total Jam Lembur</th>
            </tr>
        </thead>
        <tbody>
            @forelse($lemburData as $row)
                <tr>
                    <td>{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                    <td>{{ $row['shift'] }}</td>
                    <td>{{ $row['jam_masuk']?->format('H:i') ?? '-' }}</td>
                    <td>{{ $row['jam_pulang']?->format('H:i') ?? '-' }}</td>
                    <td>{{ $row['total_jam_kerja'] ?? '-' }}</td>
                    <td>{{ $row['mulai_lembur'] ?? '-' }}</td>
                    <td>{{ $row['selesai_lembur'] ?? '-' }}</td>
                    <td>{{ $row['total_jam_lembur'] ?? '-' }}</td>
                </tr>
            {{-- Menampilkan pesan ketika data rekap lembur tidak tersedia. --}}
            @empty
                <tr><td colspan="8">Tidak ada data lembur</td></tr>
            @endforelse
        </tbody>
    </table>
    @endif

    <p class="sub" style="margin-top: 16px;">Dicetak pada {{ now()->translatedFormat('d F Y H:i') }}</p>

    <script>
        // Menampilkan dialog cetak secara otomatis setelah halaman selesai dirender. Ketika halaman ini dimuat
        // di dalam iframe tersembunyi (dipicu dari tombol "Cetak / PDF"), dialog Print dipicu langsung oleh
        // halaman induk (parent) begitu iframe selesai load, sehingga pemicu otomatis di sini dilewati agar
        // dialog Print tidak muncul dua kali.
        if (window.self === window.top) {
            window.addEventListener('load', () => setTimeout(() => window.print(), 300));
        }
    </script>
</body>
</html>