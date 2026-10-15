{{-- Menyediakan input form data hari libur (jenis, karyawan, pola, tanggal/hari, keterangan) yang dipakai bersama oleh halaman tambah dan edit; ketika periode libur sudah berjalan, sebagian field ditampilkan sebagai teks (terkunci). --}}
@php
    // Menentukan nilai awal field dari old input (ketika validasi gagal) atau dari data hari libur yang sedang diedit; $item bernilai null pada halaman tambah.
    $item = $item ?? null;
    $polaAwal = old('pola_libur', $item?->pola_libur ?? 'tanggal_tertentu');
    // Menentukan nilai awal Mulai Berlaku dan Sampai Tanggal hanya untuk pola hari mingguan.
    $mulaiBerlakuAwal = old('mulai_berlaku', $item && $item->isHariMingguan() ? $item->tanggal_mulai?->toDateString() : null);
    $sampaiTanggalAwal = old('sampai_tanggal', $item && $item->isHariMingguan() ? $item->tanggal_selesai?->toDateString() : null);
    // Menentukan pilihan hari libur dan jenis libur yang sedang terpilih.
    $hariTerpilih = old('hari_libur', $item?->daftar_hari_mingguan ?? []);
    $jenisTerpilih = old('jenis_libur', $item?->jenis_libur);
    // Menentukan apakah periode hari libur sudah mulai berjalan (lihat HariLibur::sedangBerjalan()); bila ya, hanya Jenis Libur, Keterangan, dan tanggal akhir yang dapat diubah,
    // sedangkan field lain ditampilkan sebagai teks karena sebagian tanggalnya sudah terekap di Rekap Presensi. Penguncian ini juga ditegakkan di sisi server
    // (lihat HariLiburController::updateSedangBerjalan()), sehingga tampilan read-only ini untuk kejelasan antarmuka.
    $kunciSebagian = $item?->sedangBerjalan() ?? false;
    // Menentukan nilai awal Tanggal Selesai hanya untuk pola tanggal tertentu.
    $tanggalSelesaiAwal = old('tanggal_selesai', $item && ! $item->isHariMingguan() ? $item->tanggal_selesai?->toDateString() : null);
@endphp

