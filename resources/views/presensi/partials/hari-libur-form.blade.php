{{-- Menyediakan input form data hari libur (jenis, karyawan, pola, tanggal/hari, keterangan) yang dipakai bersama pada halaman tambah dan edit. --}}
@php
    $item = $item ?? null;
    $polaAwal = old('pola_libur', $item?->pola_libur ?? 'tanggal_tertentu');
    $mulaiBerlakuAwal = old('mulai_berlaku', $item && $item->isHariMingguan() ? $item->tanggal_mulai?->toDateString() : null);
    $sampaiTanggalAwal = old('sampai_tanggal', $item && $item->isHariMingguan() ? $item->tanggal_selesai?->toDateString() : null);
    $hariTerpilih = old('hari_libur', $item?->daftar_hari_mingguan ?? []);
    $jenisTerpilih = old('jenis_libur', $item?->jenis_libur);
    // Menentukan apakah form ini sedang menampilkan data (pola apa pun) yang periodenya sudah mulai berjalan
    // (lihat HariLibur::sedangBerjalan()). Pada kondisi ini hanya Jenis Libur, Keterangan, dan tanggal akhirnya
    // yang boleh diubah - field lain (Karyawan, Pola Libur, Hari Libur, Mulai Berlaku/Tanggal Mulai) ditampilkan
    // sebagai teks saja (tidak bisa diedit) karena sebagian tanggal periode ini sudah terekap di Rekap Presensi.
    // Validasi/pembaruan field yang dikunci ini juga diabaikan di sisi server
    // (lihat HariLiburController::updateSedangBerjalan()), sehingga tampilan read-only ini semata-mata untuk
    // kejelasan antarmuka.
    $kunciSebagian = $item?->sedangBerjalan() ?? false;
    $tanggalSelesaiAwal = old('tanggal_selesai', $item && ! $item->isHariMingguan() ? $item->tanggal_selesai?->toDateString() : null);
@endphp

