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