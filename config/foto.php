<?php

// Digunakan untuk menentukan pengaturan optimasi penyimpanan foto: ukuran dan kualitas foto yang disimpan, masa simpan sebelum foto diarsipkan, serta pagar pengaman perintah pembersihan otomatis.
// Seluruh nilai dapat diubah melalui berkas .env tanpa mengubah kode; angka di bawah adalah nilai awal yang disarankan.
return [
    // Menentukan apakah pembersihan (pengarsipan) foto otomatis dijalankan oleh jadwal; nilai awal false agar penghapusan pertama dilakukan sengaja oleh pengembang setelah cadangan dan simulasi.
    // Setelah yakin, ubah menjadi true pada .env (FOTO_ARSIP_AKTIF=true).
    'arsip_aktif' => (bool) env('FOTO_ARSIP_AKTIF', false),

    // Menentukan masa simpan (bulan) sebelum berkas foto diarsipkan: foto presensi biasa, foto presensi bertanda (dari galeri, mirip foto lama, wajah tidak terverifikasi, liveness tidak lolos, atau dikoreksi admin), dan bukti izin/sakit/cuti.
    // Data rekap (status, jam, hasil wajah, liveness, phash) tetap tersimpan permanen walaupun berkas fotonya diarsipkan.
    'retensi_bulan_normal' => (int) env('FOTO_RETENSI_NORMAL', 3),
    'retensi_bulan_bertanda' => (int) env('FOTO_RETENSI_BERTANDA', 12),
    'retensi_bulan_bukti' => (int) env('FOTO_RETENSI_BUKTI', 12),

    // Menentukan batas bawah masa simpan (bulan) agar salah ketik pada .env tidak menghapus foto yang masih baru.
    'retensi_minimal_bulan' => 1,

    // Menentukan jumlah berkas maksimal yang diarsipkan dalam satu kali jalan sebagai pagar pengaman terhadap salah konfigurasi atau bug.
    'maks_berkas_per_jalan' => (int) env('FOTO_MAKS_BERKAS_PER_JALAN', 2000),

    // Menentukan selang (hari) antar pembersihan terjadwal dan batas hari sejak pembersihan terakhir sebelum kartu informasi di halaman Riwayat Presensi berubah menjadi peringatan.
    'interval_hari' => 7,
    'peringatan_hari' => (int) env('FOTO_PERINGATAN_HARI', 10),

    // Menentukan ukuran foto presensi yang disimpan: sisi terpanjang (piksel), kualitas JPEG (1-100), dan ukuran target (KB) di atas mana foto dikompres ulang oleh server.
    'sisi_presensi' => (int) env('FOTO_SISI_PRESENSI', 800),
    'mutu_presensi' => (int) env('FOTO_MUTU_PRESENSI', 72),
    'target_presensi_kb' => (int) env('FOTO_TARGET_PRESENSI_KB', 100),

    // Menentukan ukuran gambar bukti izin yang disimpan; lebih besar daripada foto presensi agar tulisan pada surat atau resep tetap terbaca.
    'sisi_bukti' => (int) env('FOTO_SISI_BUKTI', 1400),
    'mutu_bukti' => (int) env('FOTO_MUTU_BUKTI', 78),
    'target_bukti_kb' => (int) env('FOTO_TARGET_BUKTI_KB', 700),
];
