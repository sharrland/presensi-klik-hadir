{{-- Menampilkan halaman cetak rekap detail satu karyawan untuk admin, dalam format A4 lanskap yang memuat rekap presensi bulanan, riwayat presensi, dan rekap lembur sesuai jenis rekap yang dipilih. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap Presensi {{ $karyawan->user->nama ?? 'Karyawan' }} - {{ $judulPeriode }}</title>
{{-- Menyediakan gaya khusus halaman cetak untuk tabel kalender, tabel riwayat, tabel lembur, legenda keterangan, dan penyembunyian elemen yang tidak perlu saat dicetak. --}}
<style>
    /* Mengatur dasar tampilan halaman cetak: font, ukuran teks, dan jarak halaman. */
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #1a1a1a; padding: 24px; }
    h1 { font-size: 18px; margin: 0 0 4px; }
    p.sub { margin: 0 0 4px; color: #555; }
    p.keterangan { margin: 16px 0 0; color: #555; font-style: italic; }
    /* Mengatur tampilan dasar tabel, tombol cetak, informasi karyawan, dan tabel keterangan. */
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th, td { border: 1px solid #999; padding: 4px 3px; text-align: center; }
    th { background: #f0f0f0; }
    td.bulan, th.bulan { text-align: left; white-space: nowrap; padding-left: 6px; }
    .header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 12px; }
    .btn-print { padding: 8px 16px; background: #0961d9; color: #fff; border: none; border-radius: 6px; cursor: pointer; }
    .info { display: grid; grid-template-columns: 140px 1fr; row-gap: 4px; margin-bottom: 16px; }
    .ket-table { width: auto; margin-top: 6px; }
    .ket-table td { border: none; text-align: left; padding: 2px 16px 2px 0; }
    /* Memastikan warna latar ikut tercetak pada PDF. */
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    /* Mengatur ukuran kertas A4 lanskap dengan margin 10 mm. */
    @page { size: A4 landscape; margin: 10mm; }
    /* Mengatur tabel Riwayat Presensi: garis hitam, header polos, dan baris tidak terpotong antar halaman. */
    table.riwayat { table-layout: auto; }
    table.riwayat th, table.riwayat td { border: 1px solid #000; padding: 5px 4px; vertical-align: middle; text-align: center; }
    table.riwayat th { background: #fff; text-transform: uppercase; font-weight: 700; }
    table.riwayat tbody { page-break-inside: avoid; break-inside: avoid; }
    table.riwayat img { width: 56px; height: 56px; object-fit: cover; border-radius: 4px; display: block; margin: 0 auto; }
    table.riwayat .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-weight: 600; font-size: 10px; }
    table.riwayat .lokasi a { color: #1a1a1a; font-weight: 700; text-decoration: none; }
    /* Mengatur judul dan keterangan periode pada setiap bagian rekap. */
    h2.judul { font-size: 14px; margin: 22px 0 0; }
    p.periode { margin: 2px 0 0; color: #555; }
    /* Mengatur tabel Presensi Bulanan dan Rekap Lembur: header abu-abu huruf kapital dengan garis pemisah antar baris, serta legenda keterangan kode. */
    table.web { margin-top: 8px; }
    table.web th, table.web td { border: none; border-bottom: 1px solid #ddd; padding: 6px 6px; text-align: left; vertical-align: middle; }
    table.web th { background: #f0f0f0; text-transform: uppercase; font-size: 10px; font-weight: 700; color: #444; }
    table.web.kalender th, table.web.kalender td { text-align: center; padding: 5px 2px; }
    table.web.kalender th.bulan, table.web.kalender td.bulan { text-align: left; white-space: nowrap; padding-left: 6px; font-weight: 600; }
    table.web td.total { font-weight: 700; color: #0961d9; }
    .legenda { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px; }
    .legenda span { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; font-weight: 600; }
    /* Menyembunyikan elemen berkelas no-print (tombol dan petunjuk) saat dicetak. */
    @media print { .no-print { display: none; } }
</style>
</head>
{{-- Menampilkan isi halaman cetak berupa judul, informasi karyawan, dan bagian rekap yang dipilih. --}}
<body>
    {{-- Menampilkan judul laporan beserta petunjuk dan tombol cetak yang disembunyikan saat dicetak. --}}
    <div class="header">
        <div>
            <h1>Laporan Rekap Presensi</h1>
            <p class="sub no-print">Jendela cetak akan terbuka otomatis. Kalau tidak muncul, klik tombol di kanan.</p>
        </div>
        <button class="btn-print no-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    {{-- Menampilkan informasi nama karyawan, jabatan, periode, dan jenis rekap pada laporan. --}}
    <div class="info">
        <strong>Nama Karyawan</strong><span>: {{ $karyawan->user->nama ?? 'Karyawan Dihapus' }}</span>
        <strong>Jabatan</strong><span>: {{ $karyawan->jabatan->nama_jabatan ?? '-' }}</span>
        <strong>Periode</strong><span>: {{ $judulPeriode }}</span>
        <strong>Jenis Rekap</strong><span>: {{ ['semua' => 'Semua Rekap', 'presensi' => 'Presensi Bulanan', 'riwayat' => 'Riwayat Presensi', 'lembur' => 'Lembur'][$jenisRekap] ?? 'Semua Rekap' }}</span>
    </div>

    {{-- Membatasi tampilan rekap presensi bulanan hanya ketika jenis rekap Presensi Bulanan atau Semua dipilih. --}}
    @if(in_array($jenisRekap, ['presensi', 'semua'], true))
    <h2 class="judul">Rekap Presensi Bulanan</h2>
    <p class="periode">Menampilkan {{ $judulPeriode }}</p>
    {{-- Menampilkan rekap presensi bulanan dalam bentuk tabel kalender: satu baris per bulan dan satu kolom per tanggal (1-31). --}}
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
            {{-- Menampilkan setiap bulan sebagai satu baris berisi kode presensi pada setiap tanggal dengan warna sesuai status. --}}
            @forelse($bulanData as $blok)
                <tr>
                    <td class="bulan">{{ $blok['label'] }}</td>
                    @foreach($blok['hari'] as $h)
                        <td @if($h['bg'] ?? false) style="background:{{ $h['bg'] }}; color:{{ $h['text'] }}; font-weight:600;" @endif>{{ $h['kode'] }}</td>
                    @endforeach
                </tr>
            @empty
                {{-- Menampilkan tampilan khusus ketika tidak ada data presensi bulanan. --}}
                <tr><td colspan="32" style="text-align:center;">Tidak ada data</td></tr>
            @endforelse
        </tbody>
    </table>

    {{-- Menampilkan legenda keterangan kode presensi beserta warnanya. --}}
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

    {{-- Membatasi tampilan riwayat presensi hanya ketika jenis rekap Riwayat Presensi atau Semua dipilih. --}}
    @if(in_array($jenisRekap, ['riwayat', 'semua'], true))
    <h2 class="judul">Riwayat Presensi</h2>
    <p class="periode">Menampilkan {{ $judulPeriode }}</p>
    {{-- Menampilkan riwayat presensi dalam bentuk tabel tanpa pembagian halaman. --}}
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
        {{-- Menampilkan setiap data riwayat sebagai satu kelompok baris, atau tampilan kosong ketika tidak ada riwayat. --}}
        @forelse($riwayatData as $row)
            {{-- Mengambil data presensi dari baris riwayat yang sedang ditampilkan. --}}
            @php($p = $row['presensi'])
            <tbody>
                @if($row['tipe'] === 'pengajuan')
                    {{-- Menampilkan baris pengajuan (izin, sakit, atau cuti) beserta nomor, tanggal, shift, bukti, status, dan keterangan. --}}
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
                        <td>
                            {{-- Menampilkan bukti pengajuan berupa gambar atau nama file, atau keterangan ketika tidak ada bukti. --}}
                            @if(count($row['bukti']) > 0)
                                <div style="display:flex; flex-wrap:wrap; justify-content:center; gap:4px;">
                                    @foreach($row['bukti'] as $bi => $bukti)
                                        @if($bukti['gambar'])
                                            <img src="{{ route('izin.bukti', [$row['izin'], $bi, 'v' => $bukti['versi']]) }}" alt="{{ $bukti['nama'] }}" style="margin:0;">
                                        @else
                                            <span>{{ $bukti['nama'] }}</span>
                                        @endif
                                    @endforeach
                                </div>
                            @elseif($row['izin'] && count($row['izin']->buktiDiarsipkan()) > 0)
                                Bukti sudah diarsipkan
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
                {{-- Menampilkan baris presensi masuk dan presensi pulang untuk setiap tanggal yang memiliki data presensi. --}}
                @foreach(['masuk', 'pulang'] as $jenis)
                    {{-- Menentukan data foto, sumber foto, status kemiripan foto, koordinat lokasi, dan jam presensi untuk sisi masuk atau pulang. --}}
                    @php($adaFoto = (bool) $p->{'foto_' . $jenis})
                    @php($sumberFoto = $p->{'sumber_foto_' . $jenis})
                    @php($miripFoto = (bool) $p->{'foto_' . $jenis . '_mirip_sebelumnya'})
                    @php($lat = $p->{'latitude_' . $jenis})
                    @php($lng = $p->{'longitude_' . $jenis})
                    @php($jam = $row['jam_' . $jenis])
                    <tr>
                        @if($loop->first)
                            {{-- Menampilkan nomor, tanggal, dan shift pada baris pertama dengan rowspan agar berlaku untuk presensi masuk dan pulang. --}}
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
                        {{-- Menampilkan foto presensi berupa gambar, atau tanda strip ketika tidak ada foto. --}}
                        <td>
                            @if($adaFoto)
                                <img src="{{ route('presensi.foto', [$p, $jenis]) }}" alt="Foto Presensi {{ ucfirst($jenis) }}">
                            @else
                                <span style="color:#999;">-</span>
                            @endif
                        </td>
                        {{-- Menampilkan informasi verifikasi foto, meliputi sumber foto, status verifikasi wajah, dan peringatan apabila foto mirip foto lama. --}}
                        <td>
                            @if($adaFoto)
                                @if($sumberFoto === 'galeri')
                                    <span class="badge" style="background:#fff8e1; color:#ff8f00;">Dari Galeri</span>
                                @elseif($sumberFoto === 'kamera')
                                    <span class="badge" style="background:#e8f5e9; color:#2e7d32;">Dari Kamera</span>
                                @else
                                    -
                                @endif
                                {{-- Menampilkan status verifikasi wajah beserta warna cetaknya apabila tersedia. --}}
                                @php($statusWajah = $p->{'status_wajah_' . $jenis})
                                @if($statusWajah)
                                    @php($warnaWajah = \App\Support\FaceRecognition::warnaCetak($statusWajah))
                                    <div style="margin-top:3px;"><span class="badge" style="background:{{ $warnaWajah['bg'] }}; color:{{ $warnaWajah['text'] }};">{{ \App\Support\FaceRecognition::label($statusWajah) }}</span></div>
                                @endif
                                {{-- Menampilkan peringatan ketika foto terdeteksi mirip dengan foto presensi sebelumnya. --}}
                                @if($miripFoto)
                                    <div style="margin-top:3px;"><span class="badge" style="background:#ffebee; color:#c62828;">&#9888; Mirip Foto Lama</span></div>
                                @endif
                            @else
                                <span style="color:#999;">-</span>
                            @endif
                        </td>
                        {{-- Menampilkan koordinat lintang dan bujur lokasi presensi apabila data lokasi tersedia. --}}
                        <td class="lokasi">
                            @if($lat && $lng)
                                Lat: {{ $lat }}<br>
                                Long: {{ $lng }}
                            @else
                                -
                            @endif
                        </td>
                        @if($loop->first)
                            {{-- Menampilkan status dan keterangan pada baris pertama dengan rowspan agar berlaku untuk presensi masuk dan pulang. --}}
                            <td rowspan="2">
                                <span class="badge" style="background:{{ $row['status_bg'] ?? '#eee' }}; color:{{ $row['status_text'] ?? '#333' }};">{{ $row['status_label'] }}</span>
                            </td>
                            <td rowspan="2">{!! nl2br(e($row['keterangan'] ?: '-')) !!}</td>
                        @endif
                    </tr>
                @endforeach
                @endif
            </tbody>
        @empty
            {{-- Menampilkan tampilan khusus ketika tidak ada riwayat presensi. --}}
            <tbody><tr><td colspan="10">Tidak ada riwayat presensi</td></tr></tbody>
        @endforelse
    </table>
    @endif

    {{-- Membatasi tampilan rekap lembur hanya ketika jenis rekap Lembur atau Semua dipilih. --}}
    @if(in_array($jenisRekap, ['lembur', 'semua'], true))
    <h2 class="judul">Rekap Lembur</h2>
    <p class="periode">Menampilkan {{ $judulPeriode }}</p>
    {{-- Menampilkan rekap lembur dalam bentuk tabel tanpa pembagian halaman. --}}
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
            {{-- Menampilkan setiap lembur sebagai baris tabel beserta jam masuk, jam pulang, rentang lembur, total lembur, dan alasan. --}}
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
            @empty
                {{-- Menampilkan tampilan khusus ketika tidak ada data lembur. --}}
                <tr><td colspan="9" style="text-align:center;">Tidak ada data lembur</td></tr>
            @endforelse
        </tbody>
    </table>
    @endif

    {{-- Menampilkan waktu pencetakan laporan pada bagian bawah halaman. --}}
    <p class="sub" style="margin-top: 16px;">Dicetak pada {{ now()->translatedFormat('d F Y H:i') }}</p>

    {{-- Menyediakan skrip untuk membuka dialog cetak secara otomatis. --}}
    <script>
        // Menampilkan dialog cetak secara otomatis setelah halaman selesai dirender, kecuali bila dimuat di dalam iframe tersembunyi karena dialog cetak sudah dipicu oleh halaman induk (tombol Cetak / PDF).
        if (window.self === window.top) {
            window.addEventListener('load', () => setTimeout(() => window.print(), 300));
        }
    </script>
</body>
</html>