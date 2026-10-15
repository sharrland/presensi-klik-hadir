<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Digunakan untuk mengelola data Karyawan beserta relasinya dengan akun user, jabatan, shift, presensi, dan pengajuan izin, serta aturan izin galeri.
class Karyawan extends Model
{
    protected $table = 'karyawan';
    protected $primaryKey = 'id_karyawan';
    public $timestamps = false;

    const CREATED_AT = 'created_at';
    const UPDATED_AT = null;

    // Menentukan kolom yang boleh diisi secara massal untuk data Karyawan, meliputi relasi akun, jabatan, dan shift, data kontak, tanggal masuk, izin galeri, serta data foto dan sidik wajah.
    protected $fillable = [
        'id_user', 'id_jabatan', 'id_shift', 'no_hp', 'alamat', 'tanggal_masuk',
        'izin_galeri_aktif', 'izin_galeri_berlaku_sampai',
        'izin_galeri_diberikan_oleh', 'izin_galeri_diberikan_pada',
        'foto_wajah', 'face_descriptor',
    ];

    // Menyembunyikan sidik wajah referensi (face_descriptor) agar tidak ikut ter-serialize ke JSON atau array dan tidak terkirim ke klien.
    protected $hidden = ['face_descriptor'];

    // Menentukan tipe data hasil casting untuk kolom tanggal masuk, status izin galeri, serta tanggal berlaku dan waktu pemberian izin galeri.
    protected $casts = [
        'tanggal_masuk' => 'date',
        'izin_galeri_aktif' => 'boolean',
        'izin_galeri_berlaku_sampai' => 'date',
        'izin_galeri_diberikan_pada' => 'datetime',
    ];

    // Menentukan apakah karyawan saat ini diizinkan memakai opsi "Pilih dari Galeri" saat presensi, misalnya karena kamera perangkat sedang rusak (izin diberikan admin melalui halaman Setting, lihat PengaturanController::izinGaleri()).
    // Izin tidak berlaku lagi setelah melewati izin_galeri_berlaku_sampai tanpa memerlukan proses terjadwal (cron), karena tanggal diperiksa langsung setiap kali method ini dipanggil.
    // Dengan cara ini izin sementara tidak berubah menjadi permanen hanya karena admin lupa mencabutnya secara manual.
    public function bolehGaleri(): bool
    {
        // Memastikan izin galeri berstatus aktif sebelum memeriksa tanggal berlakunya.
        if (! $this->izin_galeri_aktif) {
            return false;
        }

        // Menangani kondisi ketika tanggal berlaku izin kosong: izin dianggap tidak berlaku karena pengaturan melalui form standar selalu mengisi tanggal ini, sehingga nilai null menandakan data tidak konsisten.
        if ($this->izin_galeri_berlaku_sampai === null) {
            return false;
        }

        // Menentukan izin masih berlaku berdasarkan tanggal berlaku sampai yang bersifat inklusif, yaitu berlaku hingga akhir hari terakhir.
        return $this->izin_galeri_berlaku_sampai->gte(today());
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

    // Mengambil data shift kerja yang ditetapkan pada karyawan ini.
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'id_shift', 'id_shift');
    }

    // Mengambil data akun admin yang memberikan izin galeri (jika ada), dipakai untuk menampilkan jejak audit pemberi izin pada daftar izin di halaman Setting.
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