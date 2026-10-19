{{-- Menampilkan halaman Dashboard Admin yang memuat ringkasan KPI presensi, grafik statistik, distribusi jabatan, daftar karyawan dengan presensi terbaik, dan detail presensi pada periode yang dipilih. --}}
@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
{{-- Memuat pustaka Chart.js yang disajikan lokal untuk menampilkan grafik statistik presensi dan distribusi jabatan. --}}
<script src="{{ asset('assets/vendor/chartjs/chart.umd.min.js') }}"></script>

{{-- Menampilkan judul halaman dashboard beserta filter periode (bulan dan tahun) untuk data yang ditampilkan. --}}
<div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold text-on-surface">Dashboard Admin</h1>
        <p class="text-body-md text-on-surface-variant mt-0.5">Ringkasan presensi karyawan &middot; {{ $namaPeriode }}.</p>
    </div>
    {{-- Menyediakan filter berdasarkan bulan dan tahun yang terkirim otomatis ketika dipilih, sekaligus mempertahankan kata kunci pencarian yang sedang aktif (q dan qtop). --}}
    <form method="GET" class="flex items-center gap-2 shrink-0">
        @if($q !== '')<input type="hidden" name="q" value="{{ $q }}">@endif
        @if($qTop !== '')<input type="hidden" name="qtop" value="{{ $qTop }}">@endif
        <x-searchable-select
            name="bulan"
            :items="collect(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'])->map(fn ($nama, $i) => ['value' => (string) ($i + 1), 'label' => $nama])->prepend(['value' => 'semua', 'label' => 'Semua Bulan'])"
            :selected="$bulan ? (string) $bulan : 'semua'"
            placeholder="Semua Bulan"
            search-placeholder="Cari bulan..."
            auto-submit
            pill
            class="w-44"
        />
        <x-searchable-select
            name="tahun"
            :items="$tahunTersedia->map(fn ($t) => ['value' => (string) $t, 'label' => (string) $t])"
            :selected="(string) $tahun"
            placeholder="Pilih Tahun"
            search-placeholder="Cari tahun..."
            auto-submit
            pill
            class="w-32"
        />
    </form>
</div>

