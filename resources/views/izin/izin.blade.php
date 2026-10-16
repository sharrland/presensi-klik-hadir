{{-- Menampilkan halaman daftar pengajuan izin, sakit, cuti, dan lembur untuk admin dan karyawan, lengkap dengan pencarian, filter, tabel, aksi keputusan, dan navigasi halaman. --}}
@extends('layouts.app')
@section('title', 'Pengajuan')

@section('content')
{{-- Menampilkan judul halaman beserta navigasi breadcrumb dan keterangan yang disesuaikan dengan role pengguna. --}}
<x-page-header title="Pengajuan" subtitle="{{ $role === 'admin' ? 'Kelola pengajuan izin/sakit/cuti karyawan dan ajukan lembur' : 'Ajukan izin/sakit/cuti Anda dan tanggapi ajuan lembur dari admin' }}"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Pengajuan']]">
    <x-slot:action>
        {{-- Membatasi tampilan tombol pengajuan berdasarkan role: karyawan melihat tombol Ajukan Izin, sedangkan admin melihat tombol Ajukan Lembur. --}}
        @if($role === 'karyawan')
            {{-- Mengarahkan pengguna ke halaman form pengajuan izin, sakit, atau cuti melalui tombol Ajukan Izin. --}}
            <a href="{{ route('izin.create') }}" class="bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
                <span class="material-symbols-outlined text-lg">add</span> Ajukan Izin
            </a>
        @else
            {{-- Mengarahkan pengguna ke halaman form pengajuan lembur melalui tombol Ajukan Lembur. --}}
            <a href="{{ route('izin.lembur.create') }}" class="bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
                <span class="material-symbols-outlined text-lg">add</span> Ajukan Lembur
            </a>
        @endif
    </x-slot:action>
</x-page-header>

