<?php

// Digunakan untuk mengaktifkan atau mematikan halaman Uji Coba Presensi (sementara) yang dipakai admin untuk mengevaluasi verifikasi wajah, liveness, lokasi, dan optimasi foto tanpa memengaruhi data presensi.
// Halaman ini hanya bersifat sementara: setelah evaluasi selesai, hapus berkas pendukungnya (daftar ada di bagian akhir berkas routes/uji-coba.php) atau cukup biarkan UJI_COBA_AKTIF=false agar halamannya tidak dapat dibuka.
return [
    // Menentukan apakah halaman Uji Coba Presensi dapat dibuka; nilai awal false sehingga halaman tidak tersedia sampai diaktifkan sengaja pada berkas .env (UJI_COBA_AKTIF=true).
    'aktif' => (bool) env('UJI_COBA_AKTIF', false),

    // Menentukan ukuran maksimal (KB) gambar yang boleh diunggah pada uji optimasi foto; berkas hanya diproses sementara lalu langsung dihapus.
    'maks_unggah_kb' => 10240,
];