{{-- Menampilkan ringkasan KPI presensi (jumlah karyawan, tepat waktu, terlambat, tidak presensi) dalam bentuk card. --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    @php
        // Menentukan konfigurasi ikon dan warna aksen untuk setiap card KPI pada ringkasan dashboard.
        // Card sengaja tidak diberi warna latar agar tampilan tetap netral, sedangkan ikon bulat kecil di kanan atas memakai warna aksen tipis sebagai pembeda antar card.
        // Baris atas tiap card menampilkan angka total KPI, sedangkan baris bawah menampilkan label beserta persentasenya terhadap total presensi/karyawan pada periode yang sedang ditampilkan.
        $kartuMeta = [
            'jumlah_karyawan' => ['icon' => 'group', 'warna' => 'text-secondary bg-secondary/10'],
            'tepat_waktu' => ['icon' => 'check_circle', 'warna' => 'text-[#2e7d32] bg-[#4caf50]/10'],
            'terlambat' => ['icon' => 'schedule', 'warna' => 'text-[#b26a00] bg-[#ffb300]/15'],
            'tidak_presensi' => ['icon' => 'person_off', 'warna' => 'text-error bg-error/10'],
        ];
    @endphp
    @foreach($kartuMeta as $key => $meta)
        @php $k = $kartu[$key]; @endphp
        <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
            <div class="flex items-start justify-between gap-3">
                <p class="text-3xl font-bold leading-tight text-on-surface">{{ number_format($k['jumlah'], 0, ',', '.') }}</p>
                <span class="material-symbols-outlined w-11 h-11 shrink-0 flex items-center justify-center rounded-full {{ $meta['warna'] }}">{{ $meta['icon'] }}</span>
            </div>
            <p class="text-body-md font-medium text-on-surface-variant -mt-1">{{ $k['label'] }} {{ $k['persen'] }}%</p>
        </div>
    @endforeach
</div>

{{-- Menampilkan grafik statistik presensi per bulan/harian dan grafik distribusi posisi karyawan. --}}
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    {{-- Menampilkan statistik presensi dalam bentuk grafik batang, per tanggal bila filter bulan aktif atau per bulan bila tidak. --}}
    <div class="lg:col-span-2 bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
        <p class="font-semibold mb-3">Statistik Presensi {{ $bulan ? 'Harian' : 'Perbulan' }}</p>
        <p class="text-caption text-on-surface-variant -mt-2 mb-3">Jumlah presensi {{ $bulan ? 'per tanggal' : 'per bulan' }} berdasarkan status presensi &middot; {{ $namaPeriode }}.</p>
        <div class="overflow-x-auto">
            <div id="chartBulanWrap" class="h-64 sm:h-72">
                <canvas id="chartBulan"></canvas>
            </div>
        </div>
    </div>
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-5">
        {{-- Menampilkan distribusi jumlah karyawan aktif per posisi/jabatan dalam bentuk grafik donut yang tidak terikat filter periode. --}}
        <p class="font-semibold mb-3">Distribusi Posisi Karyawan</p>
        <p class="text-caption text-on-surface-variant -mt-2 mb-3">Jumlah karyawan aktif saat ini per posisi/jabatan &middot; tidak terikat filter periode di atas.</p>
        <div class="h-64 sm:h-72">
            <canvas id="chartTahun"></canvas>
        </div>
    </div>
</div>

{{-- Menampilkan bagian karyawan dengan presensi terbaik beserta detail data presensi karyawan. --}}
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden flex flex-col">
        <div class="p-5 border-b border-outline-variant/20">
            {{-- Menampilkan daftar karyawan dengan jumlah presensi tepat waktu terbanyak dalam bentuk tabel. --}}
            <p class="font-semibold">Karyawan dengan Presensi Terbaik</p>
        </div>
        <div class="px-5 py-3 border-b border-outline-variant/20">
            {{-- Menyediakan pencarian berdasarkan nama karyawan pada daftar presensi terbaik sambil mempertahankan filter periode dan pencarian detail yang sedang aktif. --}}
            <form method="GET" class="relative">
                @if($q !== '')<input type="hidden" name="q" value="{{ $q }}">@endif
                <input type="hidden" name="tahun" value="{{ $tahun }}">
                @if($bulan)<input type="hidden" name="bulan" value="{{ $bulan }}">@endif
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">search</span>
                <input type="text" name="qtop" value="{{ $qTop }}" placeholder="Cari nama karyawan..." onchange="this.form.submit()"
                    class="w-full pl-10 pr-4 py-2 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all">
            </form>
        </div>
        <div class="overflow-x-auto flex-1">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                        <th class="py-3 px-5 font-label-md text-label-md text-secondary uppercase w-12">No</th>
                        <th class="py-3 px-5 font-label-md text-label-md text-secondary uppercase">Nama</th>
                        <th class="py-3 px-5 font-label-md text-label-md text-secondary uppercase text-right">Tepat Waktu</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/20">
                    {{-- Menampilkan setiap karyawan beserta peringkat dan jumlah presensi tepat waktu sebagai satu baris tabel. --}}
                    @forelse($topTepatWaktu as $row)
                        <tr class="hover:bg-surface-container-low/30">
                            <td class="py-3 px-5 text-on-surface-variant">{{ $row['peringkat'] }}</td>
                            <td class="py-3 px-5 font-medium">{{ $row['nama'] }}</td>
                            <td class="py-3 px-5 text-right font-semibold text-success">{{ $row['jumlah'] }}</td>
                        </tr>
                    @empty
                        {{-- Menampilkan tampilan khusus ketika belum ada data presensi pada daftar presensi terbaik. --}}
                        <tr><td colspan="3"><x-empty-state icon="how_to_reg" title="Belum ada data presensi" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{-- Menampilkan keterangan dasar perhitungan jumlah presensi tepat waktu, hanya muncul ketika data tersedia. --}}
        @if($topTepatWaktu->isNotEmpty())
            <p class="px-5 py-3 text-caption text-on-surface-variant border-t border-outline-variant/20">
                *) Dihitung dari jumlah presensi berstatus Hadir (tepat waktu) &middot; {{ $namaPeriode }}.
            </p>
        @endif
    </div>

    <div class="lg:col-span-2 bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden flex flex-col">
        <div class="p-5 border-b border-outline-variant/20 flex items-center justify-between gap-3">
            {{-- Menampilkan daftar detail presensi karyawan beserta status kehadiran dalam bentuk tabel, dengan tautan menuju halaman Riwayat Presensi. --}}
            <p class="font-semibold">Detail Presensi &middot; {{ $namaPeriode }}</p>
            <a href="{{ route('presensi.riwayat') }}" class="text-primary font-semibold text-caption hover:underline shrink-0">Lihat Selengkapnya</a>
        </div>
        <div class="px-5 py-3 border-b border-outline-variant/20">
            {{-- Menyediakan pencarian berdasarkan nama karyawan pada daftar detail presensi sambil mempertahankan filter periode dan pencarian presensi terbaik yang sedang aktif. --}}
            <form method="GET" class="relative max-w-sm">
                @if($qTop !== '')<input type="hidden" name="qtop" value="{{ $qTop }}">@endif
                <input type="hidden" name="tahun" value="{{ $tahun }}">
                @if($bulan)<input type="hidden" name="bulan" value="{{ $bulan }}">@endif
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">search</span>
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama karyawan..." onchange="this.form.submit()"
                    class="w-full pl-10 pr-4 py-2 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all">
            </form>
        </div>
        <div class="overflow-x-auto flex-1">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                        <th class="py-3 px-5 font-label-md text-label-md text-secondary uppercase w-12">No</th>
                        {{-- Menyediakan kolom yang dapat diurutkan berdasarkan tanggal, nama karyawan, jam masuk, jam pulang, dan status. --}}
                        <x-sortable-th field="tanggal" label="Tanggal" />
                        <x-sortable-th field="nama" label="Nama karyawan" />
                        <x-sortable-th field="jam_masuk" label="Jam Masuk" />
                        <x-sortable-th field="jam_pulang" label="Jam Pulang" />
                        <x-sortable-th field="status" label="Status" />
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/20">
                    {{-- Menampilkan setiap data presensi sebagai satu baris tabel dengan nomor urut yang mengikuti halaman paginasi. --}}
                    @forelse($detail as $p)
                        @php
                            // Menentukan status masuk awal dengan membandingkan jam masuk aktual terhadap jam masuk shift yang berlaku pada baris presensi ini (snapshot shift presensi, bukan shift karyawan saat ini),
                            // agar tetap akurat meskipun shift karyawan sudah berubah setelah tanggal presensi tersebut.
                            $jamMasukShift = $p->shift->jam_masuk ?? null;
                            $jamPulangShift = $p->shift->jam_pulang ?? null;
                            $masukAwal = $p->jam_masuk && $jamMasukShift
                                && $p->jam_masuk->format('H:i:s') < \Illuminate\Support\Carbon::parse($jamMasukShift)->format('H:i:s');
                            // Menentukan status pulang awal dari nilai pulang_awal yang dihitung di DashboardController, yaitu pulang lebih awal dari jam pulang shift atau dari jam selesai lembur yang sudah disetujui.
                            $pulangAwal = (bool) ($p->pulang_awal ?? false);
                        @endphp
                        <tr class="hover:bg-surface-container-low/30">
                            <td class="py-3 px-5 text-on-surface-variant">{{ $detail->firstItem() + $loop->index }}</td>
                            <td class="py-3 px-5">{{ $p->tanggal->translatedFormat('d M Y') }}</td>
                            <td class="py-3 px-5 font-medium">{{ $p->karyawan->user->nama ?? 'Karyawan Dihapus' }}</td>
                            <td class="py-3 px-5">
                                {{-- Menampilkan jam masuk beserta penanda (Awal) ketika jam masuk lebih awal dari jam masuk shift. --}}
                                {{ $p->jam_masuk?->format('H:i') ?? '-' }}
                                @if($masukAwal)
                                    <span class="ml-1 text-caption text-orange-600 font-semibold">(Awal)</span>
                                @endif
                            </td>
                            <td class="py-3 px-5">
                                {{-- Menampilkan jam pulang beserta penanda (Awal) ketika pulang lebih awal dari jadwal. --}}
                                {{ $p->jam_pulang?->format('H:i') ?? '-' }}
                                @if($pulangAwal)
                                    <span class="ml-1 text-caption text-orange-600 font-semibold">(Awal)</span>
                                @endif
                            </td>
                            <td class="py-3 px-5">
                                {{-- Menampilkan badge status presensi utama; disembunyikan untuk baris Sebagian Hari yang tanggal presensinya belum tiba (lihat DashboardController::hitungStatusTampilanDetail()). --}}
                                @if($p->status_tampilan)
                                    <x-status-presensi :status="$p->status_tampilan" />
                                @endif
                                {{-- Menampilkan badge status Sebagian Hari berdampingan dengan badge status utama apabila tersedia. --}}
                                @if($p->status_sebagian_hari ?? null)
                                    <div class="mt-1"><x-status-presensi :status="$p->status_sebagian_hari" /></div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        {{-- Menampilkan tampilan khusus ketika belum ada presensi yang tercatat pada periode ini. --}}
                        <tr><td colspan="6"><x-empty-state icon="event_busy" title="Belum ada presensi tercatat" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{-- Menampilkan navigasi halaman untuk daftar detail presensi. --}}
        <x-pagination :paginator="$detail" item-label="entries" />
    </div>
