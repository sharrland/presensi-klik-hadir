{{-- Menampilkan kartu informasi pembersihan foto otomatis untuk admin di atas tabel Riwayat Presensi dengan gaya yang sama seperti kartu informasi pada halaman Hari Libur: masa simpan foto presensi, foto bertanda, dan bukti izin, serta penegasan bahwa data riwayat presensi tetap tersimpan.
     Bila pembersihan otomatis aktif tetapi sudah lama tidak berjalan, kartu peringatan tambahan tampil di bawahnya agar admin tahu jadwal (cron) perlu diperiksa. Props: ringkasan (hasil App\Support\ArsipFoto::ringkasan()). --}}
@props(['ringkasan'])
@php
    // Mengambil masa simpan (bulan) yang berlaku: foto presensi biasa, foto bertanda, dan bukti izin.
    $retensi = $ringkasan['retensi'];
@endphp
<div {{ $attributes }}>
    {{-- Menampilkan informasi pembersihan foto; bila masa simpan foto bertanda dan bukti izin sama, keduanya digabung dalam satu kalimat, bila berbeda masing-masing disebutkan. --}}
    <div class="flex items-start gap-3 bg-tertiary-container/40 text-on-tertiary-container rounded-xl p-4">
        <span class="material-symbols-outlined text-xl shrink-0">info</span>
        <div>
            <p class="text-body-md font-semibold mb-1">Pembersihan Foto</p>
            <p class="text-body-md">
                Foto presensi dihapus otomatis setelah {{ $retensi['normal'] }} bulan,
                @if($retensi['bertanda'] === $retensi['bukti'])
                    sedangkan foto bertanda dan bukti izin setelah {{ $retensi['bertanda'] }} bulan.
                @else
                    sedangkan foto bertanda setelah {{ $retensi['bertanda'] }} bulan dan bukti izin setelah {{ $retensi['bukti'] }} bulan.
                @endif
                Data riwayat presensi tetap tersimpan.
            </p>
        </div>
    </div>

    {{-- Menampilkan peringatan tambahan hanya ketika pembersihan otomatis aktif tetapi sudah melewati batas hari tanpa berjalan, sebagai tanda untuk memeriksa jadwal cron di cPanel. --}}
    @if($ringkasan['status'] === 'terlambat')
        <div class="flex items-start gap-3 bg-warning-container/40 text-on-warning-container rounded-xl p-4 mt-3">
            <span class="material-symbols-outlined text-xl shrink-0">warning</span>
            <div>
                <p class="text-body-md font-semibold mb-1">Pembersihan foto otomatis belum berjalan</p>
                <p class="text-body-md">Terakhir berjalan {{ $ringkasan['terakhir']->translatedFormat('d M Y') }}. Periksa jadwal cron di cPanel atau hubungi pengembang.</p>
            </div>
        </div>
    @endif
</div>