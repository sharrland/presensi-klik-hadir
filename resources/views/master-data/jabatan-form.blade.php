{{-- Menyediakan input form data jabatan (nama jabatan dan status) yang dipakai bersama oleh halaman tambah dan edit, dengan nilai awal dari old input atau dari data jabatan yang sedang diedit. --}}
<div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <div>
        {{-- Menyediakan input Nama Jabatan yang wajib diisi (maksimal 100 karakter). --}}
        <label class="block text-body-md font-semibold mb-1.5">Nama Jabatan <span class="text-error">*</span></label>
        <input type="text" name="nama_jabatan" value="{{ old('nama_jabatan', ($item ?? null)?->nama_jabatan) }}" required maxlength="100"
            placeholder="Contoh: Kasir, Koki, Pelayan"
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus @error('nama_jabatan') border-error @enderror">
        @error('nama_jabatan')<p class="text-caption text-error mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        {{-- Menyediakan pilihan Status jabatan (Aktif/Nonaktif) dengan nilai awal Aktif untuk jabatan baru. --}}
        <label class="block text-body-md font-semibold mb-1.5">Status <span class="text-error">*</span></label>
        <select name="status" required class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md form-input-focus">
            @php $st = old('status', ($item ?? null)?->status ?? 'aktif'); @endphp
            <option value="aktif" @selected($st === 'aktif')>Aktif</option>
            <option value="nonaktif" @selected($st === 'nonaktif')>Nonaktif</option>
        </select>
    </div>
    <div class="md:col-span-2">
        {{-- Menampilkan jumlah karyawan pada jabatan ini sebagai informasi saja yang tidak dapat diedit dari form ini; nilainya dihitung otomatis dari data karyawan dan bernilai 0 pada form tambah. --}}
        <label class="block text-body-md font-semibold mb-1.5">Jumlah Karyawan</label>
        <input type="text" value="{{ ($item ?? null)?->karyawan_count ?? 0 }} orang" disabled
            class="w-full px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-low text-body-md text-on-surface-variant">
        <p class="text-caption text-on-surface-variant mt-1">Otomatis dihitung dari data karyawan, tidak bisa diubah di sini.</p>
    </div>
</div>