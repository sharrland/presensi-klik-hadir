<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\Presensi;
use App\Support\FaceRecognition;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Alat admin (sekali pakai) untuk memverifikasi wajah pada presensi LAMA. Sidik wajah foto presensi hanya bisa dihitung di browser
// (lihat public/assets/js/face-verifier.js), jadi halaman ini memuat foto lama satu per satu di browser admin, menghitung sidik wajahnya,
// lalu mengirimnya ke sini; penentuan status & jarak tetap dilakukan server lewat FaceRecognition::tentukan() seperti presensi biasa.
class VerifikasiWajahLamaController extends Controller
{
    private const UKURAN_BATCH = 20;

    // Menampilkan halaman alat beserta jumlah foto yang menunggu dan karyawan yang belum punya foto referensi.
    public function index(): View
    {
        return view('pengaturan.verifikasi-wajah-lama', [
            'sisaMasuk' => $this->kandidat('masuk')->count(),
            'sisaPulang' => $this->kandidat('pulang')->count(),
            'tanpaReferensi' => Karyawan::with('user:id_user,nama')
                ->where(fn ($q) => $q->whereNull('face_descriptor')->orWhere('face_descriptor', ''))
                ->get(['id_karyawan', 'id_user']),
            'daftarKaryawan' => Karyawan::with('user:id_user,nama')->get(['id_karyawan', 'id_user']),
        ]);
    }

    // Mengembalikan satu batch foto yang perlu diproses (JSON), berurutan id_presensi, mulai setelah id tertentu.
    public function daftar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tipe' => ['required', 'in:masuk,pulang'],
            'setelah' => ['nullable', 'integer', 'min:0'],
            'karyawan' => ['nullable', 'integer'],
        ]);

        $baris = $this->kandidat($data['tipe'], $data['karyawan'] ?? null)
            ->where('id_presensi', '>', (int) ($data['setelah'] ?? 0))
            ->orderBy('id_presensi')
            ->limit(self::UKURAN_BATCH)
            ->get(['id_presensi']);

        return response()->json([
            'items' => $baris->map(fn ($p) => [
                'id' => $p->id_presensi,
                'url' => route('presensi.foto', [$p->id_presensi, $data['tipe']], false),
            ])->values(),
            'terakhir' => $baris->max('id_presensi'),
        ]);
    }

    // Menerima sidik wajah hasil ekstraksi browser untuk satu foto, lalu menyimpan status & jarak verifikasinya.
    public function simpan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id_presensi' => ['required', 'integer'],
            'tipe' => ['required', 'in:masuk,pulang'],
            'face_descriptor' => ['required', 'string', 'max:8000'],
        ]);

        // Hanya baris yang memang masih kandidat yang boleh diubah (mencegah menimpa hasil verifikasi yang sudah ada).
        $presensi = $this->kandidat($data['tipe'])->where('id_presensi', $data['id_presensi'])->with('karyawan')->first();
        if (! $presensi) {
            return response()->json(['ok' => false, 'pesan' => 'Baris tidak ditemukan atau sudah diverifikasi.'], 422);
        }

        [$status, $jarak] = FaceRecognition::tentukan($presensi->karyawan->face_descriptor, $data['face_descriptor'], true);
        if ($status === FaceRecognition::TIDAK_DAPAT_DIVERIFIKASI) {
            return response()->json(['ok' => false, 'pesan' => 'Sidik wajah tidak valid.'], 422);
        }

        // Query langsung agar jejak koreksi admin (dikoreksi_oleh/pada) tidak terisi: ini bukan koreksi manual.
        Presensi::where('id_presensi', $presensi->id_presensi)->toBase()->update([
            'status_wajah_' . $data['tipe'] => $status,
            'jarak_wajah_' . $data['tipe'] => $jarak,
        ]);

        return response()->json(['ok' => true, 'status' => $status, 'jarak' => $jarak]);
    }

    // Query dasar: presensi yang punya foto, karyawannya punya foto referensi, dan status wajahnya masih kosong atau "Tidak Dapat Diverifikasi" tanpa jarak.
    private function kandidat(string $tipe, ?int $idKaryawan = null): Builder
    {
        $foto = "foto_{$tipe}";
        $status = "status_wajah_{$tipe}";
        $jarak = "jarak_wajah_{$tipe}";

        return Presensi::query()
            ->whereNotNull($foto)
            ->whereHas('karyawan', fn ($q) => $q->whereNotNull('face_descriptor')->where('face_descriptor', '!=', ''))
            ->where(fn ($q) => $q->whereNull($status)
                ->orWhere(fn ($q2) => $q2->where($status, FaceRecognition::TIDAK_DAPAT_DIVERIFIKASI)->whereNull($jarak)))
            ->when($idKaryawan, fn ($q) => $q->where('id_karyawan', $idKaryawan));
    }
}
