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
    /* Memastikan warna latar badge ikut tercetak ke PDF dan halaman berorientasi landscape agar 10 kolom Riwayat Presensi muat. */
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    @page { size: A4 landscape; margin: 10mm; }
    /* Tabel Riwayat Presensi: garis hitam, header polos, sama seperti format tabel yang diminta. */
    table.riwayat { table-layout: auto; }
    table.riwayat th, table.riwayat td { border: 1px solid #000; padding: 5px 4px; vertical-align: middle; text-align: center; }
    table.riwayat th { background: #fff; text-transform: uppercase; font-weight: 700; }
    table.riwayat tbody { page-break-inside: avoid; break-inside: avoid; }
    table.riwayat img { width: 56px; height: 56px; object-fit: cover; border-radius: 4px; display: block; margin: 0 auto; }
    table.riwayat .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-weight: 600; font-size: 10px; }
    table.riwayat .lokasi a { color: #1a1a1a; font-weight: 700; text-decoration: none; }
    /* Tabel Presensi Bulanan & Rekap Lembur: header abu-abu huruf kapital, hanya garis pemisah antarbaris, seperti tampilan halaman Detail Rekap Presensi. */
    h2.judul { font-size: 14px; margin: 22px 0 0; }
    p.periode { margin: 2px 0 0; color: #555; }
    table.web { margin-top: 8px; }
    table.web th, table.web td { border: none; border-bottom: 1px solid #ddd; padding: 6px 6px; text-align: left; vertical-align: middle; }
    table.web th { background: #f0f0f0; text-transform: uppercase; font-size: 10px; font-weight: 700; color: #444; }
    table.web.kalender th, table.web.kalender td { text-align: center; padding: 5px 2px; }
    table.web.kalender th.bulan, table.web.kalender td.bulan { text-align: left; white-space: nowrap; padding-left: 6px; font-weight: 600; }
    table.web td.total { font-weight: 700; color: #0961d9; }
    .legenda { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px; }
    .legenda span { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; font-weight: 600; }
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
        {{-- Menampilkan filter Jenis Rekap yang dipilih pada halaman detail agar isi PDF sesuai dengan filter tsb. --}}
        <strong>Jenis Rekap</strong><span>: {{ ['semua' => 'Semua Rekap', 'presensi' => 'Presensi Bulanan', 'riwayat' => 'Riwayat Presensi', 'lembur' => 'Lembur'][$jenisRekap] ?? 'Semua Rekap' }}</span>
    </div>

    {{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Presensi Bulanan. --}}
    @if(in_array($jenisRekap, ['presensi', 'semua'], true))
    <h2 class="judul">Rekap Presensi Bulanan</h2>
    <p class="periode">Menampilkan {{ $judulPeriode }}</p>
    {{-- Menampilkan daftar rekap presensi harian dalam bentuk tabel cetak, sama seperti tabel Rekap Presensi Bulanan di halaman detail. --}}
    <table class="web kalender">
        <thead>
            <tr>
                <th class="bulan">Bulan</th>
                @for($d = 1; $d <= 31; $d++)
                    <th>{{ $d }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @forelse($bulanData as $blok)
                <tr>
                    <td class="bulan">{{ $blok['label'] }}</td>
                    @foreach($blok['hari'] as $h)
                        <td @if($h['bg'] ?? false) style="background:{{ $h['bg'] }}; color:{{ $h['text'] }}; font-weight:600;" @endif>{{ $h['kode'] }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="32" style="text-align:center;">Tidak ada data</td></tr>
            @endforelse
        </tbody>
    </table>

    {{-- Menampilkan keterangan kode status presensi dengan urutan dan tampilan yang sama seperti halaman detail. --}}
    <p class="periode" style="margin-top: 12px;">Keterangan:</p>
    <div class="legenda">
        @foreach($keteranganKode as $k)
            <span style="background:{{ $k['bg'] }}; color:{{ $k['text'] }};">
                @if($k['kode'])<b>{{ $k['kode'] }}</b>@endif
                {{ $k['label'] }}
            </span>
        @endforeach
    </div>
    @endif

    {{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Riwayat Presensi. --}}
    @if(in_array($jenisRekap, ['riwayat', 'semua'], true))
    <h2 class="judul">Riwayat Presensi</h2>
    <p class="periode">Menampilkan {{ $judulPeriode }}</p>
    {{-- Menampilkan tabel Riwayat Presensi dengan susunan kolom yang SAMA dengan tabel di halaman detail:
         NO | TANGGAL | SHIFT | JENIS | JAM | FOTO | SUMBER FOTO | LOKASI | STATUS | KETERANGAN.
         Presensi biasa tampil dua baris (Presensi Masuk dan Presensi Pulang) dengan No, Tanggal, Shift, Status, dan Keterangan
         digabung; tanggal berstatus Izin/Sakit/Cuti tampil satu baris "Pengajuan" berisi bukti foto dan alasan pengajuan.
         Data sudah diurutkan oleh controller dengan pipeline yang sama seperti tabel web (default terlama -> terbaru), nomor urut
         dihitung dari 1. Tiap tanggal dibungkus tbody sendiri agar barisnya tidak terpotong antar halaman. --}}
    <table class="riwayat">
        <thead>
            <tr>
                <th style="width:32px;">No</th>
                <th>Tanggal</th>
                <th>Shift</th>
                <th>Jenis</th>
                <th>Jam</th>
                <th>Foto</th>
                <th>Verifikasi Foto</th>
                <th>Lokasi</th>
                <th>Status</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        @forelse($riwayatData as $row)
            @php($p = $row['presensi'])
            <tbody>
                @if($row['tipe'] === 'pengajuan')
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td style="white-space:nowrap;">{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                        <td>
                            {{ $row['shift_label'] ?: '-' }}
                            @if($row['shift_jam'])
                                <br><span style="white-space:nowrap;">{{ $row['shift_jam'] }}</span>
                            @endif
                        </td>
                        <td style="font-weight:600;">Pengajuan {{ $row['jenis_pengajuan'] }}</td>
                        <td>-</td>
                        {{-- Menampilkan gambar bukti pengajuan (maksimal 3) atau keterangan bila tidak ada bukti. --}}
                        <td>
                            @if(count($row['bukti']) > 0)
                                <div style="display:flex; flex-wrap:wrap; justify-content:center; gap:4px;">
                                    @foreach($row['bukti'] as $bi => $bukti)
                                        @if($bukti['gambar'])
                                            <img src="{{ route('izin.bukti', [$row['izin'], $bi]) }}" alt="{{ $bukti['nama'] }}" style="margin:0;">
                                        @else
                                            <span>{{ $bukti['nama'] }}</span>
                                        @endif
                                    @endforeach
                                </div>
                            @else
                                Tidak ada bukti
                            @endif
                        </td>
                        <td>-</td>
                        <td>-</td>
                        <td>
                            <span class="badge" style="background:{{ $row['status_bg'] ?? '#eee' }}; color:{{ $row['status_text'] ?? '#333' }};">{{ $row['status_label'] }}</span>
                        </td>
                        <td>{{ $row['keterangan'] ?: '-' }}</td>
                    </tr>
                @else
                @foreach(['masuk', 'pulang'] as $jenis)
                    @php($adaFoto = (bool) $p->{'foto_' . $jenis})
                    @php($sumberFoto = $p->{'sumber_foto_' . $jenis})
                    @php($miripFoto = (bool) $p->{'foto_' . $jenis . '_mirip_sebelumnya'})
                    @php($lat = $p->{'latitude_' . $jenis})
                    @php($lng = $p->{'longitude_' . $jenis})
                    @php($jam = $row['jam_' . $jenis])
                    <tr>
                        {{-- Menampilkan No, Tanggal (d M Y, sama dengan tabel Rekap Lembur), dan Shift (nama + jam shift) hanya pada baris pertama. --}}
                        @if($loop->first)
                            <td rowspan="2">{{ $loop->parent->iteration }}</td>
                            <td rowspan="2" style="white-space:nowrap;">{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                            <td rowspan="2">
                                {{ $row['shift_label'] ?: '-' }}
                                @if($row['shift_jam'])
                                    <br><span style="white-space:nowrap;">{{ $row['shift_jam'] }}</span>
                                @endif
                            </td>
                        @endif
                        <td style="font-weight:600;">Presensi {{ ucfirst($jenis) }}</td>
                        <td style="white-space:nowrap;">{{ $jam?->format('H:i') ?? '-' }}</td>
                        {{-- Menampilkan bukti foto presensi. --}}
                        <td>
                            @if($adaFoto)
                                <img src="{{ route('presensi.foto', [$p, $jenis]) }}" alt="Foto Presensi {{ ucfirst($jenis) }}">
                            @else
                                <span style="color:#999;">-</span>
                            @endif
                        </td>
                        {{-- Menampilkan sumber foto (Kamera/Galeri) beserta peringatan pHash "Mirip Foto Lama". --}}
                        <td>
                            @if($adaFoto)
                                @if($sumberFoto === 'galeri')
                                    <span class="badge" style="background:#fff8e1; color:#ff8f00;">Dari Galeri</span>
                                @elseif($sumberFoto === 'kamera')
                                    <span class="badge" style="background:#e8f5e9; color:#2e7d32;">Dari Kamera</span>
                                @else
                                    -
                                @endif
                                {{-- Menampilkan hasil Face Recognition DI BAWAH informasi sumber foto (Kamera/Galeri). --}}
                                @php($statusWajah = $p->{'status_wajah_' . $jenis})
                                @if($statusWajah)
                                    @php($warnaWajah = \App\Support\FaceRecognition::warnaCetak($statusWajah))
                                    <div style="margin-top:3px;"><span class="badge" style="background:{{ $warnaWajah['bg'] }}; color:{{ $warnaWajah['text'] }};">{{ \App\Support\FaceRecognition::label($statusWajah) }}</span></div>
                                @endif
                                @if($miripFoto)
                                    <div style="margin-top:3px;"><span class="badge" style="background:#ffebee; color:#c62828;">&#9888; Mirip Foto Lama</span></div>
                                @endif
                            @else
                                <span style="color:#999;">-</span>
                            @endif
                        </td>
                        {{-- Menampilkan lokasi berupa Lat dan Long; "-" bila lokasi tidak tercatat. --}}
                        <td class="lokasi">
                            @if($lat && $lng)
                                Lat: {{ $lat }}<br>
                                Long: {{ $lng }}
                            @else
                                -
                            @endif
                        </td>
                        {{-- Menampilkan Status final dan Keterangan final presensi (digabung untuk dua baris) hanya pada baris pertama. --}}
                        @if($loop->first)
                            <td rowspan="2">
                                <span class="badge" style="background:{{ $row['status_bg'] ?? '#eee' }}; color:{{ $row['status_text'] ?? '#333' }};">{{ $row['status_label'] }}</span>
                            </td>
                            <td rowspan="2">{{ $row['keterangan'] ?: '-' }}</td>
                        @endif
                    </tr>
                @endforeach
                @endif
            </tbody>
        {{-- Menampilkan pesan ketika data riwayat presensi tidak tersedia. --}}
        @empty
            <tbody><tr><td colspan="10">Tidak ada riwayat presensi</td></tr></tbody>
        @endforelse
    </table>
    @endif

    {{-- Menampilkan tampilan khusus berdasarkan kondisi jenis rekap yang mencakup Lembur. --}}
    @if(in_array($jenisRekap, ['lembur', 'semua'], true))
    <h2 class="judul">Rekap Lembur</h2>
    <p class="periode">Menampilkan {{ $judulPeriode }}</p>
    {{-- Menampilkan daftar rekap lembur karyawan dalam bentuk tabel cetak, kolomnya disusun sama persis dengan tabel Rekap Lembur di halaman detail:
         No | Tanggal | Shift (nama + jam shift) | Jam Masuk | Jam Pulang | Mulai Lembur | Selesai Lembur | Total Lembur | Alasan Lembur. --}}
    <table class="web">
        <thead>
            <tr>
                <th style="width:28px;">No</th>
                <th>Tanggal</th>
                <th>Shift</th>
                <th>Jam Masuk</th>
                <th>Jam Pulang</th>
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
                    <td style="white-space:nowrap;">{{ $row['tanggal']->translatedFormat('d M Y') }}</td>
                    <td>{{ $row['shift'] ?: '-' }}</td>
                    <td>{{ $row['jam_masuk']?->format('H:i') ?? '-' }}</td>
                    <td>{{ $row['jam_pulang']?->format('H:i') ?? '-' }}</td>
                    <td>{{ $row['mulai_lembur'] ?? '-' }}</td>
                    <td>{{ $row['selesai_lembur'] ?? '-' }}</td>
                    <td class="total">{{ $row['total_jam_lembur'] ?? '-' }}</td>
                    <td>{{ $row['alasan_lembur'] ?: '-' }}</td>
                </tr>
            {{-- Menampilkan pesan ketika data rekap lembur tidak tersedia. --}}
            @empty
                <tr><td colspan="9" style="text-align:center;">Tidak ada data lembur</td></tr>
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