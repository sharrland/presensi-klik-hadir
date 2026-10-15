// Digunakan untuk menampung seluruh komponen Alpine yang khusus dipakai pada form-form terkait presensi (izin, hari libur, jam berjalan, lokasi radius, dan presensi masuk/pulang).
document.addEventListener('alpine:init', () => {
    // Digunakan untuk mengelola form Pengajuan Izin: menghitung jumlah hari secara langsung dari tanggal mulai/selesai, menampilkan/menyembunyikan kolom jam mulai/selesai sesuai Durasi, dan mengembalikan Durasi ke "Hari" bila Jenis diganti ke Cuti.
    Alpine.data('izinForm', (mulaiAwal = '', selesaiAwal = '', jenisAwal = '', durasiAwal = '', buktiLamaJumlah = 0, hapusLamaAwal = [], batasPerFile = 5 * 1024 * 1024, batasTotal = 15 * 1024 * 1024) => ({
        mulai: mulaiAwal,
        selesai: selesaiAwal,
        jenis: jenisAwal,
        durasi: durasiAwal,
        // Batas bukti: maksimal 3 gambar JPG/PNG per pengajuan, masing-masing maksimal 5MB.
        maksBukti: 3,
        // Batas ukuran per gambar dan total unggahan mengikuti konfigurasi server (dikirim dari Blade), supaya tidak ada gambar
        // yang lolos pengecekan browser tetapi ditolak server.
        maksUkuranBukti: batasPerFile,
        maksTotalBukti: batasTotal,
        // Penanda proses pengecilan gambar sedang berjalan; tombol simpan dinonaktifkan agar form tidak terkirim setengah jadi.
        memproses: false,
        // Daftar gambar BARU yang dipilih (objek File), disinkronkan ke <input type="file" multiple> lewat DataTransfer
        // supaya karyawan bisa menambah gambar satu per satu dan menghapus salah satunya tanpa memilih ulang semuanya.
        berkas: [],
        // Pesan kesalahan sisi klien untuk pemilihan bukti (format/ukuran/jumlah); validasi sebenarnya tetap di server.
        buktiError: '',
        // Jumlah bukti lama yang sudah tersimpan (hanya form Edit) dan daftar urutan bukti lama yang ditandai untuk dihapus.
        buktiLamaJumlah: buktiLamaJumlah,
        hapusLama: Array.isArray(hapusLamaAwal) ? [...hapusLamaAwal] : [],
        // Menghitung sisa slot gambar: batas maksimal dikurangi bukti lama yang dipertahankan dan gambar baru yang dipilih.
        get sisaSlotBukti() {
            return this.maksBukti - (this.buktiLamaJumlah - this.hapusLama.length) - this.berkas.length;
        },
        // Menambahkan gambar yang baru dipilih ke daftar (hanya JPG/PNG, tanpa duplikat, dan tidak melebihi sisa slot). Gambar
        // yang besar dikecilkan dulu di browser (foto HP umumnya 3-8MB) agar muat dalam batas server dan unggahan lebih cepat.
        async tambahBukti(event) {
            this.buktiError = '';
            this.memproses = true;
            const dipilih = Array.from(event.target.files);
            try {
                for (const f of dipilih) {
                    const gambarValid = ['image/jpeg', 'image/png'].includes(f.type) || /\.(jpe?g|png)$/i.test(f.name);
                    if (!gambarValid) { this.buktiError = 'Bukti hanya boleh berformat gambar JPG atau PNG.'; continue; }
                    if (this.berkas.some(b => b.__asal === f.name + f.size + f.lastModified)) continue;
                    if (this.sisaSlotBukti <= 0) { this.buktiError = 'Bukti maksimal ' + this.maksBukti + ' gambar.'; break; }
                    const hasil = await this.kecilkanGambar(f);
                    if (hasil.size > this.maksUkuranBukti) { this.buktiError = 'Gambar terlalu besar (maksimal ' + this.formatUkuran(this.maksUkuranBukti) + ' per gambar): ' + f.name; continue; }
                    const totalBaru = this.berkas.reduce((n, b) => n + b.size, 0) + hasil.size;
                    if (totalBaru > this.maksTotalBukti) { this.buktiError = 'Total ukuran gambar terlalu besar (maksimal ' + this.formatUkuran(this.maksTotalBukti) + '). Kurangi jumlah gambar.'; continue; }
                    this.berkas.push(hasil);
                }
            } finally {
                this.memproses = false;
                this.sinkronkanBukti();
            }
        },
        // Mengecilkan gambar (sisi terpanjang maks 1600px, JPEG) hingga di bawah batas ukuran per gambar. Gambar yang sudah kecil
        // dibiarkan apa adanya. Bila gambar tidak bisa diproses di browser, file asli dikembalikan dan diperiksa batas ukurannya.
        async kecilkanGambar(file) {
            const target = Math.min(this.maksUkuranBukti * 0.9, 2.5 * 1024 * 1024);
            const tandai = (berkas) => { berkas.__asal = file.name + file.size + file.lastModified; return berkas; };
            if (file.size <= Math.min(target, 800 * 1024)) return tandai(file);
            try {
                const bmp = await createImageBitmap(file);
                let skala = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
                let mutu = 0.82;
                let blob = null;
                for (let percobaan = 0; percobaan < 8; percobaan++) {
                    const kanvas = document.createElement('canvas');
                    kanvas.width = Math.max(1, Math.round(bmp.width * skala));
                    kanvas.height = Math.max(1, Math.round(bmp.height * skala));
                    const ctx = kanvas.getContext('2d');
                    ctx.fillStyle = '#fff';
                    ctx.fillRect(0, 0, kanvas.width, kanvas.height);
                    ctx.drawImage(bmp, 0, 0, kanvas.width, kanvas.height);
                    blob = await new Promise(res => kanvas.toBlob(res, 'image/jpeg', mutu));
                    if (blob && blob.size <= target) break;
                    mutu = Math.max(0.45, mutu - 0.1);
                    skala *= 0.85;
                }
                bmp.close?.();
                if (!blob || blob.size >= file.size) return tandai(file);
                const nama = file.name.replace(/\.[^.]+$/, '') + '.jpg';
                return tandai(new File([blob], nama, { type: 'image/jpeg', lastModified: file.lastModified }));
            } catch (e) {
                return tandai(file);
            }
        },
        // Memformat ukuran byte menjadi teks MB/KB yang mudah dibaca.
        formatUkuran(byte) {
            return byte >= 1048576 ? (Math.round(byte / 104857.6) / 10) + 'MB' : Math.round(byte / 1024) + 'KB';
        },
        // Menghapus satu gambar baru dari daftar pilihan.
        hapusBerkas(index) {
            this.berkas.splice(index, 1);
            this.buktiError = '';
            this.sinkronkanBukti();
        },
        // Menandai/membatalkan penandaan bukti lama untuk dihapus saat disimpan (hanya form Edit).
        toggleHapusLama(index) {
            this.hapusLama = this.hapusLama.includes(index) ? this.hapusLama.filter(i => i !== index) : [...this.hapusLama, index];
            this.buktiError = '';
        },
        // Menyalin daftar gambar terpilih ke input file asli agar ikut terkirim saat form disubmit.
        sinkronkanBukti() {
            const dt = new DataTransfer();
            this.berkas.forEach(f => dt.items.add(f));
            this.$refs.buktiInput.files = dt.files;
        },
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
            // dari lokasi leaflet.css). Ikon disajikan LOKAL dari public/assets/vendor/leaflet/images (folder yang sejajar dengan
            // public/assets/js tempat berkas ini berada), sehingga tidak bergantung CDN dan tetap benar walau aplikasi berada di sub-folder.
            const skripIni = document.querySelector('script[src*="presensi.js"]');
            const basisIkon = skripIni ? skripIni.src.replace(/\/js\/presensi\.js.*$/, '/vendor/leaflet/images/') : null;
            if (L.Icon && L.Icon.Default && basisIkon) {
                delete L.Icon.Default.prototype._getIconUrl;
                L.Icon.Default.mergeOptions({
                    iconRetinaUrl: basisIkon + 'marker-icon-2x.png',
                    iconUrl: basisIkon + 'marker-icon.png',
                    shadowUrl: basisIkon + 'marker-shadow.png',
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

    // Ambang pembacaan GPS di sisi browser. AKURASI_MAKS_M HARUS sama dengan $batasAkurasiMeter di
    // PresensiController::validasiLokasiFoto() (server yang menjadi penentu; angka ini hanya untuk
    // memberi tahu pengguna lebih awal). AKURASI_BAIK_M: pencarian lokasi berhenti lebih cepat bila sudah
    // setajam ini. WAKTU_CARI_MS: lama maksimal menunggu akurasi membaik. UMUR_MAKS_MS: pembacaan yang
    // lebih tua dari ini diambil ulang tepat sebelum presensi dikirim.
    const AKURASI_BAIK_M = 50;
    const AKURASI_MAKS_M = 150;
    const WAKTU_CARI_MS = 15000;
    const UMUR_MAKS_MS = 45000;
    // Menentukan batas waktu maksimal menunggu balasan server saat presensi dikirim (BATAS_KIRIM_MS), agar tampilan tidak menggantung tanpa akhir pada koneksi yang sangat lambat, serta jeda singkat menampilkan konfirmasi berhasil sebelum halaman dimuat ulang (JEDA_MUAT_ULANG_MS).
    const BATAS_KIRIM_MS = 60000;
    const JEDA_MUAT_ULANG_MS = 1200;

    // Menghitung jarak lurus (meter) antara dua koordinat dengan formula Haversine. HANYA dipakai untuk menampilkan informasi jarak ke karyawan; keputusan diterima/ditolak tetap sepenuhnya di server (Pengaturan::jarakDariLokasi()), karena nilai dari browser bisa dimanipulasi.
    const hitungJarakMeter = (lat1, lon1, lat2, lon2) => {
        const rad = (derajat) => (derajat * Math.PI) / 180;
        const dLat = rad(lat2 - lat1);
        const dLon = rad(lon2 - lon1);
        const a = Math.sin(dLat / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLon / 2) ** 2;
        return 6371000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    };

    // Memuat file gambar menjadi objek yang bisa digambar ke canvas; memakai createImageBitmap (orientasi EXIF otomatis diterapkan) dan cadangan elemen Image untuk browser lama. Melempar error bila format tidak bisa dibaca browser (mis. HEIC di Chrome/Firefox).
    const muatGambar = async (file) => {
        if (window.createImageBitmap) {
            try {
                return await createImageBitmap(file, { imageOrientation: 'from-image' });
            } catch (e) {
                // Jatuh ke cadangan elemen Image di bawah.
            }
        }
        const url = URL.createObjectURL(file);
        try {
            return await new Promise((resolve, reject) => {
                const img = new Image();
                img.onload = () => resolve(img);
                img.onerror = () => reject(new Error('Gambar tidak bisa dibaca'));
                img.src = url;
            });
        } finally {
            URL.revokeObjectURL(url);
        }
    };

    // Digunakan untuk mengelola form Presensi Masuk/Pulang karyawan: mengambil koordinat GPS terbaik (bila radius lokasi aktif), mengambil foto selfie dari kamera langsung atau galeri (bila fitur foto selfie aktif), lalu mengirim presensi lewat fetch() tanpa memuat ulang halaman sehingga foto dan lokasi yang sudah siap tidak hilang ketika presensi ditolak.
    // Parameter titik: {lat, lon, radius(meter)} titik presensi - hanya untuk menampilkan jarak ke karyawan.
    Alpine.data('presensiForm', (radiusAktif = false, fotoAktif = false, galeriAktif = true, titik = {}) => ({
        radiusAktif,
        fotoAktif,
        // Menentukan apakah tombol "Pilih dari Galeri" ditampilkan - dikirim dari server berdasarkan
        // Karyawan::bolehGaleri(). Server TETAP memvalidasi ulang ini (lihat PresensiController), jadi
        // menyembunyikan tombol di sini murni untuk pengalaman pengguna, bukan satu-satunya pertahanan.
        galeriAktif,
        titik,
        latitude: '',
        longitude: '',
        // Akurasi lokasi (meter) yang dilaporkan browser (pos.coords.accuracy), dikirim ke server sebagai
        // sinyal tambahan validasi radius - lihat PresensiController::validasiLokasiFoto().
        accuracy: '',
        // Waktu (Date.now()) pembacaan GPS yang sedang dipakai, untuk memastikan yang dikirim tidak basi.
        lokasiWaktu: 0,
        lokasiStatus: radiusAktif ? 'mencari' : 'nonaktif', // mencari | siap | kurang | gagal | nonaktif
        lokasiPesan: '',
        // Pesan penolakan dari server / kegagalan kirim, ditampilkan tetap di formulir (bukan hanya toast yang cepat hilang).
        kesalahan: '',
        fotoPreview: null,
        // Janji hasil pemeriksaan wajah (Face Recognition) pada foto yang dipilih dan teks informasinya untuk karyawan. Pemeriksaan
        // berjalan di latar belakang begitu foto diambil; hasilnya dikirim bersama presensi, dan server yang memutuskan statusnya.
        faceJanji: null,
        faceInfo: '',
        // Menandai asal foto ('kamera' dari getUserMedia() live, atau 'galeri' dari input file) - dikirim
        // ke server untuk dicatat sebagai jejak audit, lihat kolom sumber_foto_masuk/pulang.
        sumberFoto: '',
        kameraAktif: false,
        kameraError: '',
        stream: null,
        // Menandai foto dari galeri sedang dikecilkan/dikonversi, agar tombol submit tidak aktif lebih dulu.
        memprosesFoto: false,
        // Menentukan status pengiriman form, dipakai untuk menonaktifkan tombol submit dan menampilkan status "Memproses..." agar karyawan tidak menekan tombol berulang kali saat unggah foto berjalan lambat.
        mengirim: false,
        // Menampung teks tahap proses pengiriman yang sedang berjalan (memeriksa lokasi, memeriksa wajah, mengirim), ditampilkan di formulir agar karyawan tahu sistem sedang bekerja dan bukan macet.
        tahap: '',
        // Menandai presensi sudah diterima server, beserta pesan konfirmasinya yang ditampilkan sebelum halaman dimuat ulang.
        selesai: false,
        pesanSelesai: '',
        // Menandai hasil pengiriman belum pasti (mis. koneksi terputus atau server terlalu lama membalas), sehingga tombol Muat Ulang ditampilkan agar karyawan dapat memeriksa status presensi yang sebenarnya.
        perluMuatUlang: false,
        _watchId: null,
        _timer: null,
        _terbaik: null,
        _pesanGalat: '',

        // Digunakan untuk menyiapkan pengambilan lokasi GPS saat komponen dimuat, serta menghentikan kamera dan pencarian lokasi bila pengguna meninggalkan halaman. Saat tab kembali dibuka setelah lama ditinggal, lokasi dicari ulang agar tidak memakai pembacaan lama.
        init() {
            if (this.radiusAktif) this.mulaiLokasi();
            window.addEventListener('beforeunload', () => {
                this.tutupKamera();
                this.hentikanLokasi();
            });
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState !== 'visible' || !this.radiusAktif || this.mengirim) return;
                if (!this._terbaik || Date.now() - this._terbaik.waktu > UMUR_MAKS_MS) this.mulaiLokasi();
            });
        },

        // ---------- Lokasi ----------

        // Mengambil akurasi pembacaan untuk teks tampilan (dibulatkan ke meter).
        get akurasiTeks() {
            return this.accuracy === '' ? '' : Math.round(this.accuracy);
        },

        // Menghitung jarak (meter) pembacaan saat ini ke titik presensi untuk informasi; null bila titik presensi belum diatur atau lokasi belum terbaca.
        get jarakKeTitik() {
            if (!this.titik || this.titik.lat == null || this.titik.lon == null || this.latitude === '') return null;
            return Math.round(hitungJarakMeter(this.latitude, this.longitude, this.titik.lat, this.titik.lon));
        },

        // Menentukan apakah posisi JELAS di luar radius bahkan dengan memperhitungkan ketidakpastian GPS (aturan yang sama dengan server).
        get jelasDiLuarRadius() {
            const jarak = this.jarakKeTitik;
            return jarak !== null && jarak - Number(this.accuracy) > Number(this.titik.radius);
        },

        // Memulai pencarian lokasi: membaca GPS terus-menerus sampai maksimal WAKTU_CARI_MS dan menyimpan pembacaan dengan akurasi TERBAIK. Satu pembacaan pertama sering kasar (berbasis WiFi/menara seluler) dan itulah yang sebelumnya membuat jarak kadang ditolak lalu diterima setelah halaman di-refresh.
        mulaiLokasi() {
            this.hentikanLokasi();

            // Geolocation hanya tersedia di konteks aman (HTTPS atau localhost).
            if (!window.isSecureContext) {
                this.lokasiStatus = 'gagal';
                this.lokasiPesan = 'Lokasi hanya bisa dibaca lewat koneksi aman (HTTPS). Hubungi admin untuk membuka aplikasi lewat alamat HTTPS.';
                return;
            }

            // Memastikan perangkat/browser mendukung fitur geolocation sebelum lokasi diambil.
            if (!navigator.geolocation) {
                this.lokasiStatus = 'gagal';
                this.lokasiPesan = 'Perangkat/browser ini tidak mendukung lokasi GPS.';
                return;
            }

            this.lokasiStatus = 'mencari';
            this.lokasiPesan = '';
            this._terbaik = null;
            this._pesanGalat = '';
            this.latitude = '';
            this.longitude = '';
            this.accuracy = '';

            this._watchId = navigator.geolocation.watchPosition(
                (pos) => this.terimaPosisi(pos),
                (err) => this.galatLokasi(err),
                { enableHighAccuracy: true, maximumAge: 0, timeout: WAKTU_CARI_MS }
            );
            this._timer = setTimeout(() => this.selesaiMencari(), WAKTU_CARI_MS);
        },

        // Menangani satu pembacaan GPS: disimpan bila lebih akurat dari yang sudah ada, dan pencarian dihentikan lebih awal bila akurasinya sudah baik.
        terimaPosisi(pos) {
            const baru = {
                lat: pos.coords.latitude,
                lon: pos.coords.longitude,
                akurasi: pos.coords.accuracy,
                waktu: Date.now(),
            };
            if (!this._terbaik || baru.akurasi <= this._terbaik.akurasi) this.pakaiPosisi(baru);
            if (this._terbaik.akurasi <= AKURASI_BAIK_M) this.selesaiMencari();
        },

        // Menyimpan pembacaan terbaik ke field yang akan dikirim bersama form.
        pakaiPosisi(posisi) {
            this._terbaik = posisi;
            this.latitude = posisi.lat;
            this.longitude = posisi.lon;
            this.accuracy = posisi.akurasi;
            this.lokasiWaktu = posisi.waktu;
        },

        // Menangani kegagalan membaca GPS. Kegagalan sementara (timeout) diabaikan selama masih ada pembacaan lain; hanya izin yang ditolak langsung menghentikan pencarian.
        galatLokasi(err) {
            if (err && err.code === 1) {
                this._pesanGalat = 'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini di pengaturan browser, lalu tekan "Perbarui Lokasi".';
                this.selesaiMencari();
                return;
            }
            this._pesanGalat = err && err.code === 3
                ? 'Lokasi belum terbaca (terlalu lama). Pastikan GPS/Lokasi aktif dan Anda tidak di ruangan tertutup, lalu tekan "Perbarui Lokasi".'
                : 'Lokasi tidak tersedia. Pastikan GPS/Lokasi perangkat aktif, lalu tekan "Perbarui Lokasi".';
        },

        // Mengakhiri pencarian lokasi dan menetapkan statusnya berdasarkan pembacaan terbaik yang didapat.
        selesaiMencari() {
            this.hentikanLokasi();
            const t = this._terbaik;

            if (!t) {
                this.lokasiStatus = 'gagal';
                this.lokasiPesan = this._pesanGalat || 'Lokasi belum terbaca. Pastikan GPS/Lokasi aktif, lalu tekan "Perbarui Lokasi".';
                return;
            }

            if (t.akurasi > AKURASI_MAKS_M) {
                this.lokasiStatus = 'kurang';
                this.lokasiPesan = 'Akurasi GPS masih rendah (±' + Math.round(t.akurasi) + ' m). Pindah ke area terbuka atau dekat jendela, lalu tekan "Perbarui Lokasi".';
                return;
            }

            this.lokasiStatus = 'siap';
        },

        // Menghentikan pembacaan GPS dan penghitung waktunya.
        hentikanLokasi() {
            if (this._watchId !== null && navigator.geolocation) navigator.geolocation.clearWatch(this._watchId);
            if (this._timer !== null) clearTimeout(this._timer);
            this._watchId = null;
            this._timer = null;
        },

        // Dipanggil tombol "Perbarui Lokasi": mengosongkan pesan penolakan sebelumnya dan mencari lokasi ulang tanpa memuat ulang halaman (foto yang sudah diambil tetap ada).
        perbaruiLokasi() {
            // Mencegah pencarian lokasi ulang saat presensi sedang dikirim, karena akan mengosongkan koordinat yang akan dikirim.
            if (this.mengirim) return;
            this.kesalahan = '';
            this.mulaiLokasi();
        },

        // Memastikan pembacaan lokasi yang akan dikirim tidak basi: bila sudah lebih tua dari UMUR_MAKS_MS (mis. halaman dibiarkan terbuka lama), lokasi diambil ulang sekali tepat sebelum kirim. Mengembalikan false bila gagal atau akurasinya di atas batas.
        async pastikanLokasiSegar() {
            if (!this.radiusAktif) return true;

            const t = this._terbaik;
            if (t && Date.now() - t.waktu <= UMUR_MAKS_MS) return true;

            this.hentikanLokasi();
            const pos = await new Promise((selesai) => {
                navigator.geolocation.getCurrentPosition(selesai, () => selesai(null), {
                    enableHighAccuracy: true,
                    maximumAge: 0,
                    timeout: 10000,
                });
            });
            if (!pos) return false;

            this.pakaiPosisi({
                lat: pos.coords.latitude,
                lon: pos.coords.longitude,
                akurasi: pos.coords.accuracy,
                waktu: Date.now(),
            });
            this.lokasiStatus = pos.coords.accuracy <= AKURASI_MAKS_M ? 'siap' : 'kurang';
            if (this.lokasiStatus === 'kurang') {
                this.lokasiPesan = 'Akurasi GPS masih rendah (±' + Math.round(pos.coords.accuracy) + ' m). Pindah ke area terbuka atau dekat jendela, lalu tekan "Perbarui Lokasi".';
            }
            return this.lokasiStatus === 'siap';
        },

        // Menentukan apakah form sudah boleh dikirim, yaitu ketika lokasi (jika diwajibkan) sudah siap dan foto (jika diwajibkan) sudah tersedia dan selesai diproses.
        get bisaSubmit() {
            const lokasiSiap = !this.radiusAktif || this.lokasiStatus === 'siap';
            const fotoSiap = !this.fotoAktif || (!!this.fotoPreview && !this.memprosesFoto);

            return lokasiSiap && fotoSiap;
        },

        // ---------- Pengiriman ----------

        // Mengirim presensi lewat fetch() secara terlihat oleh karyawan: setiap tahap (memeriksa lokasi, memeriksa wajah, mengirim) ditampilkan di formulir, pengiriman dibatasi waktu agar tidak menggantung tanpa akhir, dan hasilnya selalu dijelaskan, yaitu berhasil (konfirmasi lalu halaman dimuat ulang), ditolak (pesan alasan dan foto tetap ada), atau belum pasti (pesan beserta tombol Muat Ulang). Respons yang tidak dikenali tidak lagi memuat ulang halaman secara diam-diam.
        async kirim() {
            if (this.mengirim) return;

            const form = this.$el;
            if (typeof fetch === 'undefined' || typeof FormData === 'undefined') {
                // Browser sangat lama: kirim sebagai form biasa (server membalas dengan redirect + toast).
                form.submit();
                return;
            }

            this.kesalahan = '';
            this.perluMuatUlang = false;
            this.selesai = false;
            this.mengirim = true;
            this.tahap = this.radiusAktif ? 'Memeriksa lokasi Anda...' : 'Menyiapkan presensi...';
            // Menandai halaman akan dimuat ulang (setelah berhasil atau karena status perlu disegarkan), sehingga tombol tetap nonaktif sampai itu terjadi.
            let akanMuatUlang = false;
            let batasWaktu = null;

            try {
                if (!(await this.pastikanLokasiSegar())) {
                    this.kesalahan = this.lokasiPesan || 'Lokasi belum bisa diperbarui. Pastikan GPS aktif, lalu tekan \"Perbarui Lokasi\" dan coba lagi.';
                    return;
                }

                const data = new FormData(form);
                if (this.radiusAktif) {
                    data.set('latitude', this.latitude);
                    data.set('longitude', this.longitude);
                    data.set('accuracy', this.accuracy);
                }
                data.set('sumber_foto', this.sumberFoto);
                // Menyertakan sidik wajah foto presensi (bila berhasil dihitung). Bila wajah tidak terdeteksi atau pemeriksaan gagal, field
                // dikirim kosong dan server mencatat status \"Tidak Dapat Diverifikasi\"; presensi tetap berjalan.
                if (this.fotoAktif && this.faceJanji) {
                    this.tahap = 'Memeriksa wajah pada foto...';
                    const wajah = await Promise.race([this.faceJanji, new Promise((r) => setTimeout(() => r({ status: 'gagal' }), 45000))]);
                    data.set('face_descriptor', wajah && wajah.descriptor ? JSON.stringify(wajah.descriptor) : '');
                }

                this.tahap = 'Mengirim presensi...';
                const pengendali = new AbortController();
                batasWaktu = setTimeout(() => pengendali.abort(), BATAS_KIRIM_MS);
                const res = await fetch(form.action, {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin',
                    signal: pengendali.signal,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const hasil = await res.json().catch(() => null);

                if (res.ok && hasil && hasil.ok) {
                    // Menampilkan konfirmasi berhasil lebih dulu, lalu memuat ulang halaman untuk menampilkan status presensi terbaru.
                    akanMuatUlang = true;
                    this.pesanSelesai = hasil.message || 'Presensi berhasil dicatat.';
                    this.selesai = true;
                    setTimeout(() => window.location.reload(), JEDA_MUAT_ULANG_MS);
                    return;
                }

                akanMuatUlang = this.tampilkanPenolakan(res, hasil);
            } catch (e) {
                // Menangani kondisi ketika balasan server tidak diterima (waktu habis atau koneksi terputus): presensi bisa saja sudah tersimpan, sehingga karyawan diarahkan memeriksa status sebelum mencoba lagi.
                this.perluMuatUlang = true;
                this.kesalahan = e && e.name === 'AbortError'
                    ? 'Server terlalu lama merespons. Presensi Anda mungkin sudah tercatat; muat ulang halaman untuk memastikan statusnya sebelum mencoba lagi.'
                    : 'Gagal terhubung ke server. Periksa koneksi internet Anda lalu coba lagi. Bila Anda sudah sempat menekan tombol, muat ulang halaman untuk memastikan presensi belum tercatat.';
                if (window.showToast) window.showToast('error', this.kesalahan);
            } finally {
                if (batasWaktu !== null) clearTimeout(batasWaktu);
                this.tahap = '';
                if (!akanMuatUlang) this.mengirim = false;
            }
        },

        // Menerjemahkan respons penolakan atau respons tak terduga menjadi pesan di formulir, lalu menyiapkan langkah lanjutan sesuai 'kode' alasan penolakan: lokasi dicari ulang otomatis, foto galeri yang tidak diizinkan dikosongkan, dan status 'sudah_tercatat' (presensi sebenarnya sudah masuk) memuat ulang halaman otomatis agar karyawan melihat status yang benar. Mengembalikan true apabila halaman dijadwalkan dimuat ulang otomatis.
        tampilkanPenolakan(res, hasil) {
            const status = res.status;
            const kode = hasil && hasil.kode;
            let pesan;
            if (status === 419) pesan = 'Sesi Anda berakhir. Muat ulang halaman lalu coba lagi.';
            else if (status === 429) pesan = 'Terlalu banyak percobaan. Tunggu sekitar satu menit, lalu coba lagi.';
            else if (hasil && hasil.errors) pesan = Object.values(hasil.errors)[0][0];
            else if (hasil && hasil.message) pesan = hasil.message;
            else if (res.redirected || status === 401) pesan = 'Sesi Anda berakhir. Muat ulang halaman lalu masuk kembali.';
            else if (status === 413) pesan = 'Ukuran foto terlalu besar untuk diterima server. Ambil ulang foto lalu coba lagi.';
            else if (status >= 500) pesan = 'Terjadi gangguan pada server. Presensi Anda mungkin sudah tercatat; muat ulang halaman untuk memastikan statusnya.';
            else pesan = 'Presensi gagal diproses. Silakan coba lagi.';

            this.kesalahan = pesan;
            // Menampilkan tombol Muat Ulang apabila hasil belum pasti atau sesi berakhir, agar karyawan dapat memeriksa status presensi yang sebenarnya.
            this.perluMuatUlang = !hasil || status === 419 || kode === 'sudah_tercatat';
            if (window.showToast) window.showToast('error', pesan);

            // Menangani kondisi ketika presensi sebenarnya sudah tersimpan (mis. terkirim dua kali): halaman dimuat ulang otomatis agar tampilan menunjukkan status terbaru.
            if (kode === 'sudah_tercatat') {
                this.kesalahan = pesan + ' Halaman akan dimuat ulang otomatis.';
                setTimeout(() => window.location.reload(), 2500);
                return true;
            }

            if (['akurasi', 'lokasi_batas', 'lokasi_luar'].includes(kode) && this.radiusAktif) this.mulaiLokasi();
            if (kode === 'galeri') this.ulangiFoto();

            return false;
        },

        // Memuat ulang halaman untuk menampilkan status presensi yang sebenarnya, dipakai tombol Muat Ulang pada pesan kesalahan.
        muatUlang() {
            window.location.reload();
        },

        // ---------- Foto ----------

        // Digunakan untuk membuka akses kamera depan perangkat melalui getUserMedia, agar karyawan dapat mengambil foto selfie langsung untuk presensi.
        async bukaKamera() {
            this.kameraError = '';
            const saranGaleri = this.galeriAktif
                ? ' Anda juga dapat memilih foto dari galeri.'
                : ' Jika kamera HP Anda rusak, hubungi admin untuk meminta izin memakai galeri.';

            // Memastikan browser mendukung akses kamera langsung sebelum kamera dibuka.
            if (!navigator.mediaDevices?.getUserMedia) {
                this.kameraError = 'Browser ini tidak mendukung akses kamera langsung (atau halaman tidak dibuka lewat HTTPS).' + saranGaleri;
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
                // Menangani kondisi ketika akses kamera ditolak atau gagal, dengan pesan sesuai penyebabnya.
                if (e && e.name === 'NotAllowedError') {
                    this.kameraError = 'Izin kamera ditolak. Izinkan akses kamera untuk situs ini di pengaturan browser, lalu coba lagi.' + saranGaleri;
                } else if (e && e.name === 'NotFoundError') {
                    this.kameraError = 'Kamera tidak ditemukan di perangkat ini.' + saranGaleri;
                } else {
                    this.kameraError = 'Kamera tidak bisa dibuka (mungkin sedang dipakai aplikasi lain).' + saranGaleri;
                }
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

        // Mengecilkan foto (sisi terpanjang maksimal 1280 px) dan mengonversinya ke JPEG. Foto langsung dari kamera HP sering 4-12 MB sehingga melewati batas 5 MB server dan ditolak terus; hasil konversi hanya sekitar 150-400 KB, formatnya selalu JPEG (menghindari penolakan format seperti HEIC), dan metadata EXIF (termasuk lokasi GPS foto) ikut terhapus demi privasi.
        async kecilkanFoto(file, sisiMaks = 1280, kualitas = 0.85) {
            const gambar = await muatGambar(file);
            const lebar = gambar.width || gambar.naturalWidth;
            const tinggi = gambar.height || gambar.naturalHeight;
            const skala = Math.min(1, sisiMaks / Math.max(lebar, tinggi));

            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(lebar * skala));
            canvas.height = Math.max(1, Math.round(tinggi * skala));
            const ctx = canvas.getContext('2d');
            // Latar putih agar gambar PNG transparan tidak menjadi hitam saat dikonversi ke JPEG.
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(gambar, 0, 0, canvas.width, canvas.height);
            if (gambar.close) gambar.close();

            const blob = await new Promise((selesai) => canvas.toBlob(selesai, 'image/jpeg', kualitas));
            if (!blob) throw new Error('Gagal mengonversi gambar');
            return new File([blob], 'presensi-galeri.jpg', { type: 'image/jpeg' });
        },

        // Menangani kondisi ketika karyawan memilih foto secara manual dari galeri perangkat: foto dikecilkan dan dikonversi dulu sebelum disimpan sebagai foto presensi.
        async onFilePicked(event) {
            const input = event.target;
            const file = input.files?.[0];
            if (!file) return;

            this.kameraError = '';
            this.kesalahan = '';
            this.memprosesFoto = true;
            try {
                this.setFoto(await this.kecilkanFoto(file));
                this.sumberFoto = 'galeri';
            } catch (e) {
                input.value = '';
                this.kameraError = 'Foto ini tidak bisa diproses (format tidak didukung browser). Pilih foto JPG/PNG lain atau ambil foto lewat kamera.';
            } finally {
                this.memprosesFoto = false;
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

            // Memulai pemeriksaan wajah di latar belakang untuk foto yang baru diambil/dipilih.
            this.faceInfo = 'Memeriksa wajah...';
            this.faceJanji = window.FaceVerifier
                ? window.FaceVerifier.hitungDescriptor(file).then((h) => {
                    this.faceInfo = h.status === 'ok'
                        ? 'Wajah terdeteksi.'
                        : 'Wajah tidak terdeteksi pada foto ini. Presensi tetap dapat dikirim, tetapi status verifikasi wajah: Tidak Dapat Diverifikasi.';
                    return h;
                })
                : Promise.resolve({ status: 'gagal' });
        },
        // Digunakan untuk menghapus pratinjau foto yang sudah diambil, agar karyawan dapat mengambil ulang foto presensi.
        ulangiFoto() {
            this.fotoPreview = null;
            this.faceJanji = null;
            this.faceInfo = '';
            this.sumberFoto = '';
            if (this.$refs.inputFoto) this.$refs.inputFoto.value = '';
        },
    }));
});