{{-- Menampilkan wadah utama yang memuat pencarian, filter, tabel pengajuan, dan navigasi halaman. --}}
<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    {{-- Menyediakan pencarian berdasarkan data pengajuan serta filter berdasarkan jenis dan status; form dikirim otomatis saat nilai berubah. --}}
    <form method="GET" class="p-5 border-b border-outline-variant/20 flex flex-row flex-wrap gap-3">
        {{-- Menyediakan kolom pencarian pengajuan (jenis, status, alasan, nama karyawan, bulan, tahun, dan tanggal). --}}
        <div class="relative flex-1 min-w-[150px] md:min-w-[200px] md:max-w-md">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">search</span>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari pengajuan..."
                onchange="this.form.submit()"
                class="w-full pl-10 pr-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all">
        </div>
        {{-- Menyediakan filter berdasarkan jenis pengajuan (Izin, Sakit, Cuti, Lembur) yang hanya ditampilkan pada layar desktop. --}}
        <select name="jenis" onchange="this.form.submit()" class="hidden md:block min-w-[140px] px-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
            <option value="">Semua Jenis</option>
            @foreach(['Izin', 'Sakit', 'Cuti', 'Lembur'] as $j)
                <option value="{{ $j }}" @selected(request('jenis') === $j)>{{ $j }}</option>
            @endforeach
        </select>
        {{-- Menyediakan filter berdasarkan status pengajuan (Menunggu, Disetujui, Ditolak). --}}
        <div class="relative shrink-0">
            <select name="status" onchange="this.form.submit()" class="appearance-none bg-none w-auto pl-4 pr-9 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
                <option value="">Status</option>
                @foreach(['Menunggu', 'Disetujui', 'Ditolak'] as $s)
                    <option value="{{ $s }}" @selected(request('status') === $s)>{{ $s }}</option>
                @endforeach
            </select>
            <span class="material-symbols-outlined text-[18px] text-on-surface-variant/50 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none">expand_more</span>
        </div>
    </form>

    {{-- Menampilkan daftar pengajuan dalam bentuk tabel yang dapat digulir secara horizontal pada layar kecil. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    {{-- Menampilkan judul kolom tabel; kolom Nama hanya tersedia untuk admin dan setiap kolom dapat diurutkan. --}}
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase w-16">No</th>
                    {{-- Membatasi tampilan kolom Nama karyawan hanya untuk admin. --}}
                    @if($role === 'admin')<x-sortable-th field="karyawan" label="Nama" />@endif
                    <x-sortable-th field="jenis" label="Jenis" />
                    <x-sortable-th field="tanggal_mulai" label="Tanggal" />
                    <x-sortable-th field="status" label="Status" />
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                {{-- Menampilkan setiap pengajuan sebagai satu baris tabel, atau tampilan kosong ketika belum ada data. --}}
                @forelse($izin as $item)
                    {{-- Menentukan data tampilan setiap baris berdasarkan jenis, durasi, status, dan role pengguna. --}}
                    @php
                        // Mengambil rentang jam lembur dari data pengajuan jika jenisnya Lembur.
                        $rentang = $item->jenis === 'Lembur' ? $item->rentangLembur() : null;
                        // Mengambil rentang jam izin atau sakit jika durasinya berupa Jam.
                        $rentangJam = $item->durasi === 'Jam' ? $item->rentangJam() : null;
                        // Menentukan hak keputusan berdasarkan kondisi: admin memutuskan izin, sakit, dan cuti milik karyawan, sedangkan karyawan memutuskan lembur dari admin.
                        $bisaMemutuskan = $item->status === 'Menunggu'
                            && (($role === 'admin' && $item->jenis !== 'Lembur') || ($role === 'karyawan' && $item->jenis === 'Lembur'));
                        // Menentukan apakah lembur berstatus Menunggu sudah melewati batas waktu persetujuan 24 jam dari tanggal kejadian.
                        $lemburKedaluwarsa = $item->jenis === 'Lembur' && $item->status === 'Menunggu' && $item->lemburKedaluwarsaUntukDisetujui();
                        // Menentukan tombol Tolak selalu tersedia bagi pemutus, sedangkan tombol Setujui disembunyikan pada lembur yang sudah kedaluwarsa karena akan ditolak oleh backend.
                        $bisaTolak = $bisaMemutuskan;
                        $bisaSetujui = $bisaMemutuskan && ! $lemburKedaluwarsa;
                    @endphp
                    {{-- Menampilkan satu baris data pengajuan beserta nomor urut sesuai halaman. --}}
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-4 px-5 text-on-surface-variant">{{ $izin->firstItem() + $loop->index }}</td>
                        @if($role === 'admin')<td class="py-4 px-5 font-medium">{{ $item->karyawan->user->nama }}</td>@endif
                        <td class="py-4 px-5">{{ $item->jenis }}</td>
                        {{-- Menampilkan tanggal pengajuan dengan tampilan berbeda berdasarkan jenis: lembur menampilkan satu tanggal beserta rentang jam dan shift, sedangkan izin, sakit, dan cuti menampilkan rentang tanggal. --}}
                        <td class="py-4 px-5">
                            @if($item->jenis === 'Lembur')
                                {{ $item->tanggal_mulai->translatedFormat('d M Y') }}
                                @if($rentang)
                                    {{-- Menampilkan rentang jam lembur beserta nama shift, atau pesan bahwa rentang jam belum ditentukan ketika data belum tersedia. --}}
                                    <p class="text-caption text-tertiary mt-0.5">{{ $rentang['mulai'] }} - {{ $rentang['selesai'] }} WIB @if($item->shift)&middot; {{ $item->shift->nama_shift }}@endif</p>
                                @else
                                    <p class="text-caption text-on-surface-variant/60 mt-0.5 italic">Rentang jam belum ditentukan</p>
                                @endif
                            @else
                                {{ $item->tanggal_mulai->translatedFormat('d M Y') }} - {{ $item->tanggal_selesai->translatedFormat('d M Y') }}
                                {{-- Menampilkan rentang jam izin atau sakit ketika durasi pengajuan adalah Beberapa Jam. --}}
                                @if($rentangJam)
                                    <p class="text-caption text-tertiary mt-0.5">{{ $rentangJam['mulai'] }} - {{ $rentangJam['selesai'] }} WIB &middot; Beberapa Jam</p>
                                @endif
                            @endif
                        </td>
                        {{-- Menampilkan status pengajuan dalam bentuk badge. --}}
                        <td class="py-4 px-5"><x-status-presensi :status="$item->status" /></td>
                        {{-- Menampilkan tombol/aksi untuk melihat detail serta menyetujui atau menolak pengajuan sesuai hak keputusan. --}}
                        <td class="py-4 px-5">
                            <div class="flex items-center justify-center gap-2">
                                {{-- Mengarahkan pengguna ke halaman detail pengajuan melalui tombol Lihat Detail. --}}
                                <a href="{{ route('izin.show', $item) }}" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary hover:bg-surface-container-low" title="Lihat Detail">
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </a>
                                {{-- Menampilkan tombol/aksi untuk menyetujui pengajuan beserta konfirmasi, hanya ketika pengguna berhak dan pengajuan belum kedaluwarsa. --}}
                                @if($bisaSetujui)
                                    <form method="POST" action="{{ route('izin.setujui', $item) }}" class="js-confirm-action"
                                        data-confirm-title="Setujui pengajuan ini?"
                                        data-confirm-text="{{ $item->jenis }}{{ $role === 'admin' ? ' atas nama ' . $item->karyawan->user->nama : '' }} akan disetujui{{ $item->jenis !== 'Lembur' ? ' dan tercatat di presensi' : '' }}."
                                        data-confirm-icon="question" data-confirm-color="#2e7d32" data-confirm-button-text="Ya, setujui">
                                        @csrf
                                        <button type="submit" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-success hover:bg-success-container" title="Setujui">
                                            <span class="material-symbols-outlined text-[18px]">check</span>
                                        </button>
                                    </form>
                                @elseif($lemburKedaluwarsa)
                                    {{-- Menampilkan ikon jam sebagai penanda ketika lembur sudah melewati 24 jam dari tanggal kejadian sehingga tidak dapat disetujui. --}}
                                    <span class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant/50 text-on-surface-variant/40" title="Sudah melewati 24 jam dari tanggal kejadian, tidak bisa disetujui">
                                        <span class="material-symbols-outlined text-[18px]">schedule</span>
                                    </span>
                                @endif
                                {{-- Menampilkan tombol/aksi untuk menolak pengajuan beserta konfirmasi, hanya ketika pengguna berhak memutuskan. --}}
                                @if($bisaTolak)
                                    <form method="POST" action="{{ route('izin.tolak', $item) }}" class="js-confirm-action"
                                        data-confirm-title="Tolak pengajuan ini?"
                                        data-confirm-text="{{ $item->jenis }}{{ $role === 'admin' ? ' atas nama ' . $item->karyawan->user->nama : '' }} akan ditolak."
                                        data-confirm-icon="warning" data-confirm-color="#ba1a1a" data-confirm-button-text="Ya, tolak">
                                        @csrf
                                        <button type="submit" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-error hover:bg-error-container" title="Tolak">
                                            <span class="material-symbols-outlined text-[18px]">close</span>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    {{-- Menampilkan tampilan khusus ketika data pengajuan belum tersedia. --}}
                    <tr><td colspan="{{ $role === 'admin' ? 6 : 5 }}"><x-empty-state icon="event_note" title="Belum ada pengajuan izin" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk daftar pengajuan. --}}
    <x-pagination :paginator="$izin" item-label="pengajuan" />
</div>
@endsection