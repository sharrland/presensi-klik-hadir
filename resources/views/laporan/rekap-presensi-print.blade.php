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

    {{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Riwayat Presensi. --}}
    @if(in_array($jenisRekap, ['riwayat', 'semua'], true))
    <h2 style="font-size: 13px; margin: 20px 0 0;">Riwayat Presensi</h2>
    {{-- Menampilkan daftar riwayat presensi harian dalam bentuk tabel cetak. Kolom-kolom di bawah ini SENGAJA
         disusun sama persis dengan kolom pada tabel Riwayat Presensi versi web (lihat rekap-presensi-detail.blade.php),
         termasuk kolom Sumber Foto Masuk/Sumber Foto Keluar (Kamera/Galeri) di kanan foto masuk/pulang, serta
         penanda "Mirip Foto Lama" pada foto apabila ada, agar informasi yang terlihat di layar maupun di berkas PDF selalu konsisten. --}}
    {{-- Susunan kolom SAMA dengan tabel Riwayat Presensi versi web: NO | TANGGAL | SHIFT | JENIS | FOTO | SUMBER FOTO | LOKASI | STATUS | KETERANGAN.
         Setiap tanggal tampil dua baris (MASUK dan PULANG); No, Tanggal, dan Shift digabung (rowspan=2). Peringatan "Mirip Foto Lama"
         berada di kolom Sumber Foto. Satu data presensi dibungkus satu <tbody> agar kedua barisnya tidak terpotong di pergantian halaman PDF. --}}
    <table>
        <thead>
            <tr>
                <th>NO</th>
                <th>TANGGAL</th>
                <th>SHIFT</th>
                <th>JENIS</th>
                <th>FOTO</th>
                <th>SUMBER FOTO</th>
                <th>LOKASI</th>
                <th>STATUS</th>
                <th>KETERANGAN</th>
            </tr>
        </thead>
        @forelse($riwayatData as $i => $row)
            @php($p = $row['presensi'])
            <tbody style="page-break-inside:avoid; break-inside:avoid;">
                @foreach(['masuk', 'pulang'] as $jenis)
                    {{-- Variabel bantu per sisi (masuk/pulang), ditulis dengan direktif php satu baris karena file ini sudah memakainya di bagian lain; bentuk blok php berpenutup tidak boleh dicampur di file yang sama. --}}
                    @php($adaFoto = (bool) $p->{'foto_' . $jenis})
                    @php($sumberFoto = $p->{'sumber_foto_' . $jenis})
                    @php($miripFoto = (bool) $p->{'foto_' . $jenis . '_mirip_sebelumnya'})
                    @php($lat = $p->{'latitude_' . $jenis})
                    @php($lng = $p->{'longitude_' . $jenis})
                    @php($jam = $row['jam_' . $jenis])
                    @php($sisi = $row['sisi'][$jenis])
                    <tr>
                        @if($loop->first)
                            <td rowspan="2">{{ $i + 1 }}</td>
                            <td rowspan="2">{{ $row['tanggal']->format('d/m/y') }}</td>
                            <td rowspan="2">{{ $row['shift_label'] }}@if($row['shift_jam'])<br>{{ $row['shift_jam'] }}@endif</td>
                        @endif
                        <td><strong>{{ strtoupper($jenis) }}</strong><br><span style="color:#555;">{{ $jam?->format('H:i') ?? '-' }}</span></td>
                        {{-- Menampilkan foto presensi tanpa penanda; penanda "Mirip Foto Lama" ada di kolom Sumber Foto. --}}
                        <td>
                            @if($adaFoto)
                                <img src="{{ route('presensi.foto', [$p, $jenis]) }}" alt="Foto Presensi" style="width:44px; height:44px; object-fit:cover; border-radius:4px;">
                            @else
                                <span style="color:#999;">-</span>
                            @endif
                        </td>
                        {{-- Menampilkan sumber foto (Kamera/Galeri) beserta peringatan "Mirip Foto Lama" (pHash). --}}
                        <td>
                            @if($adaFoto)
                                @if($sumberFoto === 'galeri')
                                    <span style="display:inline-block; padding:1px 6px; border-radius:999px; font-size:9px; font-weight:600; background:#fff8e1; color:#ff8f00;">Dari Galeri</span>
                                @elseif($sumberFoto === 'kamera')
                                    <span style="display:inline-block; padding:1px 6px; border-radius:999px; font-size:9px; font-weight:600; background:#e8f5e9; color:#2e7d32;">Dari Kamera</span>
                                @else
                                    -
                                @endif
                                @if($miripFoto)
                                    <br><span style="display:inline-block; margin-top:3px; padding:1px 6px; border-radius:999px; font-size:9px; font-weight:600; background:#ffebee; color:#c62828;">&#9888; Mirip Foto Lama</span>
                                @endif
                            @else
                                <span style="color:#999;">-</span>
                            @endif
                        </td>
                        {{-- Menampilkan lokasi: tautan Streetmaps (OpenStreetMap, dapat diklik di berkas PDF) beserta Lat dan Long pada dua baris. --}}
                        <td>
                            @if($lat && $lng)
                                <a href="https://www.openstreetmap.org/?mlat={{ $lat }}&amp;mlon={{ $lng }}#map=17/{{ $lat }}/{{ $lng }}" style="color:#0961d9;">Streetmaps</a><br>
                                Lat: {{ $lat }}<br>
                                Long: {{ $lng }}
                            @else
                                <span style="color:#999;">Lokasi tidak tercatat</span>
                            @endif
                        </td>
                        <td>
                            <span style="display:inline-block; padding:2px 8px; border-radius:999px; font-weight:600; background:{{ $sisi['bg'] }}; color:{{ $sisi['text'] }};">{{ $sisi['label'] }}</span>
                        </td>
                        <td>{{ $sisi['keterangan'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        {{-- Menampilkan pesan ketika data riwayat presensi tidak tersedia. --}}
        @empty
            <tbody><tr><td colspan="9">Tidak ada riwayat presensi</td></tr></tbody>
        @endforelse
    </table>
    @endif

    {{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Lembur. --}}
    @if(in_array($jenisRekap, ['lembur', 'semua'], true))
    <h2 style="font-size: 13px; margin: 20px 0 0;">Rekap Lembur</h2>
    {{-- Menampilkan daftar rekap lembur karyawan dalam bentuk tabel cetak, kolomnya disusun sama persis dengan tabel Rekap Lembur versi web (termasuk kolom Alasan Lembur). --}}
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Tanggal</th>
                <th>Shift</th>
                <th>Mulai Lembur</th>
                <th>Selesai Lembur</th>
                <th>Total Lembur</th>
                <th>Alasan Lembur</th>
            </tr>
        </thead>
        <tbody>
            @forelse($lemburData as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                    <td style="text-align:left;">{{ $row['shift'] }}</td>
                    <td>{{ $row['mulai_lembur'] ?? '-' }}</td>
                    <td>{{ $row['selesai_lembur'] ?? '-' }}</td>
                    <td>{{ $row['total_jam_lembur'] ?? '-' }}</td>
                    <td style="text-align:left;">{{ $row['alasan_lembur'] ?? '-' }}</td>
                </tr>
            {{-- Menampilkan pesan ketika data rekap lembur tidak tersedia. --}}
            @empty
                <tr><td colspan="7">Tidak ada data lembur</td></tr>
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