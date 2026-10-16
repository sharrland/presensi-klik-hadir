<?php

namespace App\Console\Commands;

use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

// Menghapus riwayat presensi, pengajuan Izin/Sakit/Cuti/Lembur (termasuk file bukti), dan foto presensi milik karyawan tertentu.
// Rekap presensi TIDAK punya tabel sendiri (dihitung dari presensi & izin), sehingga otomatis ikut kosong.
// Akun, data karyawan, dan foto wajah referensi TIDAK dihapus, kecuali memakai --termasuk-foto-wajah (hanya foto referensi)
// atau --hapus-akun (akun login + data karyawan + foto wajah ikut dihapus permanen).
class HapusDataKaryawan extends Command
{
    protected $signature = 'presensi:hapus-data-karyawan
        {username* : Satu atau lebih username karyawan, mis. karyawan1 karyawan2}
        {--simulasi : Hanya tampilkan apa yang akan dihapus}
        {--force : Lewati pertanyaan konfirmasi}
        {--termasuk-foto-wajah : Hapus juga foto wajah referensi & sidik wajah karyawan}
        {--hapus-akun : Hapus juga akun login (tabel user) dan data karyawannya, termasuk foto wajah referensi}
        {--tanggal-masuk-hari-ini : Set tanggal_masuk karyawan ke hari ini agar Alpha otomatis tidak membuat ulang baris tanggal lampau}';

    protected $description = 'Menghapus semua presensi, izin/lembur, dan file foto/bukti milik karyawan tertentu';

    public function handle(): int
    {
        $usernames = array_map('trim', (array) $this->argument('username'));

        $users = User::whereIn('username', $usernames)->where('role', 'karyawan')->get();
        $tidakAda = array_diff($usernames, $users->pluck('username')->all());
        if ($tidakAda) {
            $this->error('Username tidak ditemukan / bukan karyawan: ' . implode(', ', $tidakAda));

            return self::FAILURE;
        }

        $karyawan = Karyawan::whereIn('id_user', $users->pluck('id_user'))->get();
        $ids = $karyawan->pluck('id_karyawan')->all();
        if (! $ids) {
            $this->error('Tidak ada data karyawan untuk username tersebut.');

            return self::FAILURE;
        }

        $presensi = Presensi::whereIn('id_karyawan', $ids)->get(['id_presensi', 'foto_masuk', 'foto_pulang']);
        $izin = Izin::whereIn('id_karyawan', $ids)->get();

        $files = [];
        foreach ($presensi as $p) {
            array_push($files, ...array_filter([$p->foto_masuk, $p->foto_pulang]));
        }
        foreach ($izin as $i) {
            array_push($files, ...array_column($i->daftarBukti(), 'path'));
        }
        if ($this->option('termasuk-foto-wajah') || $this->option('hapus-akun')) {
            array_push($files, ...$karyawan->pluck('foto_wajah')->filter()->all());
        }
        $files = array_values(array_unique($files));

        $this->table(['Akan dihapus', 'Jumlah'], [
            ['Karyawan', $users->pluck('username')->implode(', ')],
            ['Baris presensi (riwayat & rekap)', $presensi->count()],
            ['Pengajuan izin/sakit/cuti/lembur', $izin->count() . ' (lembur: ' . $izin->where('jenis', 'Lembur')->count() . ')'],
            ['File foto/bukti di storage', count($files)],
            ['Akun login (user) & data karyawan', $this->option('hapus-akun') ? 'IKUT DIHAPUS' : 'dipertahankan'],
        ]);

        if ($this->option('simulasi')) {
            $this->warn('Mode simulasi: tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Data di atas akan dihapus PERMANEN. Sudah backup database & storage? Lanjutkan?')) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($ids, $users) {
            Presensi::whereIn('id_karyawan', $ids)->delete();
            Izin::whereIn('id_karyawan', $ids)->delete();

            if ($this->option('hapus-akun')) {
                // Menghapus akun user; baris karyawan ikut terhapus lewat foreign key ON DELETE CASCADE.
                if (Schema::hasTable('password_reset_tokens')) {
                    DB::table('password_reset_tokens')->whereIn('email', $users->pluck('email'))->delete();
                }
                if (Schema::hasTable('personal_access_tokens')) {
                    DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $users->pluck('id_user'))->delete();
                }
                User::whereIn('id_user', $users->pluck('id_user'))->delete();

                return;
            }

            if ($this->option('termasuk-foto-wajah')) {
                Karyawan::whereIn('id_karyawan', $ids)->update(['foto_wajah' => null, 'face_descriptor' => null]);
            }
            if ($this->option('tanggal-masuk-hari-ini')) {
                Karyawan::whereIn('id_karyawan', $ids)->update(['tanggal_masuk' => now()->toDateString()]);
            }
        });

        // File dihapus setelah database sukses, supaya tidak ada baris yang menunjuk file yang sudah hilang.
        $terhapus = 0;
        foreach ($files as $path) {
            foreach (['presensi_private', 'public'] as $disk) {
                if (Storage::disk($disk)->exists($path)) {
                    Storage::disk($disk)->delete($path);
                    $terhapus++;
                    break;
                }
            }
        }

        $this->info("Selesai. {$presensi->count()} presensi, {$izin->count()} pengajuan, dan {$terhapus} file dihapus."
            . ($this->option('hapus-akun') ? " {$users->count()} akun beserta data karyawannya juga dihapus." : ''));

        return self::SUCCESS;
    }
}
