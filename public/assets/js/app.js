// Digunakan untuk menampung fungsi dan event handler JS inti aplikasi (toast notifikasi dan konfirmasi form) yang dipakai di seluruh halaman, termasuk halaman tamu.
// Menampilkan pesan notifikasi (toast) SweetAlert2 di pojok kanan atas berdasarkan jenis dan pesan yang dikirim dari server; pesan error tampil sedikit lebih lama dibandingkan jenis lainnya.
function showToast(type, message) {
    // Menampilkan dialog konfirmasi penghapusan data kepada pengguna.
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: type,
        title: message,
        showConfirmButton: false,
        timer: type === 'error' ? 3500 : 3000,
        timerProgressBar: true,
    });
}

// Menangani konfirmasi sebelum submit untuk form berkelas "js-confirm-delete" dengan menampilkan dialog SweetAlert2 sebelum data benar-benar dihapus; teks dialog dapat disesuaikan melalui atribut data-confirm-text.
document.addEventListener('submit', function (e) {
    const form = e.target;
    // Memastikan event hanya diproses untuk form yang ditandai sebagai aksi hapus.
    if (!form.classList || !form.classList.contains('js-confirm-delete')) return;
    e.preventDefault();
    // Menampilkan dialog konfirmasi aksi dengan judul, teks, ikon, dan warna tombol sesuai atribut data-confirm-* pada form, atau nilai bawaan bila atribut tidak diisi.
    Swal.fire({
        title: 'Yakin ingin menghapus?',
        text: form.dataset.confirmText || 'Data yang dihapus tidak dapat dikembalikan.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ba1a1a',
        cancelButtonColor: '#73777f',
        confirmButtonText: 'Ya, hapus',
        cancelButtonText: 'Batal',
    }).then((result) => {
        // Menangani kondisi ketika pengguna menekan tombol konfirmasi dengan mengirim form (submit) untuk memproses penghapusan.
        if (result.isConfirmed) form.submit();
    });
});

// Menangani konfirmasi sebelum submit untuk form berkelas "js-confirm-action", dipakai pada aksi penting selain hapus (misalnya menyetujui/menolak pengajuan izin atau menyimpan koreksi presensi), dengan judul, pesan, ikon, dan warna tombol yang dapat disesuaikan melalui atribut data-confirm-*.
document.addEventListener('submit', function (e) {
    const form = e.target;
    // Memastikan event hanya diproses untuk form yang ditandai membutuhkan konfirmasi aksi.
    if (!form.classList || !form.classList.contains('js-confirm-action')) return;
    e.preventDefault();
    Swal.fire({
        title: form.dataset.confirmTitle || 'Yakin ingin melanjutkan?',
        text: form.dataset.confirmText || '',
        icon: form.dataset.confirmIcon || 'question',
        showCancelButton: true,
        confirmButtonColor: form.dataset.confirmColor || '#0961d9',
        cancelButtonColor: '#73777f',
        confirmButtonText: form.dataset.confirmButtonText || 'Ya, lanjutkan',
        cancelButtonText: 'Batal',
    }).then((result) => {
        // Menangani kondisi ketika pengguna menekan tombol konfirmasi dengan mengirim form (submit) untuk melanjutkan aksi.
        if (result.isConfirmed) form.submit();
    });
});

// Menangani halaman yang dibuka kembali lewat tombol Back/Forward browser agar tidak menampilkan isian lama atau status usang, dengan paling banyak SATU kali pemuatan, di seluruh halaman termasuk halaman tamu.
// Header no-store (lihat SecureHeaders) sudah membuat browser mengambil halaman baru dari server saat Back ditekan, sehingga memuat ulang lagi di sini hanya membuat halaman berkedip dua kali.

// Mengosongkan isian form POST yang dipulihkan browser; form yang memakai x-model (Alpine) dilewati karena nilainya dikelola Alpine, dan form GET (filter) dilewati karena nilainya mengikuti URL.
function bersihkanFormPulihan() {
    document.querySelectorAll('form').forEach(function (form) {
        if (form.method !== 'post' || form.querySelector('[x-model]')) return;
        form.reset();
    });
}

window.addEventListener('pageshow', function (e) {
    // Menangani halaman yang dipulihkan dari back/forward cache (persisted): isinya adalah salinan lama sehingga halaman disembunyikan dahulu lalu dimuat ulang satu kali agar tidak terlihat berkedip; setelah dimuat ulang jenis navigasinya menjadi reload sehingga tidak terjadi perulangan.
    if (e.persisted) {
        document.documentElement.style.visibility = 'hidden';
        window.location.reload();
        return;
    }

    // Menangani halaman yang dibuka lewat Back/Forward tanpa cache: halaman sudah diambil baru dari server (termasuk hasil pengalihan, misalnya dari login ke dashboard) sehingga cukup mengosongkan isian form yang dipulihkan browser tanpa memuat ulang.
    const navigasi = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0]) || null;
    if (navigasi && navigasi.type === 'back_forward') {
        bersihkanFormPulihan();
        // Mengulangi pada putaran berikutnya karena sebagian browser memulihkan isian form setelah pageshow.
        setTimeout(bersihkanFormPulihan, 0);
    }
});