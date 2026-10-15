@extends('layouts.app')
@section('title', 'Verifikasi Wajah Data Lama')

@section('content')
<x-page-header title="Verifikasi Wajah Data Lama" subtitle="Memverifikasi foto presensi lama terhadap foto referensi karyawan." />

<div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm p-8">
    <p class="text-body-md mb-2">
        Foto presensi lama diproses satu per satu <strong>di browser ini</strong>, jadi halaman harus tetap terbuka sampai selesai.
        Foto yang wajahnya tidak terbaca dibiarkan "Tidak Dapat Diverifikasi".
    </p>
    <p class="text-caption text-on-surface-variant mb-6">
        Menunggu diproses: <strong id="sisa-masuk">{{ $sisaMasuk }}</strong> foto masuk dan <strong id="sisa-pulang">{{ $sisaPulang }}</strong> foto pulang.
    </p>

    @if($tanpaReferensi->isNotEmpty())
        <p class="text-caption mb-6" style="color:#c62828">
            Dilewati karena belum punya foto wajah referensi (unggah lewat Data Karyawan):
            {{ $tanpaReferensi->map(fn ($k) => $k->user->nama ?? ('#' . $k->id_karyawan))->implode(', ') }}
        </p>
    @endif

    <div class="mb-6">
        <label class="block text-body-md font-semibold mb-2" for="vw-karyawan">Karyawan</label>
        <select id="vw-karyawan" class="w-full max-w-[280px] px-4 py-2.5 rounded-lg border border-outline-variant bg-surface-container-lowest text-body-md">
            <option value="">Semua karyawan</option>
            @foreach($daftarKaryawan as $k)
                <option value="{{ $k->id_karyawan }}">{{ $k->user->nama ?? ('#' . $k->id_karyawan) }}</option>
            @endforeach
        </select>
    </div>

    <div class="flex gap-3 mb-6">
        <button type="button" id="vw-mulai" class="bg-primary text-on-primary font-semibold px-6 py-2.5 rounded-lg hover:shadow-md transition-all">Mulai</button>
        <button type="button" id="vw-henti" disabled class="px-6 py-2.5 rounded-lg border border-outline-variant font-semibold">Hentikan</button>
    </div>

    <div style="height:10px;background:#eceff1;border-radius:6px;overflow:hidden;margin-bottom:12px">
        <div id="vw-bar" style="height:100%;width:0;background:#2e7d32;transition:width .2s"></div>
    </div>
    <p id="vw-teks" class="text-body-md mb-1">Belum dimulai.</p>
    <p id="vw-hitung" class="text-caption text-on-surface-variant"></p>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const URL_DAFTAR = @json(route('verifikasi-wajah-lama.daftar', [], false));
    const URL_SIMPAN = @json(route('verifikasi-wajah-lama.simpan', [], false));
    const CSRF = @json(csrf_token());
    const $ = (id) => document.getElementById(id);
    let berhenti = false;

    async function ambilBatch(tipe, setelah, karyawan) {
        const q = new URLSearchParams({ tipe, setelah });
        if (karyawan) q.set('karyawan', karyawan);
        const r = await fetch(URL_DAFTAR + '?' + q, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!r.ok) throw new Error('Gagal mengambil daftar (' + r.status + ')');
        return r.json();
    }

    async function simpan(id, tipe, descriptor) {
        const r = await fetch(URL_SIMPAN, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ id_presensi: id, tipe, face_descriptor: JSON.stringify(descriptor) }),
        });
        return r.ok ? r.json() : { ok: false };
    }

    async function jalankan() {
        berhenti = false;
        $('vw-mulai').disabled = true;
        $('vw-henti').disabled = false;
        $('vw-karyawan').disabled = true;

        const karyawan = $('vw-karyawan').value;
        const total = (parseInt($('sisa-masuk').textContent, 10) || 0) + (parseInt($('sisa-pulang').textContent, 10) || 0);
        const hitung = { selesai: 0, terverifikasi: 0, tidak: 0, gagal: 0 };
        const tampil = () => {
            $('vw-bar').style.width = (total ? Math.min(100, hitung.selesai / total * 100) : 100) + '%';
            $('vw-hitung').textContent = `Terverifikasi: ${hitung.terverifikasi} | Tidak Terverifikasi: ${hitung.tidak} | Wajah tidak terbaca/dilewati: ${hitung.gagal}`;
        };

        try {
            for (const tipe of ['masuk', 'pulang']) {
                let setelah = 0;
                while (!berhenti) {
                    const batch = await ambilBatch(tipe, setelah, karyawan);
                    if (!batch.items.length) break;
                    for (const item of batch.items) {
                        if (berhenti) break;
                        $('vw-teks').textContent = `Memproses foto ${tipe} #${item.id} (${hitung.selesai + 1} dari ±${total})...`;
                        try {
                            const resp = await fetch(item.url, { credentials: 'same-origin' });
                            const blob = await resp.blob();
                            if (!resp.ok || blob.type === 'image/svg+xml') throw new Error('foto tidak tersedia');
                            const hasil = await window.FaceVerifier.hitungDescriptor(blob);
                            if (hasil.status !== 'ok') throw new Error(hasil.status);
                            const simpanan = await simpan(item.id, tipe, hasil.descriptor);
                            if (!simpanan.ok) throw new Error('simpan gagal');
                            simpanan.status === 'terverifikasi' ? hitung.terverifikasi++ : hitung.tidak++;
                        } catch (e) {
                            hitung.gagal++;
                        }
                        hitung.selesai++;
                        tampil();
                    }
                    setelah = batch.terakhir;
                }
                if (berhenti) break;
            }
            $('vw-teks').textContent = berhenti ? 'Dihentikan. Anda bisa melanjutkan dengan menekan Mulai lagi.' : 'Selesai.';
        } catch (e) {
            $('vw-teks').textContent = 'Berhenti karena error: ' + (e.message || e);
        }

        $('vw-mulai').disabled = false;
        $('vw-henti').disabled = true;
        $('vw-karyawan').disabled = false;
    }

    $('vw-mulai').addEventListener('click', jalankan);
    $('vw-henti').addEventListener('click', () => { berhenti = true; });
})();
</script>
@endpush