@if($kunciSebagian)
    {{-- Menampilkan mode kunci sebagian: seluruh field ditampilkan sebagai teks, kecuali tanggal akhirnya
    (Sampai Tanggal untuk pola Hari Mingguan, Tanggal Selesai untuk pola Tanggal Tertentu) yang tetap bisa diedit. --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Jenis Libur <span class="text-error">*</span></label>
            <select name="jenis_libur" required class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jenis_libur') border-error @enderror">
                <option value="">Pilih Jenis Libur</option>
                @foreach($jenisList as $j)
                    <option value="{{ $j }}" @selected($jenisTerpilih === $j)>{{ $j }}</option>
                @endforeach
            </select>
            @error('jenis_libur')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Karyawan</label>
            <p class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container text-body-md text-on-surface-variant">
                {{ $item->id_karyawan ? ($item->karyawan->user->nama ?? 'Karyawan Dihapus') : 'Semua Karyawan' }}
            </p>
        </div>
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Pola Libur</label>
            <p class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container text-body-md text-on-surface-variant">{{ $polaList[$item->pola_libur] ?? $item->pola_libur }}</p>
        </div>

        @if($item->isHariMingguan())
            {{-- Pola Hari Mingguan: Hari Libur & Mulai Berlaku dikunci, Sampai Tanggal tetap bisa diedit (opsional). --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Hari Libur</label>
                <p class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container text-body-md text-on-surface-variant">
                    {{ collect($item->daftar_hari_mingguan ?? [])->map(fn ($h) => \App\Models\HariLibur::HARI[$h] ?? $h)->implode(', ') }}
                </p>
            </div>
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Mulai Berlaku</label>
                <p class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container text-body-md text-on-surface-variant">{{ $item->tanggal_mulai?->translatedFormat('d M Y') }}</p>
            </div>
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Sampai Tanggal</label>
                <input type="date" name="sampai_tanggal" value="{{ $sampaiTanggalAwal }}" min="{{ now()->toDateString() }}"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('sampai_tanggal') border-error @enderror">
                <p class="text-caption text-on-surface-variant mt-1">Kosongkan agar pola libur berlaku terus-menerus tanpa batas akhir.</p>
                @error('sampai_tanggal')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
        @else
            {{-- Pola Tanggal Tertentu: Tanggal Mulai dikunci, Tanggal Selesai tetap bisa diedit (wajib diisi). --}}
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Tanggal Mulai</label>
                <p class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container text-body-md text-on-surface-variant">{{ $item->tanggal_mulai?->translatedFormat('d M Y') }}</p>
            </div>
            <div>
                <label class="block text-body-md font-semibold mb-1.5">Tanggal Selesai <span class="text-error">*</span></label>
                <input type="date" name="tanggal_selesai" value="{{ $tanggalSelesaiAwal }}" min="{{ now()->toDateString() }}" required
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('tanggal_selesai') border-error @enderror">
                @error('tanggal_selesai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
        @endif

        {{-- Keterangan: untuk pola Tanggal Tertentu ditampilkan di samping kanan Tanggal Selesai (satu baris
        yang sama, karena hanya ada 5 field di atas sehingga field ini otomatis mengisi kolom kanan yang kosong
        pada baris terakhir). Untuk pola Hari Mingguan tetap memenuhi 2 kolom (md:col-span-2) karena jumlah field
        di atas genap, sehingga field ini akan selalu mengisi baris barunya sendiri. --}}
        <div class="{{ $item->isHariMingguan() ? 'md:col-span-2' : '' }}">
            <label class="block text-body-md font-semibold mb-1.5">Keterangan</label>
            <input type="text" name="keterangan" maxlength="255" value="{{ old('keterangan', $item->keterangan) }}" placeholder="Contoh: Libur mingguan rutin, cuti bersama Idul Fitri, dsb."
                class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('keterangan') border-error @enderror">
            @error('keterangan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    {{-- Menjelaskan kepada admin field mana saja yang masih bisa diubah pada kondisi ini (periode sudah mulai berjalan). --}}
    <div class="flex items-start gap-3 bg-tertiary-container/40 text-on-tertiary-container rounded-xl p-4 mt-5">
        <span class="material-symbols-outlined text-xl shrink-0">info</span>
        <div>
            <p class="text-body-md font-semibold mb-1">Informasi</p>
            @if($item->isHariMingguan())
                <p class="text-body-md">Periode sudah berjalan. Beberapa data tidak dapat diubah. Rekap presensi akan menyesuaikan perubahan data.</p>
            @else
                <p class="text-body-md">Periode sudah berjalan. Beberapa data tidak dapat diubah. Rekap presensi akan menyesuaikan perubahan data.</p>
            @endif
        </div>
    </div>
@else
{{-- Grid 2-kolom dengan urutan field yang menyesuaikan kondisi x-show. Field tersembunyi otomatis dilewati agar susunan baris tetap rapi.--}}
<div x-data="hariLiburForm('{{ $polaAwal }}')" class="grid grid-cols-1 md:grid-cols-2 gap-5">
    {{-- Menyediakan input Jenis Libur dan Karyawan, selalu tampil di baris pertama. Karyawan wajib dipilih (boleh "Semua Karyawan") khusus untuk pola Berdasarkan Hari. --}}
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Jenis Libur <span class="text-error">*</span></label>
        <select name="jenis_libur" required class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jenis_libur') border-error @enderror">
            <option value="">Pilih Jenis Libur</option>
            @foreach($jenisList as $j)
                <option value="{{ $j }}" @selected($jenisTerpilih === $j)>{{ $j }}</option>
            @endforeach
        </select>
        @error('jenis_libur')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Karyawan <span class="text-error" x-show="isHariMingguan" x-cloak>*</span></label>
        <x-searchable-select
            name="id_karyawan"
            :items="$karyawan->map(fn ($k) => ['value' => $k->id_karyawan, 'label' => $k->user->nama])"
            :selected="old('id_karyawan', $item?->id_karyawan)"
            placeholder="Semua Karyawan"
            clear-label="Semua Karyawan"
            search-placeholder="Cari nama karyawan..."
            :clear-is-value="true"
        />
        @error('id_karyawan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
        <p class="text-caption text-on-surface-variant mt-1">Pilih "Semua Karyawan" jika hari libur ini berlaku untuk seluruh karyawan.</p>
    </div>

    {{-- Menyediakan input Pola Libur, serta Tanggal Mulai atau Hari Libur tergantung pola yang dipilih. --}}
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Pola Libur <span class="text-error">*</span></label>
        <select name="pola_libur" x-model="pola" required
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('pola_libur') border-error @enderror">
            @foreach($polaList as $value => $label)
                <option value="{{ $value }}" @selected($polaAwal === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('pola_libur')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
    <div x-show="isTanggalTertentu" x-cloak>
        <label class="block text-body-md font-semibold mb-1.5">Tanggal Mulai <span class="text-error">*</span></label>
        <input type="date" name="tanggal_mulai" value="{{ old('tanggal_mulai', !$item || !$item->isHariMingguan() ? $item?->tanggal_mulai?->toDateString() : null) }}"
            min="{{ now()->addDay()->toDateString() }}"
            x-bind:required="isTanggalTertentu"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('tanggal_mulai') border-error @enderror">
        @error('tanggal_mulai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
    <div x-show="isHariMingguan" x-cloak>
        <label class="block text-body-md font-semibold mb-1.5">Hari Libur <span class="text-error">*</span></label>
        <x-searchable-multiselect
            name="hari_libur"
            :items="collect($hariList)->map(fn ($label, $slug) => ['value' => $slug, 'label' => $label])->values()"
            :selected="$hariTerpilih"
            placeholder="Pilih hari libur"
            search-placeholder="Cari hari..."
        />
        @error('hari_libur')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
        @error('hari_libur.*')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>

    {{-- Menyediakan input Tanggal Selesai untuk pola Tanggal Tertentu. --}}
    <div x-show="isTanggalTertentu" x-cloak>
        <label class="block text-body-md font-semibold mb-1.5">Tanggal Selesai <span class="text-error">*</span></label>
        <input type="date" name="tanggal_selesai" value="{{ old('tanggal_selesai', !$item || !$item->isHariMingguan() ? $item?->tanggal_selesai?->toDateString() : null) }}"
            x-bind:required="isTanggalTertentu"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('tanggal_selesai') border-error @enderror">
        @error('tanggal_selesai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>

    {{-- Menyediakan input Mulai Berlaku (wajib) dan Sampai Tanggal (opsional) untuk pola Hari Mingguan. Jika Sampai Tanggal tidak diisi, pola libur berlaku terus-menerus tanpa batas akhir. --}}
    <div x-show="isHariMingguan" x-cloak>
        <label class="block text-body-md font-semibold mb-1.5">Mulai Berlaku <span class="text-error">*</span></label>
        <input type="date" name="mulai_berlaku" value="{{ $mulaiBerlakuAwal }}"
            min="{{ now()->addDay()->toDateString() }}"
            x-bind:required="isHariMingguan"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('mulai_berlaku') border-error @enderror">
        @error('mulai_berlaku')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
    <div x-show="isHariMingguan" x-cloak>
        <label class="block text-body-md font-semibold mb-1.5">Sampai Tanggal</label>
        <input type="date" name="sampai_tanggal" value="{{ $sampaiTanggalAwal }}"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('sampai_tanggal') border-error @enderror">
        <p class="text-caption text-on-surface-variant mt-1">Kosongkan agar pola libur berlaku terus-menerus tanpa batas akhir.</p>
        @error('sampai_tanggal')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>

    {{-- Menyediakan input Keterangan - selalu di baris terakhir (baris 3 untuk Tanggal Tertentu, baris 4 untuk Hari Mingguan). --}}
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Keterangan</label>
        <input type="text" name="keterangan" maxlength="255" value="{{ old('keterangan', $item?->keterangan) }}" placeholder="Contoh: Libur mingguan rutin, cuti bersama Idul Fitri, dsb."
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('keterangan') border-error @enderror">
        @error('keterangan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
</div>

{{-- Menyediakan penanda tersembunyi bahwa admin sudah mengonfirmasi ingin tetap menyimpan meskipun tanggal yang dipilih pernah dipakai oleh data hari libur yang sudah dihapus. Nilainya diisi otomatis oleh skrip di bawah setelah admin menekan "Ya, tetap simpan" pada dialog konfirmasi. --}}
<input type="hidden" name="konfirmasi_duplikat" value="{{ old('konfirmasi_duplikat', '0') }}">

{{-- Menampilkan dialog konfirmasi ketika server mendeteksi tanggal hari libur pernah dipakai oleh data yang sudah dihapus (lihat validasiDuplikatTanggal pada HariLiburController). Pesan ini bersifat informatif, bukan penolakan permanen: admin dapat memilih untuk tetap melanjutkan penyimpanan. --}}
@error('konfirmasi_tanggal')
<script>
    (function () {
        var formEl = document.currentScript.closest('form');
        document.addEventListener('DOMContentLoaded', function () {
            Swal.fire({
                title: 'Tanggal ini pernah digunakan',
                text: @json($message),
                icon: 'info',
                showCancelButton: true,
                confirmButtonColor: '#0961d9',
                cancelButtonColor: '#73777f',
                confirmButtonText: 'Ya, tetap simpan',
                cancelButtonText: 'Batal',
            }).then(function (result) {
                // Menangani kondisi ketika admin memilih untuk tetap melanjutkan: menandai konfirmasi lalu mengirim ulang form agar data tetap disimpan.
                if (result.isConfirmed && formEl) {
                    var input = formEl.querySelector('input[name="konfirmasi_duplikat"]');
                    if (input) input.value = '1';
                    formEl.submit();
                }
            });
        });
    })();
</script>
@enderror
@endif