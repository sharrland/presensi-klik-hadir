{{-- Menampilkan halaman detail pengajuan izin, sakit, cuti, dan lembur beserta status keputusan dan informasi tambahan. --}}
@extends('layouts.app')
@section('title', 'Detail Pengajuan ' . $item->jenis)

@section('content')
{{-- Menampilkan judul halaman beserta navigasi breadcrumb untuk detail pengajuan. --}}
<x-page-header title="Detail Pengajuan {{ $item->jenis }}" subtitle="Rincian data pengajuan yang diajukan"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Pengajuan', 'url' => route('izin.index')], ['label' => 'Detail']]">
    {{-- Membatasi tampilan tombol hapus dan edit hanya untuk pemilik pengajuan yang masih berstatus Menunggu, serta tombol tolak dan setuju hanya untuk pihak yang berhak memutuskan. --}}
    @if($item->status === 'Menunggu' && ($isPemilik || $bisaMemutuskan))
        <x-slot name="action">
            <div class="flex items-center gap-3">
                @if($bisaMemutuskan)
                    {{-- Menampilkan tombol/aksi untuk menolak pengajuan beserta konfirmasi sebelum keputusan disimpan. --}}
                    <form method="POST" action="{{ route('izin.tolak', $item) }}" class="js-confirm-action"
                        data-confirm-title="Tolak pengajuan ini?"
                        data-confirm-text="{{ $item->jenis }}{{ $role === 'admin' ? ' atas nama ' . $item->karyawan->user->nama : '' }} akan ditolak."
                        data-confirm-icon="warning" data-confirm-color="#ba1a1a" data-confirm-button-text="Ya, tolak">
                        @csrf
                        <button type="submit" class="border border-error text-error font-semibold px-6 py-2.5 rounded-lg hover:bg-error-container transition-all flex items-center gap-2">
                            <span class="material-symbols-outlined text-lg">close</span> Tolak
                        </button>
                    </form>
                    {{-- Menampilkan tombol/aksi untuk menyetujui pengajuan beserta konfirmasi, hanya ketika pengajuan belum melewati tanggal pengajuan. --}}
                    @unless($terlewati)
                        <form method="POST" action="{{ route('izin.setujui', $item) }}" class="js-confirm-action"
                            data-confirm-title="Setujui pengajuan ini?"
                            data-confirm-text="{{ $item->jenis }}{{ $role === 'admin' ? ' atas nama ' . $item->karyawan->user->nama : '' }} akan disetujui{{ $item->jenis !== 'Lembur' ? ' dan tercatat di presensi' : '' }}."
                            data-confirm-icon="question" data-confirm-color="#2e7d32" data-confirm-button-text="Ya, setujui">
                            @csrf
                            <button type="submit" class="bg-primary-container text-on-primary-container font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                                <span class="material-symbols-outlined text-lg">check</span> Setuju
                            </button>
                        </form>
                    @endunless
                @endif
                @if($isPemilik)
                {{-- Menampilkan tombol/aksi untuk menghapus pengajuan beserta konfirmasi sebelum data dihapus. --}}
                <form method="POST" action="{{ route('izin.destroy', $item) }}" class="js-confirm-delete"
                    data-confirm-text="Pengajuan {{ $item->jenis }} ini akan dihapus dan tidak dapat dikembalikan.">
                    @csrf @method('DELETE')
                    <button type="submit" class="border border-error text-error font-semibold px-6 py-2.5 rounded-lg hover:bg-error-container transition-all flex items-center gap-2">
                        <span class="material-symbols-outlined text-lg">delete</span> Hapus
                    </button>
                </form>
                {{-- Mengarahkan pengguna ke halaman edit pengajuan melalui tombol Edit. --}}
                <a href="{{ route('izin.edit', $item) }}" class="bg-primary-container text-on-primary-container font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2">
                    <span class="material-symbols-outlined text-lg">edit</span> Edit
                </a>
                @endif
            </div>
        </x-slot>
    @endif
