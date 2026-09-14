// Digunakan untuk menampung fungsi dan event handler JS inti aplikasi (toast notifikasi dan konfirmasi form) yang dipakai di seluruh halaman.

// Menampilkan pesan notifikasi (toast) SweetAlert2 di pojok kanan atas, berdasarkan jenis dan pesan yang dikirim dari server.
function showToast(type, message) {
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

// Menangani konfirmasi sebelum submit untuk form berclass "js-confirm-delete", menampilkan dialog SweetAlert2 sebelum data benar-benar dihapus.
document.addEventListener('submit', function (e) {
    const form = e.target;
    // Memastikan event ini hanya diproses untuk form yang memang ditandai sebagai aksi hapus.
    if (!form.classList || !form.classList.contains('js-confirm-delete')) return;
    e.preventDefault();
    // Menampilkan pesan konfirmasi penghapusan data kepada pengguna.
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
        // Menangani kondisi ketika pengguna menekan tombol konfirmasi, sehingga form dikirim (submit) untuk memproses penghapusan.
        if (result.isConfirmed) form.submit();
    });
});

// Menangani konfirmasi sebelum submit untuk form berclass "js-confirm-action", dipakai pada aksi penting selain hapus (misalnya menyetujui/menolak pengajuan izin), dengan judul/pesan/ikon/warna yang dapat disesuaikan lewat atribut data-confirm-*.
document.addEventListener('submit', function (e) {
    const form = e.target;
    // Memastikan event ini hanya diproses untuk form yang memang ditandai membutuhkan konfirmasi aksi.
    if (!form.classList || !form.classList.contains('js-confirm-action')) return;
    e.preventDefault();
    // Menampilkan pesan konfirmasi aksi kepada pengguna, dengan judul, teks, dan warna tombol sesuai data yang dikirim dari form.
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
        // Menangani kondisi ketika pengguna menekan tombol konfirmasi, sehingga form dikirim (submit) untuk melanjutkan aksi.
        if (result.isConfirmed) form.submit();
    });
});