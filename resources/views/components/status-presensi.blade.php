@props(['status'])
@php
    // Menentukan kelas warna badge berdasarkan status presensi.
    // Warna disesuaikan dengan LaporanController::WARNA agar konsisten antar halaman.
    $map = [
        'Hadir' => 'bg-[#e8f5e9] text-[#2e7d32]',
        'Terlambat' => 'bg-[#fff8e1] text-[#ff8f00]',
        'Izin' => 'bg-[#f3e5f5] text-[#7b1fa2]',
        'Sakit' => 'bg-[#e1f5fe] text-[#0277bd]',
        'Cuti' => 'bg-[#e8eaf6] text-[#3949ab]',
        'Libur' => 'bg-[#eceff1] text-[#455a64]',
        'Alpha' => 'bg-[#ffebee] text-[#c62828]',
        'Menunggu' => 'bg-warning-container text-warning',
        'Disetujui' => 'bg-success-container text-success',
        'Ditolak' => 'bg-error-container text-error',
    ];
    // Menentukan label tampilan berdasarkan status presensi tertentu.
    $label = [
        'Alpha' => 'Tidak Presensi',
    ];
    // Menentukan kelas warna akhir berdasarkan status yang dikenali atau default. Status "... Sebagian
    // Hari" (mis. "Izin Sebagian Hari", "Sakit Sebagian Hari") dipakai untuk baris presensi Izin/Sakit
    // yang sebenarnya berasal dari pengajuan berdurasi "Jam" yang disetujui sebelum karyawan sempat
    // presensi masuk; selalu memakai warna ungu yang sama terlepas dari jenisnya (Izin/Sakit), konsisten
    // dengan badge kedua "Izin/Sakit Sebagian Hari" pada halaman Detail Presensi. Status berawalan
    // "Libur " diikuti jenis liburnya (mis. "Libur Nasional", dipakai PresensiController::riwayat() untuk
    // baris "Libur Mendadak") selalu memakai warna abu-abu yang sama terlepas dari jenis liburnya.
    $class = match (true) {
        str_ends_with((string) $status, 'Sebagian Hari') => 'bg-[#f3e5f5] text-[#7b1fa2]',
        str_starts_with((string) $status, 'Libur') => 'bg-[#eceff1] text-[#455a64]',
        default => $map[$status] ?? 'bg-surface-container-high text-on-surface-variant',
    };
@endphp
<span class="inline-flex items-center px-2.5 py-1 rounded-full text-caption font-semibold {{ $class }}">{{ $label[$status] ?? $status }}</span>