@if($kunciSebagian)
    {{-- Menampilkan mode kunci sebagian ketika periode libur sudah berjalan: seluruh field ditampilkan sebagai teks, kecuali tanggal akhir (Sampai Tanggal untuk pola hari mingguan, Tanggal Selesai untuk pola tanggal tertentu) yang tetap dapat diubah. --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            {{-- Menyediakan pilihan Jenis Libur yang tetap dapat diubah meskipun periode sudah berjalan. --}}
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
            {{-- Menampilkan Karyawan sebagai teks (terkunci); menampilkan "Semua Karyawan" bila hari libur berlaku untuk seluruh karyawan. --}}
            <label class="block text-body-md font-semibold mb-1.5">Karyawan</label>
            <p class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container text-body-md text-on-surface-variant">
                {{ $item->id_karyawan ? ($item->karyawan->user->nama ?? 'Karyawan Dihapus') : 'Semua Karyawan' }}
            </p>
        </div>
        <div>
            {{-- Menampilkan Pola Libur sebagai teks (terkunci). --}}
            <label class="block text-body-md font-semibold mb-1.5">Pola Libur</label>
            <p class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container text-body-md text-on-surface-variant">{{ $polaList[$item->pola_libur] ?? $item->pola_libur }}</p>
        </div>

        {{-- Menampilkan field sesuai pola libur: pola hari mingguan mengunci Hari Libur dan Mulai Berlaku sedangkan Sampai Tanggal tetap dapat diubah (opsional); pola tanggal tertentu mengunci Tanggal Mulai sedangkan Tanggal Selesai tetap dapat diubah (wajib diisi). --}}
        @if($item->isHariMingguan())
            <div>
                {{-- Menampilkan Hari Libur dan Mulai Berlaku sebagai teks (terkunci). --}}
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
                {{-- Menyediakan input Sampai Tanggal yang masih dapat diubah dan bersifat opsional; kosongkan agar pola libur berlaku terus-menerus tanpa batas akhir. --}}
                <label class="block text-body-md font-semibold mb-1.5">Sampai Tanggal</label>
                <input type="date" name="sampai_tanggal" value="{{ $sampaiTanggalAwal }}" min="{{ now()->toDateString() }}"
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('sampai_tanggal') border-error @enderror">
                <p class="text-caption text-on-surface-variant mt-1">Kosongkan agar pola libur berlaku terus-menerus tanpa batas akhir.</p>
                @error('sampai_tanggal')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
        @else
            <div>
                {{-- Menampilkan Tanggal Mulai sebagai teks (terkunci). --}}
                <label class="block text-body-md font-semibold mb-1.5">Tanggal Mulai</label>
                <p class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container text-body-md text-on-surface-variant">{{ $item->tanggal_mulai?->translatedFormat('d M Y') }}</p>
            </div>
            <div>
                {{-- Menyediakan input Tanggal Selesai yang masih dapat diubah dan wajib diisi. --}}
                <label class="block text-body-md font-semibold mb-1.5">Tanggal Selesai <span class="text-error">*</span></label>
                <input type="date" name="tanggal_selesai" value="{{ $tanggalSelesaiAwal }}" min="{{ now()->toDateString() }}" required
                    class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('tanggal_selesai') border-error @enderror">
                @error('tanggal_selesai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
            </div>
        @endif

        {{-- Menyediakan input Keterangan; pada pola hari mingguan memenuhi dua kolom (md:col-span-2), sedangkan pada pola tanggal tertentu ditempatkan di samping Tanggal Selesai. --}}
        <div class="{{ $item->isHariMingguan() ? 'md:col-span-2' : '' }}">
            <label class="block text-body-md font-semibold mb-1.5">Keterangan</label>
            <input type="text" name="keterangan" maxlength="255" value="{{ old('keterangan', $item->keterangan) }}" placeholder="Contoh: Libur mingguan rutin, cuti bersama Idul Fitri, dsb."
                class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('keterangan') border-error @enderror">
            @error('keterangan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    {{-- Menampilkan informasi bahwa sebagian data tidak dapat diubah pada kondisi ini (periode sudah mulai berjalan) dan bahwa rekap presensi akan menyesuaikan perubahan data. --}}
    <div class="flex items-start gap-3 bg-tertiary-container/40 text-on-tertiary-container rounded-xl p-4 mt-5">
        <span class="material-symbols-outlined text-xl shrink-0">info</span>
        <div>
            <p class="text-body-md font-semibold mb-1">Informasi</p>
            @if($item->isHariMingguan())
                <p class="text-body-md">Beberapa data tidak dapat diubah. Rekap presensi akan menyesuaikan perubahan data.</p>
            @else
                <p class="text-body-md">Beberapa data tidak dapat diubah. Rekap presensi akan menyesuaikan perubahan data.</p>
            @endif
        </div>
    </div>
@else
{{-- Menampilkan form lengkap (mode normal) dalam grid dua kolom; field yang disembunyikan oleh x-show sesuai pola libur yang dipilih otomatis dilewati sehingga susunan baris tetap rapi. --}}
<div x-data="hariLiburForm('{{ $polaAwal }}')" class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <div>
        {{-- Menyediakan input Jenis Libur dan Karyawan pada baris pertama; Karyawan wajib dipilih (boleh "Semua Karyawan") khusus untuk pola hari mingguan. --}}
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
        {{-- Menyediakan pilihan Karyawan dengan fitur pencarian; opsi "Semua Karyawan" dipakai bila hari libur berlaku untuk seluruh karyawan. --}}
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

    <div>
        {{-- Menyediakan input Pola Libur, serta Tanggal Mulai (pola tanggal tertentu) atau Hari Libur (pola hari mingguan) sesuai pola yang dipilih. --}}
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
        {{-- Menyediakan pilihan beberapa Hari Libur dengan fitur pencarian untuk pola hari mingguan. --}}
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

    <div x-show="isTanggalTertentu" x-cloak>
        {{-- Menyediakan input Tanggal Selesai yang tampil dan wajib diisi hanya untuk pola tanggal tertentu. --}}
        <label class="block text-body-md font-semibold mb-1.5">Tanggal Selesai <span class="text-error">*</span></label>
        <input type="date" name="tanggal_selesai" value="{{ old('tanggal_selesai', !$item || !$item->isHariMingguan() ? $item?->tanggal_selesai?->toDateString() : null) }}"
            x-bind:required="isTanggalTertentu"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('tanggal_selesai') border-error @enderror">
        @error('tanggal_selesai')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>

    <div x-show="isHariMingguan" x-cloak>
        {{-- Menyediakan input Mulai Berlaku (wajib) dan Sampai Tanggal (opsional) untuk pola hari mingguan; bila Sampai Tanggal tidak diisi, pola libur berlaku terus-menerus tanpa batas akhir. --}}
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

    <div>
        {{-- Menyediakan input Keterangan sebagai isian terakhir (baris ketiga untuk pola tanggal tertentu, baris keempat untuk pola hari mingguan). --}}
        <label class="block text-body-md font-semibold mb-1.5">Keterangan</label>
        <input type="text" name="keterangan" maxlength="255" value="{{ old('keterangan', $item?->keterangan) }}" placeholder="Contoh: Libur mingguan rutin, cuti bersama Idul Fitri, dsb."
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('keterangan') border-error @enderror">
        @error('keterangan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
</div>

{{-- Menyediakan penanda tersembunyi bahwa admin mengonfirmasi tetap menyimpan walaupun tanggal yang dipilih pernah dipakai data hari libur yang sudah dihapus; nilainya diisi otomatis oleh skrip di bawah setelah admin menekan "Ya, tetap simpan". --}}
<input type="hidden" name="konfirmasi_duplikat" value="{{ old('konfirmasi_duplikat', '0') }}">

{{-- Menampilkan dialog konfirmasi ketika server mendeteksi tanggal hari libur pernah dipakai data yang sudah dihapus (lihat validasiDuplikatTanggal pada HariLiburController); bersifat informatif sehingga admin dapat memilih tetap melanjutkan penyimpanan. --}}
@error('konfirmasi_tanggal')
<script>
    (function () {
        var formEl = document.currentScript.closest('form');
        document.addEventListener('DOMContentLoaded', function () {
            // Menampilkan dialog SweetAlert2 berisi pesan dari server dengan pilihan melanjutkan penyimpanan atau membatalkan.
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
                // Menangani kondisi ketika admin memilih tetap melanjutkan: menandai konfirmasi lalu mengirim ulang form agar data tetap disimpan.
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