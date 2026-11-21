{{-- Menampilkan badge hasil Liveness Detection foto presensi: Liveness Lolos, Liveness Tidak Lolos, atau Liveness Tidak Dapat Diverifikasi.
     Tidak menampilkan apa pun bila status kosong (mis. presensi tanpa foto atau dibuat sebelum fitur ini ada). Props: status, tantangan (opsional, tampil pada tooltip). --}}
@props(['status' => null, 'tantangan' => null])
@if($status)
    <span class="inline-flex items-center gap-1 text-caption font-semibold px-2 py-0.5 rounded-full
        {{ match($status) {
            'lolos' => 'text-success bg-success/10',
            'tidak_lolos' => 'text-error bg-error/10',
            default => 'text-on-surface-variant bg-surface-container-high',
        } }}"
        title="Hasil Liveness Detection{{ \App\Support\Liveness::labelTantangan($tantangan) ? ' - tantangan: ' . \App\Support\Liveness::labelTantangan($tantangan) : '' }}">
        <span class="material-symbols-outlined text-[14px]">{{ match($status) {
            'lolos' => 'face',
            'tidak_lolos' => 'face_retouching_off',
            default => 'help',
        } }}</span>
        {{ \App\Support\Liveness::label($status) }}
    </span>
@endif