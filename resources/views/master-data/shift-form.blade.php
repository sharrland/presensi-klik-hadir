{{-- Menyediakan input form data shift (nama, jam masuk/pulang, status, buffer awal/akhir, dan toleransi keterlambatan) yang dipakai bersama oleh halaman tambah dan edit. --}}
@php
    $item = $item ?? null;

    // Menentukan nilai jam yang lebih rapi dengan membulatkan nilai H:i:s/H:i tersimpan ke kelipatan 5 menit terdekat, lalu mengembalikannya sebagai string "H:i" (misalnya "08:00", bukan "08:03").
    // Field jam berupa input teks berpola Jam:Menit (bukan input type="time" atau dropdown pencarian) agar format 24 jam WIB selalu tampil apa adanya, tidak bergantung pada locale browser/OS pengguna.
    $snapTo5 = function ($time) {
        if (! $time) {
            return null;
        }
        $carbon = \Illuminate\Support\Carbon::parse($time);
        $minutes = (int) round($carbon->minute / 5) * 5;
        $carbon->minute(0)->second(0)->addMinutes($minutes);

        return $carbon->format('H:i');
    };

    // Menentukan nilai awal Jam Masuk dan Jam Pulang dari old input atau dari data shift yang sedang diedit (dibulatkan ke kelipatan 5 menit).
    $jamMasukAwal = old('jam_masuk', $item ? $snapTo5($item->jam_masuk) : null);
    $jamPulangAwal = old('jam_pulang', $item ? $snapTo5($item->jam_pulang) : null);
@endphp
<div class="grid grid-cols-1 md:grid-cols-3 gap-5">

    {{-- Menyediakan input baris pertama: Nama Shift (wajib), Jam Masuk (WIB), dan Jam Pulang (WIB) dengan mask otomatis Jam:Menit. --}}
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Nama Shift <span class="text-error">*</span></label>
        <input type="text" name="nama_shift" value="{{ old('nama_shift', $item?->nama_shift) }}" required maxlength="50"
            placeholder="Contoh: Pagi, Sore, Malam"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('nama_shift') border-error @enderror">
        @error('nama_shift')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Jam Masuk (WIB) <span class="text-error">*</span></label>
        <input type="text" name="jam_masuk" placeholder="Jam:Menit" inputmode="numeric"
            pattern="([01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5"
            value="{{ $jamMasukAwal }}"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_masuk') border-error @enderror">
        @error('jam_masuk')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Jam Pulang (WIB) <span class="text-error">*</span></label>
        <input type="text" name="jam_pulang" placeholder="Jam:Menit" inputmode="numeric"
            pattern="([01][0-9]|2[0-3]):[0-5][0-9]" maxlength="5"
            value="{{ $jamPulangAwal }}"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('jam_pulang') border-error @enderror">
        @error('jam_pulang')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>

    {{-- Menyediakan input baris kedua: Status Shift (Aktif/Nonaktif), Buffer Awal, dan Buffer Akhir; kedua buffer bersifat opsional (kosong dianggap 0) dengan rentang 0-120 menit. --}}
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Status Shift <span class="text-error">*</span></label>
        <select name="status" required class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
            @php $st = old('status', $item?->status ?? 'aktif'); @endphp
            <option value="aktif" @selected($st === 'aktif')>Aktif</option>
            <option value="nonaktif" @selected($st === 'nonaktif')>Nonaktif</option>
        </select>
    </div>
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Buffer Awal (Menit)</label>
        <input type="number" name="buffer_awal" min="0" max="120" placeholder="Opsional, kosongkan = 0" value="{{ old('buffer_awal', $item?->buffer_awal) }}"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('buffer_awal') border-error @enderror">
        <p class="text-caption text-on-surface-variant mt-1">Waktu sebelum jam masuk untuk mulai presensi (0–120 menit).</p>
        @error('buffer_awal')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Buffer Akhir (Menit)</label>
        <input type="number" name="buffer_akhir" min="0" max="120" placeholder="Opsional, kosongkan = 0" value="{{ old('buffer_akhir', $item?->buffer_akhir) }}"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('buffer_akhir') border-error @enderror">
        <p class="text-caption text-on-surface-variant mt-1">Waktu sebelum jam pulang untuk mulai presensi (0–120 menit).</p>
        @error('buffer_akhir')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>

    {{-- Menyediakan input baris ketiga: Toleransi Keterlambatan (opsional, 0-60 menit); kosong atau 0 berarti keterlambatan tidak dicek sehingga karyawan yang masuk selama jendela presensi selalu berstatus Hadir. --}}
    <div>
        <label class="block text-body-md font-semibold mb-1.5">Toleransi Keterlambatan (Menit)</label>
        <input type="number" name="toleransi" min="0" max="60" placeholder="Opsional, kosongkan = 0" value="{{ old('toleransi', $item?->toleransi) }}"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('toleransi') border-error @enderror">
        <p class="text-caption text-on-surface-variant mt-1">Batas menit setelah jam masuk (0-60 menit). Kosong atau 0 berarti keterlambatan tidak dicek: karyawan yang masuk selama jendela presensi selalu berstatus Hadir.</p>
        @error('toleransi')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>

    {{-- Menampilkan jumlah karyawan pada shift ini sebagai informasi saja yang tidak dapat diedit dari form ini; hanya tampil pada halaman edit. --}}
    @if($item)
        <div>
            <label class="block text-body-md font-semibold mb-1.5">Jumlah Karyawan</label>
            <input type="text" value="{{ $item->karyawan_count ?? 0 }} orang" disabled
                class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-low text-body-md text-on-surface-variant">
            <p class="text-caption text-on-surface-variant mt-1">Otomatis dihitung dari data karyawan, tidak bisa diubah di sini.</p>
        </div>
    @endif
</div>