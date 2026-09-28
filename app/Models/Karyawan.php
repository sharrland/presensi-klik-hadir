<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Karyawan extends Model
{
    protected $table = 'karyawan';
    protected $primaryKey = 'id_karyawan';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan kolom yang boleh diisi secara massal untuk data Karyawan.
    protected $fillable = [
        'id_user', 'id_jabatan', 'id_shift', 'no_hp', 'alamat', 'tanggal_masuk',
        'izin_galeri_aktif', 'izin_galeri_berlaku_sampai', 'izin_galeri_alasan',
        'izin_galeri_diberikan_oleh', 'izin_galeri_diberikan_pada',
    ];

    // Menentukan tipe data hasil casting untuk kolom tanggal masuk kerja dan izin galeri.
    protected $casts = [
        'tanggal_masuk' => 'date',
        'izin_galeri_aktif' => 'boolean',
        'izin_galeri_berlaku_sampai' => 'date',
        'izin_galeri_diberikan_pada' => 'datetime',
    ];

    // Menentukan apakah karyawan ini SAAT INI diizinkan memakai opsi "Pilih dari Galeri" saat presensi
    // (mis. karena kamera HP-nya sedang rusak - lihat KaryawanController::izinGaleri()). Izin dianggap
    // TIDAK berlaku lagi begitu melewati izin_galeri_berlaku_sampai, TANPA perlu proses terjadwal (cron)
    // yang mematikannya - pengecekan tanggal dilakukan langsung di sini setiap kali dipanggil, sehingga
    // izin "sementara" tidak diam-diam jadi permanen hanya karena admin lupa mencabutnya secara manual.
    public function bolehGaleri(): bool
    {
        if (! $this->izin_galeri_aktif) {
            return false;
        }

        // Izin tanpa tanggal berlaku eksplisit (data lama/tidak lewat form standar) dianggap TIDAK
        // berlaku - form KaryawanController::izinGaleri() selalu mewajibkan tanggal ini diisi, jadi NULL
        // di sini adalah sinyal data tidak konsisten, bukan "berlaku selamanya".
        if ($this->izin_galeri_berlaku_sampai === null) {
            return false;
        }

        return $this->izin_galeri_berlaku_sampai->endOfDay()->isFuture()
            || $this->izin_galeri_berlaku_sampai->isToday();
    }

    // Mengambil data akun user yang terhubung dengan karyawan ini.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    // Mengambil data jabatan yang dimiliki karyawan ini.
    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'id_jabatan', 'id_jabatan');
    }

    // Mengambil data shift kerja yang ditempatkan pada karyawan ini.
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'id_shift', 'id_shift');
    }

    // Mengambil data akun admin yang memberikan izin galeri (jika ada) - dipakai untuk menampilkan jejak
    // audit "diizinkan oleh siapa" di halaman Edit Karyawan.
    public function pemberiIzinGaleri(): BelongsTo
    {
        return $this->belongsTo(User::class, 'izin_galeri_diberikan_oleh', 'id_user');
    }

    // Mengambil seluruh data presensi milik karyawan ini.
    public function presensi(): HasMany
    {
        return $this->hasMany(Presensi::class, 'id_karyawan', 'id_karyawan');
    }

    // Mengambil seluruh data pengajuan izin (Izin/Sakit/Cuti/Lembur) milik karyawan ini.
    public function izin(): HasMany
    {
        return $this->hasMany(Izin::class, 'id_karyawan', 'id_karyawan');
    }
}