{{--
    Menyediakan kartu "Foto Karyawan" pada kolom kiri bagian Akun Login Master Data Karyawan (khusus admin): judul, foto bulat (ikon orang bila belum ada foto), lalu tombol Pilih Foto bila belum ada foto atau Ganti Foto dan Hapus Foto bila sudah ada.
    Foto ini menjadi data referensi Face Recognition: saat dipilih, wajah dideteksi langsung di browser (hanya foto dengan satu wajah yang diterima) dan sidik wajahnya dikirim ke server melalui input tersembunyi.
    Variabel: $urlFoto (alamat foto tersimpan, opsional) dan $wajahBelumTerbaca (true bila foto tersimpan tetapi sidik wajahnya belum ada).
--}}
<div x-data="fotoKaryawanForm('{{ $urlFoto ?? '' }}')">
    <div class="h-full rounded-2xl bg-surface-container-low px-3 py-4 flex flex-col">
        <p class="text-body-md font-semibold px-2">Foto Karyawan</p>

        <div class="flex-1 flex flex-col items-center justify-center gap-4 py-4">
            {{-- Menampilkan foto bulat seperti ikon profil, atau ikon orang bila belum ada foto. --}}
            <div class="w-28 h-28 rounded-full bg-secondary-container overflow-hidden flex items-center justify-center shrink-0">
                <template x-if="preview"><img :src="preview" alt="Foto karyawan" class="w-full h-full object-cover"></template>
                <template x-if="!preview"><span class="material-symbols-outlined text-on-secondary-container" style="font-size: 56px; font-variation-settings: 'FILL' 1;">person</span></template>
            </div>

            {{-- Menampilkan tombol Pilih Foto (belum ada foto) atau Ganti Foto dan Hapus Foto (sudah ada foto). --}}
            <div class="flex flex-wrap items-center justify-center gap-1.5">
                <button type="button" @click="$refs.inputFoto.click()" :disabled="memproses"
                    class="inline-flex items-center px-3 py-1.5 rounded-lg border border-primary text-primary bg-surface-container-lowest text-body-md font-semibold hover:bg-primary/5 transition-all disabled:opacity-60">
                    <span x-text="preview ? 'Ganti Foto' : 'Pilih Foto'"></span>
                </button>
                <button type="button" x-show="preview" x-cloak @click="hapusFoto()" :disabled="memproses"
                    class="inline-flex items-center px-3 py-1.5 rounded-lg border border-error text-error bg-surface-container-lowest text-body-md font-semibold hover:bg-error-container transition-all disabled:opacity-60">
                    Hapus Foto
                </button>
            </div>

            {{-- Menyediakan input file foto (JPG/PNG) yang disembunyikan, beserta input tersembunyi face_descriptor (sidik wajah) dan hapus_foto (penanda hapus foto) yang dikirim bersama form. --}}
            <input type="file" name="foto" x-ref="inputFoto" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="hidden" @change="pilih($event)">
            <input type="hidden" name="face_descriptor" :value="descriptor">
            <input type="hidden" name="hapus_foto" :value="hapus ? 1 : 0">

            {{-- Menampilkan hasil pemeriksaan wajah atau pesan kesalahan pemilihan foto. --}}
            <div class="w-full space-y-1 text-center">
                <p class="text-caption text-on-surface-variant flex items-center justify-center gap-1.5" x-show="memproses" x-cloak>
                    <span class="material-symbols-outlined text-[16px] animate-spin">progress_activity</span> Memeriksa wajah pada foto...
                </p>
                <p class="text-caption" x-show="pesan && !memproses" x-cloak x-text="pesan"
                    :class="status === 'ok' ? 'text-success' : (status === 'gagal' ? 'text-on-surface-variant' : 'text-error')"></p>
                {{-- Menampilkan pesan peringatan ketika foto tersimpan tetapi wajahnya belum terbaca sehingga Face Recognition belum aktif. --}}
                @if(!empty($wajahBelumTerbaca))
                    <p class="text-caption text-error" x-show="!status" x-cloak>Wajah pada foto tersimpan belum terbaca, sehingga Face Recognition belum aktif. Pilih foto yang lebih jelas.</p>
                @endif
                {{-- Menampilkan pesan error validasi foto dari server. --}}
                @error('foto')<p class="text-caption text-error">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>
</div>