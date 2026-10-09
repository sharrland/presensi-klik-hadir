<?php

// Pengaturan Face Recognition.
return [
    // Ambang jarak sidik wajah: jarak <= ambang dianggap orang yang SAMA (Terverifikasi), di atasnya Tidak Terverifikasi.
    // Makin kecil makin ketat (lebih banyak orang asli tertolak); makin besar makin longgar (lebih mudah dikecoh).
    // Hasil uji pada model yang dipakai: wajah orang yang sama berjarak sekitar 0,45-0,56 (pose/cahaya berbeda), orang
    // berbeda >= 0,66, sehingga 0,60 adalah nilai awal yang aman. Dapat diubah lewat FACE_AMBANG di berkas .env.
    'ambang' => (float) env('FACE_AMBANG', 0.60),
];