{{-- Menampilkan kotak abu-abu berikon gambar dengan keterangan "Sudah diarsipkan" sebagai pengganti foto atau bukti yang berkasnya sudah dihapus sesuai masa simpan.
     Props: tanggal (waktu arsip, opsional), ukuran ("besar" untuk foto presensi 128 px atau "kecil" untuk bukti pada tabel rekap). --}}
@props(['tanggal' => null, 'ukuran' => 'besar'])
@if($ukuran === 'kecil')
    <div class="inline-flex flex-col items-center justify-center w-14 h-14 rounded-lg bg-surface-container-low border border-dashed border-outline-variant text-on-surface-variant/60"
        title="Bukti sudah diarsipkan{{ $tanggal ? ' pada ' . $tanggal->translatedFormat('d M Y') : '' }}">
        <span class="material-symbols-outlined text-[20px]">image</span>
        <span class="text-[10px] leading-tight font-semibold">Diarsipkan</span>
    </div>
@else
    <div class="w-32 h-32 shrink-0 rounded-xl bg-surface-container-low border border-dashed border-outline-variant flex flex-col items-center justify-center gap-1 text-on-surface-variant/60 text-center px-2"
        title="Berkas foto dihapus sesuai masa simpan; data rekap tetap tersimpan.">
        <span class="material-symbols-outlined text-4xl">image</span>
        <span class="text-caption font-semibold text-on-surface-variant">Sudah diarsipkan</span>
        @if($tanggal)
            <span class="text-[11px] text-on-surface-variant/70">{{ $tanggal->translatedFormat('d M Y') }}</span>
        @endif
    </div>
@endif