</div>

<script>
// Digunakan untuk menyiapkan grafik statistik presensi dan grafik distribusi jabatan setelah halaman selesai dimuat.
document.addEventListener('DOMContentLoaded', () => {
    // Mengambil data statistik presensi per periode dari $grafikBulan yang dikirim controller.
    const bulan = @json($grafikBulan);

    // Menentukan lebar minimum kontainer grafik batang berdasarkan jumlah periode yang ditampilkan agar persebaran data tetap jelas dan tidak berdesakan pada layar mobile; kontainer akan bergulir horizontal apabila lebar ini melebihi lebar layar.
    const chartBulanWrap = document.getElementById('chartBulanWrap');
    if (chartBulanWrap) {
        const lebarMinimumPerBatang = 46;
        chartBulanWrap.style.minWidth = Math.max(bulan.length * lebarMinimumPerBatang, 320) + 'px';
    }

    // Menampilkan grafik batang statistik presensi (Hadir, Terlambat, Izin, Sakit, Tidak Presensi) yang disusun bertumpuk (stack) per periode.
    new Chart(document.getElementById('chartBulan'), {
        type: 'bar',
        data: {
            labels: bulan.map(r => r.label),
            datasets: [
                { label: 'Hadir', data: bulan.map(r => r.Hadir), backgroundColor: '#4caf50', stack: 's' },
                { label: 'Terlambat', data: bulan.map(r => r.Terlambat), backgroundColor: '#ffb300', stack: 's' },
                { label: 'Izin', data: bulan.map(r => r.Izin), backgroundColor: '#ab47bc', stack: 's' },
                { label: 'Sakit', data: bulan.map(r => r.Sakit), backgroundColor: '#64b5f6', stack: 's' },
                { label: 'Tidak Presensi', data: bulan.map(r => r.Alpha), backgroundColor: '#e53935', stack: 's' },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10 } } },
            scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } },
        },
    });

    // Mengambil data jumlah karyawan per jabatan saat ini dari $distribusiJabatan untuk grafik donut; label dan warna dibuat dinamis karena jumlah jabatan dapat berubah sesuai Master Data Jabatan yang diinput admin.
    const jabatanData = @json($distribusiJabatan);
    const jabatanLabels = Object.keys(jabatanData);
    const jabatanValues = Object.values(jabatanData);
    const paletJabatan = ['#0961d9', '#4caf50', '#ffb300', '#ab47bc', '#e53935', '#00897b', '#8d6e63', '#5c6bc0', '#26a69a', '#ec407a'];

    // Menampilkan grafik donut distribusi jumlah karyawan per jabatan dengan palet warna yang dipetakan secara berurutan ke tiap label.
    new Chart(document.getElementById('chartTahun'), {
        type: 'doughnut',
        data: {
            labels: jabatanLabels,
            datasets: [{
                data: jabatanValues,
                backgroundColor: jabatanLabels.map((_, i) => paletJabatan[i % paletJabatan.length]),
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10 } } },
        },
    });
});
</script>
@endsection