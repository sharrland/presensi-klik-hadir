<?php

// Digunakan untuk menentukan pengaturan Face Recognition pada presensi, yaitu ambang kemiripan sidik wajah dan ambang deteksi foto identik.
return [
    // Menentukan ambang jarak sidik wajah: jarak <= ambang dianggap orang yang sama (Terverifikasi), sedangkan di atasnya Tidak Terverifikasi.
    // Makin kecil nilainya makin ketat (lebih banyak orang asli tertolak), makin besar makin longgar (lebih mudah dikecoh).
    // Hasil uji pada model yang dipakai: wajah orang yang sama berjarak sekitar 0,45-0,56 (pose/cahaya berbeda) dan orang berbeda >= 0,66, sehingga 0,60 adalah nilai awal yang aman; dapat diubah melalui FACE_AMBANG di berkas .env.
    'ambang' => (float) env('FACE_AMBANG', 0.60),

    // Menentukan batas jarak yang dianggap descriptor identik dengan foto referensi (kemungkinan disalin atau dikirim ulang), sehingga ditandai Tidak Terverifikasi.
    // Isi 0 untuk mematikan pemeriksaan ini; dapat diubah melalui FACE_AMBANG_IDENTIK di berkas .env.
    'ambang_identik' => (float) env('FACE_AMBANG_IDENTIK', 0.02),
];