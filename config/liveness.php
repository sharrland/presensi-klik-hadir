<?php

// Digunakan untuk menentukan pengaturan Liveness Detection pada presensi, yaitu aktif atau tidaknya fitur, masa berlaku tantangan, dan ambang yang dipakai server untuk menilai hasil tantangan.
// Seluruh nilai awal di bawah adalah titik mulai pengujian di perangkat karyawan yang sebenarnya, bukan nilai final; ubah melalui berkas .env tanpa mengubah kode.
return [
    // Menentukan apakah Liveness Detection dijalankan; isi false untuk mematikannya sepenuhnya (presensi kembali seperti semula). Fitur hanya berlaku bila foto selfie pada Pengaturan Presensi aktif.
    // Hasilnya digabung dengan Face Recognition: presensi dengan foto selfie diterima selama keduanya dapat diverifikasi, yaitu Terverifikasi atau Tidak Terverifikasi dan Lolos atau Tidak Lolos, sedangkan Tidak Dapat Diverifikasi ditolak (lihat VERIFIKASI_WAJIB di bawah).
    'aktif' => (bool) env('LIVENESS_AKTIF', true),

    // Menentukan apakah presensi ditolak bila hasil Face Recognition atau Liveness Detection berstatus Tidak Dapat Diverifikasi, atau foto galeri sudah pernah digunakan; isi false untuk kembali ke mode informasi saja (hasil dicatat tanpa memblokir presensi).
    // Syarat ini hanya berlaku untuk presensi yang memakai foto selfie; liveness yang dimatikan melalui LIVENESS_AKTIF=false tidak disyaratkan.
    'wajib' => (bool) env('VERIFIKASI_WAJIB', true),

    // Menentukan masa berlaku tantangan (menit) sejak halaman Presensi dibuka; tantangan yang lewat masa berlaku dicatat Tidak Dapat Diverifikasi dan karyawan cukup memuat ulang halaman.
    'umur_tantangan_menit' => (int) env('LIVENESS_UMUR_MENIT', 30),

    // Menentukan rasio mata tertutup: lebar bukaan mata (EAR) dibandingkan bukaan mata saat awal; rasio terendah selama tantangan harus kurang dari atau sama dengan nilai ini agar dianggap berkedip.
    // Makin kecil makin ketat (kedipan harus lebih rapat), makin besar makin longgar.
    'rasio_kedip' => (float) env('LIVENESS_RASIO_KEDIP', 0.72),

    // Menentukan rasio mata terbuka kembali setelah berkedip; dipakai browser untuk menghitung satu kedipan selesai.
    'rasio_buka' => (float) env('LIVENESS_RASIO_BUKA', 0.88),

    // Menentukan simpangan minimal posisi hidung terhadap lebar wajah (0 = lurus, makin besar makin menoleh) agar dianggap menoleh; foto datar yang digeser atau diputar nyaris tidak mengubah nilai ini.
    'ambang_toleh' => (float) env('LIVENESS_AMBANG_TOLEH', 0.15),

    // Menentukan jarak sidik wajah maksimal antara wajah saat tantangan dan foto presensi agar dianggap orang yang sama; mencegah tantangan dikerjakan satu orang lalu foto diambil dari orang atau layar lain.
    // Nilai awal sama dengan FACE_AMBANG pada config/face.php.
    'ambang_cocok' => (float) env('LIVENESS_AMBANG_COCOK', 0.60),

    // Menentukan jumlah minimal frame kamera yang berisi wajah selama tantangan, serta rentang durasi tantangan (milidetik) yang dianggap wajar oleh server.
    // Nilai awal diturunkan dari 8 frame dan 1000 ms menjadi 3 frame dan 500 ms karena pemeriksaan di browser kini lebih cepat dan perangkat lambat tetap menghasilkan beberapa frame saja, sehingga karyawan yang langsung mengikuti arahan tidak salah ditolak.
    'min_frame' => (int) env('LIVENESS_MIN_FRAME', 3),
    'durasi_min_ms' => (int) env('LIVENESS_DURASI_MIN_MS', 500),
    'durasi_maks_ms' => (int) env('LIVENESS_DURASI_MAKS_MS', 300000),
];