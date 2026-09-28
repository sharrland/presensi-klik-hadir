// Digunakan untuk menampung seluruh komponen Alpine yang khusus dipakai pada form-form terkait presensi (izin, hari libur, jam berjalan, lokasi radius, dan presensi masuk/pulang).
document.addEventListener('alpine:init', () => {
    // Digunakan untuk mengelola form Pengajuan Izin: menghitung jumlah hari secara langsung dari tanggal mulai/selesai, menampilkan/menyembunyikan kolom jam mulai/selesai sesuai Durasi, dan mengembalikan Durasi ke "Hari" bila Jenis diganti ke Cuti.
    Alpine.data('izinForm', (mulaiAwal = '', selesaiAwal = '', jenisAwal = '', durasiAwal = '') => ({
        mulai: mulaiAwal,
        selesai: selesaiAwal,
        jenis: jenisAwal,
        durasi: durasiAwal,
        buktiNama: '',
        // Menandai apakah bukti lama (yang sudah tersimpan sebelumnya) ditandai untuk dihapus. Hanya dipakai pada form
        // Edit Ajuan Izin ketika karyawan mengklik tombol "x" pada bukti lama tanpa memilih file baru.
        buktiDihapus: false,
        // Menghitung jumlah hari pengajuan berdasarkan selisih tanggal mulai dan tanggal selesai yang dipilih pengguna.
        get jumlahHari() {
            // Memastikan tanggal mulai dan tanggal selesai sudah terisi sebelum jumlah hari dihitung.
            if (!this.mulai || !this.selesai) return null;
            const a = new Date(this.mulai);
            const b = new Date(this.selesai);
            const diff = Math.round((b - a) / (1000 * 60 * 60 * 24)) + 1;
            return diff > 0 ? diff : null;
        },
        // Menentukan apakah durasi pengajuan yang dipilih berupa "Beberapa Jam".
        get isJam() {
            return this.durasi === 'Jam';
        },
        // Menentukan apakah jenis pengajuan yang dipilih adalah Cuti.
        get isCuti() {
            return this.jenis === 'Cuti';
        },
        // Menangani kondisi ketika Jenis diganti ke Cuti, dengan mengembalikan Durasi ke "Hari" karena "Beberapa Jam" hanya berlaku untuk Izin/Sakit.
        onJenisBerubah() {
            if (this.isCuti) this.durasi = 'Hari';
        },
    }));

    // Digunakan untuk mengelola form Tambah/Edit Hari Libur: menampilkan kolom yang relevan sesuai Pola Libur (Tanggal Tertentu/Hari Mingguan). Untuk pola Hari Mingguan, kolom "Sampai Tanggal" selalu tampil dan bersifat opsional (kosong berarti berlaku terus-menerus).
    Alpine.data('hariLiburForm', (polaAwal = 'tanggal_tertentu') => ({
        pola: polaAwal || 'tanggal_tertentu',
        // Menentukan apakah pola libur yang dipilih adalah Tanggal Tertentu.
        get isTanggalTertentu() {
            return this.pola === 'tanggal_tertentu';
        },
        // Menentukan apakah pola libur yang dipilih adalah Hari Mingguan.
        get isHariMingguan() {
            return this.pola === 'hari_mingguan';
        },
    }));

    // Digunakan untuk menampilkan jam berjalan (live clock) secara real-time pada halaman Presensi milik karyawan.
    Alpine.data('liveClock', () => ({
        now: '',
        // Digunakan untuk memulai dan memperbarui tampilan jam setiap detik.
        init() {
            // Menampilkan waktu saat ini dalam format jam:menit:detik dengan pemisah titik dua (:), bukan format
            // default locale id-ID yang memakai titik (.) sebagai pemisah.
            const dua = (angka) => String(angka).padStart(2, '0');
            const tick = () => {
                const sekarang = new Date();
                this.now = `${dua(sekarang.getHours())}:${dua(sekarang.getMinutes())}:${dua(sekarang.getSeconds())}`;
            };
            tick();
            setInterval(tick, 1000);
        },
    }));

    // Digunakan untuk mengelola peta Leaflet dengan marker yang dapat digeser pada halaman Pengaturan Presensi > Radius Lokasi, agar kolom latitude/longitude tetap sinkron dengan posisi marker.
    Alpine.data('pengaturanLokasi', (latAwal, lonAwal, radiusAktifAwal = '1') => ({
        latitude: String(latAwal),
        longitude: String(lonAwal),
        radiusAktif: radiusAktifAwal,
        map: null,
        marker: null,
        // Digunakan untuk menyiapkan peta lokasi saat komponen dimuat, serta memantau perubahan status aktif/nonaktif fitur radius lokasi.
        init() {
            this.$nextTick(() => {
                // Menangani kondisi ketika fitur radius lokasi aktif, peta langsung disiapkan.
                if (this.radiusAktif === '1') this.setupPeta();
            });
            // Menangani kondisi ketika status radius lokasi diaktifkan setelah komponen dimuat, peta disiapkan atau ukurannya disesuaikan ulang.
            this.$watch('radiusAktif', (nilai) => {
                if (nilai === '1') {
                    this.$nextTick(() => {
                        if (!this.map) this.setupPeta();
                        else this.map.invalidateSize();
                    });
                }
            });
        },
        // Digunakan untuk menginisialisasi peta Leaflet beserta marker lokasi presensi, termasuk menangani klik dan geser marker pada peta.
        setupPeta() {
            const el = document.getElementById('peta-lokasi');
            // Memastikan elemen peta tersedia, library Leaflet sudah dimuat, dan peta belum pernah diinisialisasi sebelumnya.
            if (!el || typeof L === 'undefined' || this.map) return;

            const lat = parseFloat(this.latitude) || -6.966667;
            const lon = parseFloat(this.longitude) || 110.416664;

            // Menentukan level zoom yang cukup dekat agar toko/bangunan di sekitar titik presensi ikut terlihat pada peta.
            this.map = L.map(el).setView([lat, lon], 18);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors',
                maxZoom: 19,
            }).addTo(this.map);

            // Menentukan URL ikon marker secara eksplisit (bukan mengandalkan deteksi otomatis Leaflet
            // dari lokasi leaflet.css). Tanpa ini, di beberapa kondisi CDN gambar marker gagal
            // ditemukan dan tampil sebagai ikon gambar rusak/patah di peta.
            if (L.Icon && L.Icon.Default) {
                delete L.Icon.Default.prototype._getIconUrl;
                L.Icon.Default.mergeOptions({
                    iconRetinaUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon-2x.png',
                    iconUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon.png',
                    shadowUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png',
                });
            }

            this.marker = L.marker([lat, lon], { draggable: true }).addTo(this.map);
            // Menangani kondisi ketika marker selesai digeser, koordinat lokasi diperbarui sesuai posisi baru marker.
            this.marker.on('dragend', () => this.setTitik(this.marker.getLatLng()));
            // Menangani kondisi ketika peta diklik, marker dipindahkan ke titik yang diklik dan koordinat lokasi diperbarui.
            this.map.on('click', (e) => {
                this.marker.setLatLng(e.latlng);
                this.setTitik(e.latlng);
            });
        },
        // Menentukan nilai latitude/longitude berdasarkan posisi marker pada peta, dibulatkan hingga enam angka desimal.
        setTitik(latlng) {
            this.latitude = latlng.lat.toFixed(6);
            this.longitude = latlng.lng.toFixed(6);
        },
        // Digunakan untuk memindahkan marker dan peta mengikuti koordinat yang diketik manual oleh admin pada kolom Latitude/Longitude, selama koordinat tsb valid.
        pindahDariInput() {
            const lat = parseFloat(this.latitude);
            const lon = parseFloat(this.longitude);
            // Memastikan koordinat yang diketik berupa angka valid dan berada dalam rentang latitude/longitude yang sah sebelum peta dipindahkan.
            if (Number.isNaN(lat) || Number.isNaN(lon) || lat < -90 || lat > 90 || lon < -180 || lon > 180) return;
            // Memastikan peta dan marker sudah siap sebelum posisinya diubah.
            if (!this.map || !this.marker) return;

            this.marker.setLatLng([lat, lon]);
            this.map.setView([lat, lon], this.map.getZoom());
        },
    }));

    // Digunakan untuk mengelola form Presensi Masuk/Pulang karyawan: mengambil koordinat GPS (bila radius lokasi aktif) dan mengambil foto selfie langsung dari kamera (bila fitur foto selfie aktif) sebelum form dikirim.
    Alpine.data('presensiForm', (radiusAktif = false, fotoAktif = false, galeriAktif = true) => ({
        radiusAktif,
        fotoAktif,
        // Menentukan apakah tombol "Pilih dari Galeri" ditampilkan - dikirim dari server berdasarkan
        // Karyawan::bolehGaleri(). Server TETAP memvalidasi ulang ini (lihat PresensiController), jadi
        // menyembunyikan tombol di sini murni untuk pengalaman pengguna, bukan satu-satunya pertahanan.
        galeriAktif,
        latitude: '',
        longitude: '',
        // Akurasi lokasi (meter) yang dilaporkan browser (pos.coords.accuracy), dikirim ke server sebagai
        // sinyal tambahan validasi radius - lihat PresensiController::validasiLokasiFoto().
        accuracy: '',
        lokasiStatus: radiusAktif ? 'mencari' : 'nonaktif', // mencari | siap | gagal | nonaktif
        lokasiPesan: '',
        fotoPreview: null,
        // Menandai asal foto ('kamera' dari getUserMedia() live, atau 'galeri' dari input file) - dikirim
        // ke server untuk dicatat sebagai jejak audit, lihat kolom sumber_foto_masuk/pulang.
        sumberFoto: '',
        kameraAktif: false,
        kameraError: '',
        stream: null,
        // Menentukan status pengiriman form, dipakai untuk menonaktifkan tombol submit dan menampilkan status "Memproses..." agar karyawan tidak menekan tombol berulang kali saat unggah foto berjalan lambat.
        mengirim: false,
        // Digunakan untuk menyiapkan pengambilan lokasi GPS saat komponen dimuat, serta menghentikan kamera bila pengguna meninggalkan halaman saat proses pengambilan foto berlangsung.
        init() {
            if (this.radiusAktif) this.ambilLokasi();
            // Menangani kondisi ketika pengguna meninggalkan halaman, kamera yang masih aktif dihentikan.
            window.addEventListener('beforeunload', () => this.tutupKamera());
        },
        // Mengambil koordinat lokasi GPS perangkat pengguna melalui geolocation browser, dan memperbarui status keberhasilan/kegagalannya.
        ambilLokasi() {
            // Memastikan perangkat/browser mendukung fitur geolocation sebelum lokasi diambil.
            if (!navigator.geolocation) {
                this.lokasiStatus = 'gagal';
                this.lokasiPesan = 'Perangkat/browser ini tidak mendukung lokasi GPS.';
                return;
            }

            this.lokasiStatus = 'mencari';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.latitude = pos.coords.latitude;
                    this.longitude = pos.coords.longitude;
                    this.accuracy = pos.coords.accuracy;
                    this.lokasiStatus = 'siap';
                },
                () => {
                    this.lokasiStatus = 'gagal';
                    this.lokasiPesan = 'Gagal mengambil lokasi. Aktifkan izin lokasi di browser, lalu coba lagi.';
                },
                { enableHighAccuracy: true, timeout: 10000 }
            );
        },
        // Menentukan apakah form sudah boleh dikirim, yaitu ketika lokasi (jika diwajibkan) sudah siap dan foto (jika diwajibkan) sudah tersedia.
        get bisaSubmit() {
            const lokasiSiap = !this.radiusAktif || this.lokasiStatus === 'siap';
            const fotoSiap = !this.fotoAktif || !!this.fotoPreview;

            return lokasiSiap && fotoSiap;
        },
        // Digunakan untuk membuka akses kamera depan perangkat melalui getUserMedia, agar karyawan dapat mengambil foto selfie langsung untuk presensi.
        async bukaKamera() {
            this.kameraError = '';

            // Memastikan browser mendukung akses kamera langsung sebelum kamera dibuka.
            if (!navigator.mediaDevices?.getUserMedia) {
                this.kameraError = 'Browser ini tidak mendukung akses kamera langsung. Silakan pilih foto dari galeri.';
                return;
            }

            try {
                this.stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'user' },
                    audio: false,
                });
                this.kameraAktif = true;
                this.$nextTick(() => {
                    if (this.$refs.video) this.$refs.video.srcObject = this.stream;
                });
            } catch (e) {
                // Menangani kondisi ketika akses kamera ditolak atau gagal, menampilkan pesan alternatif untuk memilih foto dari galeri.
                this.kameraError = 'Tidak bisa mengakses kamera. Izinkan akses kamera di browser, atau pilih foto dari galeri.';
            }
        },
        // Digunakan untuk menghentikan stream kamera yang sedang aktif.
        tutupKamera() {
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;
            this.kameraAktif = false;
        },
        // Digunakan untuk mengambil foto selfie dari frame video kamera yang sedang berjalan, lalu menyimpannya sebagai file gambar.
        ambilFoto() {
            const video = this.$refs.video;
            // Memastikan elemen video tersedia dan sudah memiliki dimensi gambar sebelum foto diambil.
            if (!video || !video.videoWidth) return;

            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            const ctx = canvas.getContext('2d');
            // Menentukan pembalikan arah gambar (flip horizontal) agar foto yang tersimpan sesuai arah sebenarnya, karena tampilan video di layar sudah dibalik secara visual seperti cermin melalui CSS.
            ctx.translate(canvas.width, 0);
            ctx.scale(-1, 1);
            ctx.drawImage(video, 0, 0);

            canvas.toBlob((blob) => {
                // Memastikan proses pengambilan gambar dari kamera berhasil menghasilkan data foto sebelum disimpan.
                if (!blob) return;
                this.setFoto(new File([blob], 'selfie-presensi.jpg', { type: 'image/jpeg' }));
                this.sumberFoto = 'kamera';
                this.tutupKamera();
            }, 'image/jpeg', 0.9);
        },
        // Menangani kondisi ketika karyawan memilih foto secara manual dari galeri perangkat.
        onFilePicked(event) {
            const file = event.target.files?.[0];
            if (file) {
                this.setFoto(file);
                this.sumberFoto = 'galeri';
            }
        },
        // Menyimpan file foto (dari kamera atau galeri) ke input file sesungguhnya agar ikut terkirim bersama form, sekaligus menampilkan pratinjaunya.
        setFoto(file) {
            // Menyalin file yang diambil/dipilih ke input type=file yang sesungguhnya, agar ikut terkirim seperti upload file biasa.
            const dt = new DataTransfer();
            dt.items.add(file);
            if (this.$refs.inputFoto) this.$refs.inputFoto.files = dt.files;

            const reader = new FileReader();
            reader.onload = (e) => { this.fotoPreview = e.target.result; };
            reader.readAsDataURL(file);
        },
        // Digunakan untuk menghapus pratinjau foto yang sudah diambil, agar karyawan dapat mengambil ulang foto presensi.
        ulangiFoto() {
            this.fotoPreview = null;
            this.sumberFoto = '';
            if (this.$refs.inputFoto) this.$refs.inputFoto.value = '';
        },
    }));
});