</x-page-header>

{{-- Menampilkan wadah utama yang memuat rincian data pengajuan. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-6 sm:p-8">

    {{-- Menampilkan tampilan khusus ketika jenis pengajuan adalah Lembur. --}}
    @if($item->jenis === 'Lembur')
        {{-- Mengambil rentang jam lembur dari data pengajuan. --}}
        @php $rentang = $item->rentangLembur(); @endphp

        {{-- Menampilkan data karyawan, shift beserta jam kerjanya, dan tanggal lembur. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Karyawan</p>
                <p class="text-body-md font-semibold">{{ $item->karyawan->user->nama ?? 'Karyawan Dihapus' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Shift</p>
                <p class="text-body-md font-semibold">
                    {{ $item->shift->nama_shift ?? '-' }}
                    @if($item->shift)
                        ({{ \Illuminate\Support\Carbon::parse($item->shift->jam_masuk)->format('H:i') }} - {{ \Illuminate\Support\Carbon::parse($item->shift->jam_pulang)->format('H:i') }})
                    @endif
                </p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Tanggal Lembur</p>
                <p class="text-body-md font-semibold">{{ $item->tanggal_mulai->translatedFormat('d M Y') }}</p>
            </div>
        </div>

        {{-- Menampilkan rentang jam lembur, alasan, dan status pengajuan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Rentang Jam Lembur</p>
                {{-- Menampilkan rentang jam lembur dalam WIB, atau keterangan belum ditentukan ketika data belum tersedia. --}}
                <p class="text-body-md font-semibold">{{ $rentang ? $rentang['mulai'] . ' - ' . $rentang['selesai'] . ' WIB' : 'Belum ditentukan' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Alasan</p>
                <p class="text-body-md font-semibold">{{ $item->alasan ?? '-' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Status</p>
                {{-- Menampilkan status pengajuan dalam bentuk badge. --}}
                <x-status-presensi :status="$item->status" />
            </div>
        </div>

        {{-- Menampilkan nama pemutus beserta tanggal dan jam keputusan pada baris ketiga ketika pengajuan sudah diputuskan. --}}
        @if($item->diputuskan_pada)
            <div class="mt-5">
                <p class="text-body-md text-on-surface-variant">Diputuskan oleh {{ $item->pemutus?->nama ?? '-' }} pada {{ $item->diputuskan_pada->format('d/m/Y') }} {{ $item->diputuskan_pada->format('H:i') }} WIB</p>
            </div>
        @endif

    @else
        {{-- Menampilkan tampilan khusus ketika jenis pengajuan adalah Izin, Sakit, atau Cuti. --}}
        {{-- Menampilkan data karyawan, jenis izin beserta durasinya, dan rentang tanggal pengajuan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 pb-6 mb-6 border-b border-outline-variant/20">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Karyawan</p>
                <p class="text-body-md font-semibold">{{ $item->karyawan->user->nama ?? 'Karyawan Dihapus' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Jenis Izin</p>
                <p class="text-body-md font-semibold">{{ $item->jenis }} &middot; {{ $item->durasi === 'Jam' ? 'Beberapa Jam' : 'Sehari Penuh' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">{{ $item->durasi === 'Jam' ? 'Tanggal & Jam Pengajuan' : 'Rentang Tanggal Pengajuan' }}</p>
                {{-- Menampilkan tanggal beserta rentang jam apabila durasi Beberapa Jam, atau rentang tanggal apabila durasi Sehari Penuh. --}}
                @if($item->durasi === 'Jam')
                    @php $rentangJam = $item->rentangJam(); @endphp
                    <p class="text-body-md font-semibold">
                        {{ $item->tanggal_mulai->translatedFormat('d M Y') }}
                        @if($rentangJam)
                            ({{ $rentangJam['mulai'] }} &ndash; {{ $rentangJam['selesai'] }} WIB)
                        @endif
                    </p>
                @else
                    <p class="text-body-md font-semibold">{{ $item->tanggal_mulai->translatedFormat('d M Y') }} &ndash; {{ $item->tanggal_selesai->translatedFormat('d M Y') }}</p>
                @endif
            </div>
        </div>

        {{-- Menampilkan bukti, alasan, dan status pengajuan. --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5">
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Bukti (Foto)</p>
                {{-- Menampilkan daftar bukti (foto) pengajuan beserta pratinjau dan unduhannya dari tampilan parsial daftar bukti. --}}
                @include('izin.partials.daftar-bukti', ['izin' => $item])
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Alasan</p>
                <p class="text-body-md font-semibold">{{ $item->alasan ?? '-' }}</p>
            </div>
            <div>
                <p class="text-caption text-on-surface-variant mb-1">Status</p>
                <x-status-presensi :status="$item->status" />
            </div>
        </div>

        {{-- Menampilkan nama pemutus beserta tanggal dan jam keputusan pada baris ketiga ketika pengajuan sudah diputuskan. --}}
        @if($item->diputuskan_pada)
            <div class="mt-5">
                <p class="text-body-md text-on-surface-variant">Diputuskan oleh {{ $item->pemutus?->nama ?? '-' }} pada {{ $item->diputuskan_pada->format('d/m/Y') }} {{ $item->diputuskan_pada->format('H:i') }} WIB</p>
            </div>
        @endif

        {{-- Menampilkan pesan informasi ketika sebagian tanggal pengajuan bertepatan dengan hari libur yang ditambahkan setelah pengajuan dibuat. --}}
        @if($infoLiburMendadak)
            <div class="mt-6 pt-6 border-t border-outline-variant/20">
                <div class="flex items-start gap-3 bg-tertiary-container/40 text-on-tertiary-container rounded-xl p-4">
                    <span class="material-symbols-outlined text-xl shrink-0">info</span>
                    <div>
                        <p class="text-body-md font-semibold mb-1">Informasi</p>
                        {{-- Menampilkan setiap pesan informasi libur mendadak. --}}
                        @foreach($infoLiburMendadak['pesan'] as $pesan)
                            <p class="text-body-md">{{ $pesan }}</p>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    @endif

    {{-- Menampilkan pesan informasi ketika pengajuan berstatus Menunggu sudah melewati tanggal pengajuan; pihak yang berhak memutuskan hanya dapat menolak, sedangkan pihak lain diberi tahu bahwa pengajuan tidak dapat disetujui. --}}
    @if($terlewati)
        @php $jenisTanggal = $item->jenis === 'Lembur' ? 'lembur' : 'izin'; @endphp
        <div class="mt-6 pt-6 border-t border-outline-variant/20">
            <div class="flex items-start gap-3 bg-tertiary-container/40 text-on-tertiary-container rounded-xl p-4">
                <span class="material-symbols-outlined text-xl shrink-0">info</span>
                <div>
                    <p class="text-body-md font-semibold mb-1">Informasi</p>
                    <p class="text-body-md">{{ $bisaMemutuskan ? 'Tanggal ' . $jenisTanggal . ' telah terlewati. Pengajuan hanya dapat ditolak.' : 'Pengajuan telah melewati tanggal ' . $jenisTanggal . ' dan tidak dapat disetujui.' }}</p>
                </div>
            </div>
        </div>
    @endif

    {{-- Mengarahkan pengguna kembali ke halaman daftar pengajuan melalui tombol Kembali. --}}
    <div class="flex items-center justify-end mt-6 pt-6 border-t border-outline-variant/20">
        <a href="{{ route('izin.index') }}" class="border border-outline-variant text-secondary font-semibold px-6 py-2.5 rounded-lg hover:bg-surface-container-low transition-all">Kembali</a>
    </div>
</div>
@endsection