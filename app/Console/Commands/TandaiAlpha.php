<?php

namespace App\Console\Commands;

use App\Services\PresensiService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

// Digunakan untuk menjalankan proses penandaan status Alpha secara terjadwal terhadap karyawan yang tidak melakukan presensi masuk pada shift-nya.
class TandaiAlpha extends Command
{
    // Menentukan nama perintah artisan beserta opsi --tanggal (satu tanggal spesifik) dan --hari (jumlah hari ke belakang untuk catch-up).
    protected $signature = 'presensi:tandai-alpha
        {--tanggal= : Hanya periksa satu tanggal shift tertentu, format Y-m-d (mengabaikan --hari)}
        {--hari=14 : Jumlah hari ke belakang (dihitung dari HARI INI, termasuk hari ini) yang diperiksa setiap kali dijalankan, untuk catch-up kalau scheduler sempat berhenti}';

    protected $description = 'Menandai karyawan yang tidak presensi masuk dan tidak sedang izin sebagai Alpha (sedang berlangsung/Tidak Presensi), sejak jam masuk shift mereka terlewati';

    // Digunakan untuk menyuntikkan PresensiService sebagai tempat logika penandaan Alpha yang sesungguhnya dijalankan.
    public function __construct(private PresensiService $presensiService)
    {
        parent::__construct();
    }

    // Digunakan untuk menjalankan proses penandaan Alpha ketika perintah artisan ini dieksekusi.
    public function handle(): int
    {
        // Menentukan mode proses berdasarkan ada tidaknya opsi --tanggal yang diisi pengguna.
        if ($this->option('tanggal')) {
            // Mengambil satu tanggal spesifik dari opsi --tanggal untuk diproses secara tunggal.
            $tanggal = Carbon::parse($this->option('tanggal'));
            // Menjalankan proses penandaan Alpha khusus untuk satu tanggal yang ditentukan.
            $totalDitandai = $this->presensiService->tandaiAlphaOtomatis(tanggalTunggal: $tanggal);
            $ringkasTanggal = $tanggal->toDateString();
        } else {
            // Menentukan jumlah hari ke belakang yang akan diperiksa, berdasarkan opsi --hari (minimal 1 hari).
            $jumlahHari = max(1, (int) $this->option('hari'));
            // Menjalankan proses penandaan Alpha untuk rentang beberapa hari ke belakang dari hari ini.
            $totalDitandai = $this->presensiService->tandaiAlphaOtomatis($jumlahHari);
            // Menentukan teks ringkasan rentang tanggal yang diproses, untuk ditampilkan pada pesan hasil.
            $ringkasTanggal = $jumlahHari === 1
                ? Carbon::today()->toDateString()
                : Carbon::today()->subDays($jumlahHari - 1)->toDateString() . ' s.d. ' . Carbon::today()->toDateString();
        }

        // Menampilkan pesan informasi jumlah karyawan yang berhasil ditandai Alpha beserta periode tanggalnya.
        $this->info("Selesai. {$totalDitandai} karyawan ditandai Alpha untuk periode {$ringkasTanggal}.");

        return self::SUCCESS;
    }
}