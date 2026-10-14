<?php

// Kebijakan pengajuan Izin/Sakit/Cuti. Semua nilai dapat diubah tanpa mengubah kode (atau lewat variabel .env yang disebutkan).
return [

    // Jatah Cuti per tahun kalender (hari). Pengajuan Cuti (durasi Hari) ditolak bila total hari Cuti berstatus Menunggu/Disetujui
    // pada tahun yang sama melebihi jatah ini. Isi 0 atau null untuk menonaktifkan pembatasan.
    'jatah_cuti_tahunan' => env('PRESENSI_JATAH_CUTI', 12),

    // Batas mundur (hari ke belakang dari hari ini) untuk TANGGAL MULAI pengajuan, per jenis. 0 = tidak boleh tanggal lampau.
    // Sakit diberi kelonggaran karena surat sakit sering baru diurus setelah kejadian. Hilangkan jenis dari daftar (atau isi null)
    // agar tidak dibatasi.
    'maks_mundur_hari' => [
        'Sakit' => 7,
        'Izin' => 0,
        'Cuti' => 0,
    ],

    // Jenis pengajuan yang wajib mengisi alasan.
    'alasan_wajib' => ['Izin', 'Cuti'],

];