// Digunakan untuk mendefinisikan komponen Alpine sidebarState: mode desktop yang dapat diciutkan (collapsed) dengan status tersimpan di localStorage, serta mode mobile berupa drawer yang dibuka/ditutup terpisah dari status desktop.
document.addEventListener('alpine:init', () => {
    Alpine.data('sidebarState', (initialGroups) => ({
        // Mengambil status sidebar diciutkan dari localStorage (kv_sidebar_collapsed) agar kondisi terakhir tetap konsisten saat halaman dimuat.
        collapsed: localStorage.getItem('kv_sidebar_collapsed') === '1',
        mobileOpen: false,
        // Menyimpan status buka/tutup setiap grup submenu berdasarkan data awal yang dikirim saat komponen dibuat.
        groups: initialGroups,

        // Menentukan status ciutkan/lebarkan sidebar pada tampilan desktop, sekaligus menyimpannya ke localStorage agar tetap konsisten saat halaman dimuat ulang.
        toggleSidebar() {
            this.collapsed = !this.collapsed;
            localStorage.setItem('kv_sidebar_collapsed', this.collapsed ? '1' : '0');
            // Menangani kondisi ketika sidebar diciutkan dengan menutup seluruh grup submenu yang sedang terbuka.
            if (this.collapsed) {
                for (const key in this.groups) this.groups[key] = false;
            }
        },

        // Menentukan status buka/tutup salah satu grup submenu, sekaligus melebarkan kembali sidebar bila sebelumnya sedang diciutkan.
        toggleGroup(name) {
            // Menangani kondisi ketika sidebar sedang diciutkan dengan melebarkannya kembali dan menyimpan statusnya sebelum grup submenu dibuka.
            if (this.collapsed) {
                this.collapsed = false;
                localStorage.setItem('kv_sidebar_collapsed', '0');
            }
            this.groups[name] = !this.groups[name];
        },

        // Digunakan untuk membuka sidebar dalam bentuk drawer pada tampilan mobile.
        openMobile() {
            this.mobileOpen = true;
        },

        // Digunakan untuk menutup sidebar drawer pada tampilan mobile.
        closeMobile() {
            this.mobileOpen = false;
        },
    }));
});