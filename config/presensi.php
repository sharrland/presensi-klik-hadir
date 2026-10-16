<?php

// Digunakan untuk menentukan kebijakan pengajuan Izin/Sakit/Cuti; semua nilai dapat diubah tanpa mengubah kode (atau melalui variabel .env yang disebutkan).
return [

    // Menentukan jatah Cuti per tahun kalender (hari); pengajuan Cuti (durasi Hari) ditolak bila total hari Cuti berstatus Menunggu/Disetujui pada tahun yang sama melebihi jatah ini.
    // Isi 0 atau null untuk menonaktifkan pembatasan; dapat diubah melalui PRESENSI_JATAH_CUTI di berkas .env.
    'jatah_cuti_tahunan' => env('PRESENSI_JATAH_CUTI', 12),

    // Menentukan batas mundur (hari ke belakang dari hari ini) untuk tanggal mulai pengajuan per jenis; 0 berarti tidak boleh tanggal lampau.
    // Sakit diberi kelonggaran karena surat sakit sering baru diurus setelah kejadian; hapus jenis dari daftar (atau isi null) agar tidak dibatasi.
    'maks_mundur_hari' => [
        'Sakit' => 7,
        'Izin' => 0,
        'Cuti' => 0,
    ],

    // Menentukan jenis pengajuan yang wajib mengisi alasan, yaitu Izin dan Cuti.
    'alasan_wajib' => ['Izin', 'Cuti'],

];