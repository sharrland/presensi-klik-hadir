{{-- Menampilkan halaman daftar pengajuan izin/sakit/cuti/lembur untuk admin dan karyawan. --}}
@extends('layouts.app')
@section('title', 'Pengajuan')

@section('content')
{{-- Menampilkan judul halaman beserta tombol aksi sesuai role pengguna. --}}
<x-page-header title="Pengajuan" subtitle="{{ $role === 'admin' ? 'Kelola pengajuan izin/sakit/cuti karyawan dan ajukan lembur' : 'Ajukan izin/sakit/cuti Anda dan tanggapi ajuan lembur dari admin' }}"
    :breadcrumb="[['label' => 'Presensi'], ['label' => 'Pengajuan']]">
    <x-slot:action>
        {{-- Mengarahkan pengguna ke halaman pengajuan izin atau lembur berdasarkan role. --}}
        @if($role === 'karyawan')
            <a href="{{ route('izin.create') }}" class="bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
                <span class="material-symbols-outlined text-lg">add</span> Ajukan Izin
            </a>
        @else
            <a href="{{ route('izin.lembur.create') }}" class="bg-primary-container text-on-primary-container font-semibold px-5 py-2.5 rounded-lg hover:shadow-md transition-all flex items-center gap-2 w-fit">
                <span class="material-symbols-outlined text-lg">add</span> Ajukan Lembur
            </a>
        @endif
    </x-slot:action>
</x-page-header>

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
    {{-- Menyediakan pencarian berdasarkan data pengajuan serta filter berdasarkan jenis dan status. --}}
    <form method="GET" class="p-5 border-b border-outline-variant/20 flex flex-row flex-wrap gap-3">
        <div class="relative flex-1 min-w-[150px] md:min-w-[200px] md:max-w-md">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant/50 text-[20px]">search</span>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari pengajuan..."
                onchange="this.form.submit()"
                class="w-full pl-10 pr-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus transition-all">
        </div>
        {{-- Menampilkan filter jenis pengajuan untuk admin maupun karyawan di layar desktop, di samping kiri filter Status. --}}
        <select name="jenis" onchange="this.form.submit()" class="hidden md:block min-w-[140px] px-4 py-2.5 rounded-full border border-outline-variant bg-surface-container-lowest text-body-md">
            <option value="">Semua Jenis</option>
            @foreach(['Izin', 'Sakit', 'Cuti', 'Lembur'] as $j)
                <option value="{{ $j }}" @selected(request('jenis') === $j)>{{ $j }}</option>
            @endforeach
        </select>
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

    {{-- Menampilkan daftar pengajuan izin/sakit/cuti/lembur dalam bentuk tabel. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-surface-container-low/50 border-b border-outline-variant/20">
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase w-16">No</th>
                    @if($role === 'admin')<x-sortable-th field="karyawan" label="Nama" />@endif
                    <x-sortable-th field="jenis" label="Jenis" />
                    <x-sortable-th field="tanggal_mulai" label="Tanggal" />
                    <x-sortable-th field="status" label="Status" />
                    <th class="py-4 px-5 font-label-md text-label-md text-secondary uppercase text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant/20">
                @forelse($izin as $item)
                    @php
                        // Mengambil rentang jam lembur dari data pengajuan jika jenisnya Lembur.
                        $rentang = $item->jenis === 'Lembur' ? $item->rentangLembur() : null;
                        // Mengambil rentang jam izin/sakit/cuti jika durasinya berupa Jam.
                        $rentangJam = $item->durasi === 'Jam' ? $item->rentangJam() : null;
                        // Menentukan hak keputusan berdasarkan kondisi: admin memutuskan
                        // pengajuan Izin/Sakit/Cuti milik karyawan, sedangkan karyawan
                        // (target) memutuskan pengajuan Lembur milik admin.
                        $bisaMemutuskan = $item->status === 'Menunggu'
                            && (($role === 'admin' && $item->jenis !== 'Lembur') || ($role === 'karyawan' && $item->jenis === 'Lembur'));
                        // Menangani kondisi khusus pengajuan Lembur yang sudah melewati 24 jam dari tanggal
                        // kejadian: karyawan tujuan pengajuan tetap boleh MENOLAK, namun tombol Setujui
                        // disembunyikan karena backend (IzinController::setujui()) akan menolaknya juga.
                        // Ikon jam hanya relevan selama pengajuan masih berstatus Menunggu; pengajuan yang sudah
                        // Disetujui atau Ditolak keputusannya sudah terjawab, sehingga ikon tidak ditampilkan lagi.
                        $lemburKedaluwarsa = $item->jenis === 'Lembur' && $item->status === 'Menunggu' && $item->lemburKedaluwarsaUntukDisetujui();
                        $bisaTolak = $bisaMemutuskan;
                        $bisaSetujui = $bisaMemutuskan && ! $lemburKedaluwarsa;
                    @endphp
                    <tr class="hover:bg-surface-container-low/30">
                        <td class="py-4 px-5 text-on-surface-variant">{{ $izin->firstItem() + $loop->index }}</td>
                        @if($role === 'admin')<td class="py-4 px-5 font-medium">{{ $item->karyawan->user->nama }}</td>@endif
                        <td class="py-4 px-5">{{ $item->jenis }}</td>
                        <td class="py-4 px-5">
                            @if($item->jenis === 'Lembur')
                                {{ $item->tanggal_mulai->translatedFormat('d M Y') }}
                                @if($rentang)
                                    <p class="text-caption text-tertiary mt-0.5">{{ $rentang['mulai'] }} - {{ $rentang['selesai'] }} WIB @if($item->shift)&middot; {{ $item->shift->nama_shift }}@endif</p>
                                @else
                                    <p class="text-caption text-on-surface-variant/60 mt-0.5 italic">Rentang jam belum ditentukan</p>
                                @endif
                            @else
                                {{ $item->tanggal_mulai->translatedFormat('d M Y') }} - {{ $item->tanggal_selesai->translatedFormat('d M Y') }}
                                @if($rentangJam)
                                    <p class="text-caption text-tertiary mt-0.5">{{ $rentangJam['mulai'] }} - {{ $rentangJam['selesai'] }} WIB &middot; Beberapa Jam</p>
                                @endif
                            @endif
                        </td>
                        <td class="py-4 px-5"><x-status-presensi :status="$item->status" /></td>
                        <td class="py-4 px-5">
                            <div class="flex items-center justify-center gap-2">
                                <a href="{{ route('izin.show', $item) }}" class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant text-secondary hover:bg-surface-container-low" title="Lihat Detail">
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </a>
                                {{-- Menampilkan tombol/aksi untuk menyetujui atau menolak pengajuan sesuai hak keputusan. --}}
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
                                    <span class="w-8 h-8 flex items-center justify-center rounded-lg border border-outline-variant/50 text-on-surface-variant/40" title="Sudah melewati 24 jam dari tanggal kejadian, tidak bisa disetujui">
                                        <span class="material-symbols-outlined text-[18px]">schedule</span>
                                    </span>
                                @endif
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
                {{-- Menampilkan tampilan khusus ketika data pengajuan belum tersedia. --}}
                @empty
                    <tr><td colspan="{{ $role === 'admin' ? 6 : 5 }}"><x-empty-state icon="event_note" title="Belum ada pengajuan izin" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Menampilkan navigasi halaman untuk daftar pengajuan. --}}
    <x-pagination :paginator="$izin" item-label="pengajuan" />
</div>
@endsection