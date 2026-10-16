// Digunakan untuk mengatur build Tailwind CSS lokal sehingga halaman tidak bergantung pada Tailwind Play CDN dan CSS tidak dikompilasi di browser.
// Menyimpan tema (warna, radius, spacing, dan tipografi) yang dipindahkan apa adanya dari public/assets/js/tailwind-config.js.
// Menghasilkan public/assets/css/tailwind.css melalui perintah npm install lalu npm run build:css, dan dijalankan ulang setiap kali class Tailwind baru dipakai pada view, JS, atau PHP.
// Memindai juga class pada string PHP di folder app karena dipakai untuk badge dan status.

// Menentukan konfigurasi tema Tailwind yang dipisahkan agar dapat digabungkan pada ekspor di bagian bawah.
const konfigurasi = {
    // Mengaktifkan mode gelap berbasis class (dark) sehingga tampilan gelap dikendalikan lewat class pada elemen.
    darkMode: "class",
    theme: {
        extend: {
            // Menentukan palet warna (surface, primary, secondary, tertiary, error, success, dan warning) beserta variannya yang dipakai pada antarmuka.
            colors: {
                "on-surface": "#1a1c1e", "on-tertiary-container": "#251431", "primary-fixed": "#d8e6ff",
                "secondary": "#535f70", "secondary-fixed-dim": "#bbc7db", "tertiary-container": "#f2daff",
                "surface-container-highest": "#e3e2e6", "secondary-container": "#d7e3f7", "secondary-fixed": "#d7e3f7",
                "on-background": "#1a1c1e", "inverse-surface": "#2f3033", "on-primary": "#ffffff",
                "on-tertiary-fixed-variant": "#523f5f", "background": "#fbfaff", "on-secondary-fixed": "#101c2b",
                "on-primary-container": "#001b4d", "on-secondary": "#ffffff", "tertiary-fixed": "#f2daff",
                "surface-container": "#eff0f4", "on-primary-fixed-variant": "#0044ac", "primary-container": "#d8e6ff",
                "surface": "#fbfaff", "surface-container-lowest": "#ffffff", "surface-container-low": "#f5f3f8",
                "on-surface-variant": "#43474e", "tertiary-fixed-dim": "#d6bee4", "surface-container-high": "#e9e8ec",
                "primary-fixed-dim": "#a9c7ff", "inverse-on-surface": "#f1f0f4", "outline-variant": "#c3c7cf",
                "tertiary": "#6b5778", "surface-variant": "#dfe2eb", "on-secondary-container": "#101c2b",
                "surface-dim": "#dbd9dd", "on-error-container": "#93000a", "inverse-primary": "#a9c7ff",
                "on-secondary-fixed-variant": "#3b4858", "on-error": "#ffffff", "on-tertiary": "#ffffff",
                "error": "#ba1a1a", "on-tertiary-fixed": "#251431", "outline": "#73777f", "on-primary-fixed": "#001b4d",
                "primary": "#0961d9", "error-container": "#ffdad6", "surface-bright": "#fbfaff", "surface-tint": "#0961d9",
                "success": "#2e7d32", "success-container": "#e8f5e9", "warning": "#b26a00", "warning-container": "#fff3e0"
            },
            // Menentukan ukuran sudut membulat (bawaan, lg, xl, dan full).
            borderRadius: { DEFAULT: "0.25rem", lg: "0.5rem", xl: "0.75rem", full: "9999px" },
            // Menentukan ukuran jarak khusus: padding kontainer, lebar sidebar (normal dan diciutkan), gutter, satuan dasar, dan jarak antar card.
            spacing: { container_padding: "24px", sidebar_width: "260px", sidebar_width_collapsed: "80px", gutter: "16px", base_unit: "8px", card_gap: "20px" },
            // Menentukan font Inter untuk setiap gaya teks (body, label, display, headline, dan caption).
            fontFamily: {
                "body-md": ["Inter"], "body-lg": ["Inter"], "label-md": ["Inter"],
                "display-lg": ["Inter"], "headline-sm": ["Inter"], "headline-md": ["Inter"], "caption": ["Inter"]
            },
            // Menentukan ukuran, tinggi baris, spasi huruf, dan ketebalan untuk setiap gaya teks.
            fontSize: {
                "body-md": ["14px", { lineHeight: "20px", fontWeight: "400" }],
                "body-lg": ["16px", { lineHeight: "24px", fontWeight: "400" }],
                "label-md": ["13px", { lineHeight: "18px", fontWeight: "600" }],
                "display-lg": ["36px", { lineHeight: "44px", letterSpacing: "-0.02em", fontWeight: "700" }],
                "headline-sm": ["20px", { lineHeight: "28px", fontWeight: "600" }],
                "headline-md": ["24px", { lineHeight: "32px", letterSpacing: "-0.01em", fontWeight: "600" }],
                "caption": ["12px", { lineHeight: "16px", fontWeight: "500" }]
            }
        }
    }
};

// Mengekspor konfigurasi Tailwind dengan menggabungkan tema, daftar file yang dipindai, dan plugin.
module.exports = {
    ...konfigurasi,
    // Menentukan file yang dipindai Tailwind untuk menemukan class yang dipakai: view Blade, file PHP pada folder app, dan skrip JavaScript publik.
    content: [
        './resources/views/**/*.blade.php',
        './app/**/*.php',
        './public/assets/js/app.js',
        './public/assets/js/face-verifier.js',
        './public/assets/js/presensi.js',
        './public/assets/js/sidebar.js',
        './public/assets/js/ui.js',
    ],
    // Mengaktifkan plugin @tailwindcss/forms untuk gaya dasar form dan @tailwindcss/container-queries untuk container query.
    plugins: [require('@tailwindcss/forms'), require('@tailwindcss/container-queries')],
};
