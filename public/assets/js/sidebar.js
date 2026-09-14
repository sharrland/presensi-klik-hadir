// Digunakan untuk mendefinisikan komponen Alpine sidebar: mode desktop yang dapat diciutkan (collapsed) dengan status tersimpan di localStorage, dan mode mobile berupa drawer yang dibuka/ditutup terpisah dari status desktop.
document.addEventListener('alpine:init', () => {
    Alpine.data('sidebarState', (initialGroups) => ({
        collapsed: localStorage.getItem('kv_sidebar_collapsed') === '1',
        mobileOpen: false,
        groups: initialGroups,

        // Menentukan status ciutkan/lebarkan sidebar pada tampilan desktop, sekaligus menyimpannya ke localStorage agar tetap konsisten saat halaman dimuat ulang.
        toggleSidebar() {
            this.collapsed = !this.collapsed;
            localStorage.setItem('kv_sidebar_collapsed', this.collapsed ? '1' : '0');
            // Menangani kondisi ketika sidebar diciutkan, seluruh grup submenu yang sedang terbuka ikut ditutup.
            if (this.collapsed) {
                for (const key in this.groups) this.groups[key] = false;
            }
        },

        // Menentukan status buka/tutup salah satu grup submenu pada sidebar, sekaligus melebarkan kembali sidebar jika sebelumnya sedang diciutkan.
        toggleGroup(name) {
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