{{-- Menampilkan badge hasil Face Recognition foto presensi: Terverifikasi, Tidak Terverifikasi, atau Tidak Dapat Diverifikasi.
     Tidak menampilkan apa pun bila status kosong (mis. presensi tanpa foto). Props: status, jarak (opsional, tampil pada tooltip). --}}
@props(['status' => null, 'jarak' => null])
@if($status)
    <span class="inline-flex items-center gap-1 text-caption font-semibold px-2 py-0.5 rounded-full
        {{ match($status) {
            'terverifikasi' => 'text-success bg-success/10',
            'tidak_terverifikasi' => 'text-error bg-error/10',
            default => 'text-on-surface-variant bg-surface-container-high',
        } }}"
        title="Hasil Face Recognition{{ $jarak !== null ? ' - jarak wajah ' . number_format((float) $jarak, 3) . ' (ambang ' . number_format(\App\Support\FaceRecognition::ambang(), 2) . ')' : '' }}">
        <span class="material-symbols-outlined text-[14px]">{{ match($status) {
            'terverifikasi' => 'verified_user',
            'tidak_terverifikasi' => 'gpp_bad',
            default => 'help',
        } }}</span>
        {{ \App\Support\FaceRecognition::label($status) }}
    </span>
@endif