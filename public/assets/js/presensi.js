// Digunakan untuk menampung seluruh komponen Alpine yang khusus dipakai pada halaman terkait presensi, yaitu form izin, form hari libur, jam berjalan, peta radius lokasi, dan form presensi masuk/pulang.
document.addEventListener('alpine:init', () => {
    // Digunakan untuk mengelola form Pengajuan Izin: menghitung jumlah hari dari tanggal mulai/selesai, menampilkan kolom jam mulai/selesai sesuai Durasi, mengelola unggahan bukti gambar, dan mengembalikan Durasi ke "Hari" bila Jenis diganti ke Cuti.
    Alpine.data('izinForm', (mulaiAwal = '', selesaiAwal = '', jenisAwal = '', durasiAwal = '', buktiLamaJumlah = 0, hapusLamaAwal = [], batasPerFile = 5 * 1024 * 1024, batasTotal = 15 * 1024 * 1024) => ({
        mulai: mulaiAwal,
        selesai: selesaiAwal,
        jenis: jenisAwal,
        durasi: durasiAwal,
        // Menentukan batas jumlah bukti, yaitu maksimal 3 gambar JPG/PNG per pengajuan.
        maksBukti: 3,
        // Menentukan batas ukuran per gambar dan total unggahan yang mengikuti konfigurasi server (dikirim dari Blade) agar tidak ada gambar yang lolos pengecekan browser tetapi ditolak server.
        maksUkuranBukti: batasPerFile,
        maksTotalBukti: batasTotal,
        // Menandai proses pengecilan gambar sedang berjalan sehingga tombol simpan dinonaktifkan agar form tidak terkirim setengah jadi.
        memproses: false,
        // Menyimpan daftar gambar BARU yang dipilih (objek File), disinkronkan ke input file multiple melalui DataTransfer agar karyawan dapat menambah gambar satu per satu dan menghapus salah satunya tanpa memilih ulang semuanya.
        berkas: [],
        // Menyimpan pesan kesalahan sisi klien untuk pemilihan bukti (format, ukuran, jumlah); validasi sebenarnya tetap dilakukan di server.
        buktiError: '',
        // Menyimpan jumlah bukti lama yang sudah tersimpan (hanya form Edit) beserta daftar urutan bukti lama yang ditandai untuk dihapus.
        buktiLamaJumlah: buktiLamaJumlah,
        hapusLama: Array.isArray(hapusLamaAwal) ? [...hapusLamaAwal] : [],
        // Menghitung sisa slot gambar: batas maksimal dikurangi bukti lama yang dipertahankan dan gambar baru yang sudah dipilih.
        get sisaSlotBukti() {
            return this.maksBukti - (this.buktiLamaJumlah - this.hapusLama.length) - this.berkas.length;
        },
        // Menambahkan gambar yang baru dipilih ke daftar (hanya JPG/PNG, tanpa duplikat, dan tidak melebihi sisa slot); gambar besar dikecilkan dahulu di browser (foto HP umumnya 3-8MB) agar muat dalam batas server dan unggahan lebih cepat.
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
        // Mengecilkan gambar bukti (sisi terpanjang maksimal 1400px, JPEG, target sekitar 700 KB) agar penyimpanan hemat; JPEG yang sudah kecil (maksimal 300 KB) dibiarkan apa adanya sedangkan PNG selalu dikonversi ke JPEG, dan bila gambar tidak dapat diproses di browser, file asli dikembalikan untuk diperiksa batas ukurannya.
        async kecilkanGambar(file) {
            const target = Math.min(this.maksUkuranBukti * 0.9, 700 * 1024);
            const tandai = (berkas) => { berkas.__asal = file.name + file.size + file.lastModified; return berkas; };
            if (file.type === 'image/jpeg' && file.size <= 300 * 1024) return tandai(file);
            try {
                const bmp = await createImageBitmap(file);
                let skala = Math.min(1, 1400 / Math.max(bmp.width, bmp.height));
                let mutu = 0.8;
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
        // Menandai atau membatalkan penandaan bukti lama untuk dihapus saat disimpan (hanya form Edit).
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
        // Menangani kondisi ketika Jenis diganti ke Cuti dengan mengembalikan Durasi ke "Hari" karena "Beberapa Jam" hanya berlaku untuk Izin/Sakit.
        onJenisBerubah() {
            if (this.isCuti) this.durasi = 'Hari';
        },
    }));

    // Digunakan untuk mengelola form Tambah/Edit Hari Libur dengan menampilkan kolom yang relevan sesuai Pola Libur (Tanggal Tertentu/Hari Mingguan).
    // Pada pola Hari Mingguan, kolom "Sampai Tanggal" bersifat opsional (kosong berarti berlaku terus-menerus tanpa batas akhir).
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

    // Digunakan untuk menampilkan jam berjalan (live clock) secara real-time pada halaman Presensi karyawan.
    Alpine.data('liveClock', () => ({
        now: '',
        // Memulai dan memperbarui tampilan jam setiap detik.
        init() {
            // Menampilkan waktu saat ini dalam format jam:menit:detik dengan pemisah titik dua (:), bukan format bawaan locale id-ID yang memakai titik (.) sebagai pemisah.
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
        // Menyiapkan peta lokasi saat komponen dimuat serta memantau perubahan status aktif/nonaktif fitur radius lokasi.
        init() {
            this.$nextTick(() => {
                // Menangani kondisi ketika fitur radius lokasi aktif dengan langsung menyiapkan peta.
                if (this.radiusAktif === '1') this.setupPeta();
            });
            // Menangani kondisi ketika radius lokasi diaktifkan setelah komponen dimuat dengan menyiapkan peta atau menyesuaikan ulang ukurannya.
            this.$watch('radiusAktif', (nilai) => {
                if (nilai === '1') {
                    this.$nextTick(() => {
                        if (!this.map) this.setupPeta();
                        else this.map.invalidateSize();
                    });
                }
            });
        },
        // Menginisialisasi peta Leaflet beserta marker lokasi presensi, termasuk menangani klik pada peta dan geser marker.
        setupPeta() {
            const el = document.getElementById('peta-lokasi');
            // Memastikan elemen peta tersedia, Leaflet sudah dimuat, dan peta belum pernah diinisialisasi sebelum peta dibuat.
            if (!el || typeof L === 'undefined' || this.map) return;

            // Menentukan titik awal peta dari koordinat yang tersimpan, atau koordinat bawaan bila belum valid.
            const lat = parseFloat(this.latitude) || -6.966667;
            const lon = parseFloat(this.longitude) || 110.416664;

            // Menentukan level zoom yang cukup dekat agar bangunan di sekitar titik presensi ikut terlihat pada peta.
            this.map = L.map(el).setView([lat, lon], 18);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors',
                maxZoom: 19,
            }).addTo(this.map);

            // Menentukan URL ikon marker secara eksplisit dari folder lokal public/assets/vendor/leaflet/images (sejajar dengan public/assets/js) agar tidak bergantung pada CDN atau deteksi otomatis Leaflet dan tetap benar walaupun aplikasi berada di sub-folder.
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
            // Menangani kondisi ketika marker selesai digeser dengan memperbarui koordinat lokasi sesuai posisi baru marker.
            this.marker.on('dragend', () => this.setTitik(this.marker.getLatLng()));
            // Menangani kondisi ketika peta diklik dengan memindahkan marker ke titik yang diklik dan memperbarui koordinat lokasi.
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
        // Memindahkan marker dan peta mengikuti koordinat yang diketik manual oleh admin pada kolom Latitude/Longitude, selama koordinat tersebut valid.
        pindahDariInput() {
            const lat = parseFloat(this.latitude);
            const lon = parseFloat(this.longitude);
            // Memastikan koordinat berupa angka valid dan berada dalam rentang latitude/longitude yang sah sebelum peta dipindahkan.
            if (Number.isNaN(lat) || Number.isNaN(lon) || lat < -90 || lat > 90 || lon < -180 || lon > 180) return;
            // Memastikan peta dan marker sudah siap sebelum posisinya diubah.
            if (!this.map || !this.marker) return;

            this.marker.setLatLng([lat, lon]);
            this.map.setView([lat, lon], this.map.getZoom());
        },
    }));

    // Menentukan ambang pembacaan GPS di sisi browser. AKURASI_MAKS_M harus sama dengan $batasAkurasiMeter pada PresensiController::validasiLokasiFoto() (server yang menjadi penentu; angka ini hanya untuk memberi tahu pengguna lebih awal).
    // AKURASI_BAIK_M: pencarian lokasi berhenti lebih cepat bila sudah setajam ini; WAKTU_CARI_MS: lama maksimal menunggu akurasi membaik; UMUR_MAKS_MS: pembacaan yang lebih tua dari ini diambil ulang tepat sebelum presensi dikirim.
    const AKURASI_BAIK_M = 50;
    const AKURASI_MAKS_M = 150;
    const WAKTU_CARI_MS = 15000;
    const UMUR_MAKS_MS = 45000;
    // Menentukan batas waktu maksimal menunggu balasan server saat presensi dikirim (BATAS_KIRIM_MS) agar tampilan tidak menggantung pada koneksi yang sangat lambat, serta jeda singkat (JEDA_MUAT_ULANG_MS) untuk menampilkan konfirmasi berhasil sebelum halaman dimuat ulang.
    const BATAS_KIRIM_MS = 60000;
    const JEDA_MUAT_ULANG_MS = 1200;

    // Menghitung jarak lurus (meter) antara dua koordinat dengan formula Haversine; hanya dipakai untuk menampilkan informasi jarak kepada karyawan, sedangkan keputusan diterima atau ditolak tetap sepenuhnya di server (Pengaturan::jarakDariLokasi()).
    const hitungJarakMeter = (lat1, lon1, lat2, lon2) => {
        const rad = (derajat) => (derajat * Math.PI) / 180;
        const dLat = rad(lat2 - lat1);
        const dLon = rad(lon2 - lon1);
        const a = Math.sin(dLat / 2) ** 2 + Math.cos(rad(lat1)) * Math.cos(rad(lat2)) * Math.sin(dLon / 2) ** 2;
        return 6371000 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    };

    // Memuat file gambar menjadi objek yang dapat digambar ke canvas: memakai createImageBitmap (orientasi EXIF diterapkan otomatis) dengan cadangan elemen Image untuk browser lama; melempar error bila format tidak dapat dibaca browser (misalnya HEIC di Chrome/Firefox).
    const muatGambar = async (file) => {
        if (window.createImageBitmap) {
            try {
                return await createImageBitmap(file, { imageOrientation: 'from-image' });
            } catch (e) {
                // Menangani kondisi ketika createImageBitmap gagal dengan beralih ke cadangan elemen Image di bawah.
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

    // Digunakan untuk mengelola form Presensi Masuk/Pulang karyawan: mengambil koordinat GPS terbaik (bila radius lokasi aktif), mengambil foto selfie dari kamera langsung atau galeri (bila fitur foto selfie aktif), lalu mengirim presensi lewat fetch() tanpa memuat ulang halaman sehingga foto yang sudah diambil tidak hilang bila presensi ditolak.
    // Parameter titik berisi {lat, lon, radius (meter)} titik presensi dan hanya dipakai untuk menampilkan jarak ke karyawan.
    // Parameter liveness berisi tantangan Liveness Detection dari server (token, jenis tantangan, dan ambang) atau null bila fitur dimatikan; pemeriksaannya berjalan di liveness-verifier.js saat kamera aktif.
    // Parameter verifikasiCfg berisi {wajib, adaReferensi, url}: bila wajib, tombol presensi hanya aktif setelah hasil Face Recognition dan Liveness Detection dapat diverifikasi (bukan Tidak Dapat Diverifikasi) dan foto galeri belum pernah digunakan menurut pemeriksaan awal ke server (url), dan server tetap menilai ulang saat presensi dikirim; hasil verifikasinya tidak ditampilkan kepada karyawan.
    Alpine.data('presensiForm', (radiusAktif = false, fotoAktif = false, galeriAktif = true, titik = {}, liveness = null, verifikasiCfg = null) => ({
        radiusAktif,
        fotoAktif,
        // Menentukan apakah tombol "Pilih dari Galeri" ditampilkan; nilainya dikirim server berdasarkan Karyawan::bolehGaleri(). Server tetap memvalidasi ulang (lihat PresensiController), sehingga menyembunyikan tombol ini murni untuk pengalaman pengguna, bukan satu-satunya pertahanan.
        galeriAktif,
        titik,
        // Menyimpan tantangan Liveness Detection dari server, tampilan status tantangan di layar kamera, sesi pemeriksaan yang sedang berjalan, dan hasil pengukuran yang dikirim bersama presensi.
        livenessTantangan: liveness,
        livenessUI: { tahap: '', pesan: '', lolos: false },
        _livenessSesi: null,
        livenessHasil: null,
        // Menyimpan pengaturan verifikasi wajib dan status pemeriksaan foto saat ini: kosong, memeriksa, ok (dapat diverifikasi sehingga presensi boleh dikirim), atau gagal beserta pesan peringatannya.
        verifikasiCfg,
        verifikasi: { status: '', pesan: '' },
        latitude: '',
        longitude: '',
        // Menyimpan akurasi lokasi (meter) yang dilaporkan browser (pos.coords.accuracy) dan dikirim ke server sebagai sinyal tambahan validasi radius (lihat PresensiController::validasiLokasiFoto()).
        accuracy: '',
        // Menyimpan waktu (Date.now()) pembacaan GPS yang sedang dipakai untuk memastikan lokasi yang dikirim tidak basi.
        lokasiWaktu: 0,
        // Menentukan status pengambilan lokasi, yaitu mencari, siap, kurang, gagal, atau nonaktif.
        lokasiStatus: radiusAktif ? 'mencari' : 'nonaktif',
        lokasiPesan: '',
        // Menyimpan pesan penolakan dari server atau kegagalan kirim yang ditampilkan tetap di form (bukan hanya toast yang cepat hilang).
        kesalahan: '',
        fotoPreview: null,
        // Menyimpan Promise hasil pemeriksaan wajah (Face Recognition) pada foto yang dipilih beserta teks informasinya untuk karyawan; pemeriksaan berjalan di latar belakang begitu foto diambil, hasilnya dikirim bersama presensi, dan server yang memutuskan statusnya.
        faceJanji: null,
        faceInfo: '',
        // Menandai asal foto (kamera dari getUserMedia() langsung, atau galeri dari input file) yang dikirim ke server sebagai jejak audit pada kolom sumber_foto_masuk/pulang.
        sumberFoto: '',
        kameraAktif: false,
        kameraError: '',
        stream: null,
        // Menandai foto dari galeri sedang dikecilkan/dikonversi agar tombol submit tidak aktif lebih dulu.
        memprosesFoto: false,
        // Menentukan status pengiriman form untuk menonaktifkan tombol submit dan menampilkan status "Memproses..." agar karyawan tidak menekan tombol berulang kali saat unggah foto berjalan lambat.
        mengirim: false,
        // Menampung teks tahap proses pengiriman yang sedang berjalan (memeriksa lokasi, memeriksa wajah, mengirim) agar karyawan tahu sistem sedang bekerja dan tidak macet.
        tahap: '',
        // Menandai presensi sudah diterima server beserta pesan konfirmasi yang ditampilkan sebelum halaman dimuat ulang.
        selesai: false,
        pesanSelesai: '',
        // Menandai hasil pengiriman belum pasti (misalnya koneksi terputus atau server terlalu lama membalas) sehingga tombol Muat Ulang ditampilkan agar karyawan dapat memeriksa status presensi yang sebenarnya.
        perluMuatUlang: false,
        // Menyimpan data internal pencarian lokasi, yaitu ID pemantauan GPS, penghitung waktu, pembacaan terbaik, dan pesan galat terakhir.
        _watchId: null,
        _timer: null,
        _terbaik: null,
        _pesanGalat: '',

        // Menyiapkan pengambilan lokasi GPS saat komponen dimuat serta menghentikan kamera dan pencarian lokasi bila pengguna meninggalkan halaman; saat tab kembali dibuka setelah lama ditinggal, lokasi dicari ulang agar tidak memakai pembacaan lama.
        init() {
            // Menyimpan elemen form presensi saat inisialisasi karena this.$el pada metode lain mengikuti elemen pemicu (misalnya tombol atau input foto), bukan form, sehingga token CSRF tidak ditemukan.
            this._form = this.$el;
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

        // Mengelompokkan fungsi pengambilan dan validasi lokasi GPS di sisi browser.

        // Mengambil akurasi pembacaan untuk teks tampilan, dibulatkan ke meter.
        get akurasiTeks() {
            return this.accuracy === '' ? '' : Math.round(this.accuracy);
        },

        // Menghitung jarak (meter) pembacaan saat ini ke titik presensi sebagai informasi; bernilai null bila titik presensi belum diatur atau lokasi belum terbaca.
        get jarakKeTitik() {
            if (!this.titik || this.titik.lat == null || this.titik.lon == null || this.latitude === '') return null;
            return Math.round(hitungJarakMeter(this.latitude, this.longitude, this.titik.lat, this.titik.lon));
        },

        // Menentukan apakah posisi jelas berada di luar radius dengan memperhitungkan ketidakpastian GPS (aturan yang sama dengan server).
        get jelasDiLuarRadius() {
            const jarak = this.jarakKeTitik;
            return jarak !== null && jarak - Number(this.accuracy) > Number(this.titik.radius);
        },

        // Memulai pencarian lokasi dengan membaca GPS terus-menerus hingga maksimal WAKTU_CARI_MS dan menyimpan pembacaan dengan akurasi terbaik; pembacaan pertama sering kasar (berbasis WiFi/menara seluler) sehingga satu pembacaan saja dapat membuat jarak ditolak padahal posisi sebenarnya sudah sesuai.
        mulaiLokasi() {
            this.hentikanLokasi();

            // Memastikan halaman dibuka pada konteks aman (HTTPS atau localhost) karena Geolocation hanya tersedia di konteks tersebut.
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

            // Mengosongkan hasil pembacaan sebelumnya sebelum pencarian baru dimulai.
            this.lokasiStatus = 'mencari';
            this.lokasiPesan = '';
            this._terbaik = null;
            this._pesanGalat = '';
            this.latitude = '';
            this.longitude = '';
            this.accuracy = '';

            // Memantau posisi GPS dengan akurasi tinggi tanpa memakai cache posisi, dan menghentikan pencarian secara otomatis setelah WAKTU_CARI_MS.
            this._watchId = navigator.geolocation.watchPosition(
                (pos) => this.terimaPosisi(pos),
                (err) => this.galatLokasi(err),
                { enableHighAccuracy: true, maximumAge: 0, timeout: WAKTU_CARI_MS }
            );
            this._timer = setTimeout(() => this.selesaiMencari(), WAKTU_CARI_MS);
        },

        // Menangani satu pembacaan GPS: disimpan bila lebih akurat dari yang sudah ada, dan pencarian dihentikan lebih awal bila akurasinya sudah baik (AKURASI_BAIK_M).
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

        // Menangani kegagalan membaca GPS: kegagalan sementara (timeout) diabaikan selama masih ada pembacaan lain, sedangkan penolakan izin langsung menghentikan pencarian.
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

        // Mengakhiri pencarian lokasi dan menetapkan statusnya (gagal, kurang, atau siap) berdasarkan pembacaan terbaik yang didapat.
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

        // Menghentikan pembacaan GPS beserta penghitung waktunya.
        hentikanLokasi() {
            if (this._watchId !== null && navigator.geolocation) navigator.geolocation.clearWatch(this._watchId);
            if (this._timer !== null) clearTimeout(this._timer);
            this._watchId = null;
            this._timer = null;
        },

        // Menangani tombol "Perbarui Lokasi" dengan mengosongkan pesan penolakan sebelumnya dan mencari lokasi ulang tanpa memuat ulang halaman, sehingga foto yang sudah diambil tetap ada.
        perbaruiLokasi() {
            // Mencegah pencarian lokasi ulang saat presensi sedang dikirim karena akan mengosongkan koordinat yang akan dikirim.
            if (this.mengirim) return;
            this.kesalahan = '';
            this.mulaiLokasi();
        },

        // Memastikan pembacaan lokasi yang akan dikirim tidak basi: bila lebih tua dari UMUR_MAKS_MS (misalnya halaman dibiarkan terbuka lama), lokasi diambil ulang sekali tepat sebelum kirim; mengembalikan false bila gagal atau akurasinya di atas batas.
        async pastikanLokasiSegar() {
            if (!this.radiusAktif) return true;

            const t = this._terbaik;
            if (t && Date.now() - t.waktu <= UMUR_MAKS_MS) return true;

            this.hentikanLokasi();
            // Mengambil satu pembacaan lokasi baru dengan akurasi tinggi dan batas waktu 10 detik.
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
            // Menentukan status lokasi dari akurasi pembacaan baru, beserta pesan peringatan bila akurasinya masih rendah.
            this.lokasiStatus = pos.coords.accuracy <= AKURASI_MAKS_M ? 'siap' : 'kurang';
            if (this.lokasiStatus === 'kurang') {
                this.lokasiPesan = 'Akurasi GPS masih rendah (±' + Math.round(pos.coords.accuracy) + ' m). Pindah ke area terbuka atau dekat jendela, lalu tekan "Perbarui Lokasi".';
            }
            return this.lokasiStatus === 'siap';
        },

        // Menentukan apakah form sudah boleh dikirim, yaitu ketika lokasi (jika diwajibkan) sudah siap dan foto (jika diwajibkan) sudah tersedia serta selesai diproses.
        get bisaSubmit() {
            const lokasiSiap = !this.radiusAktif || this.lokasiStatus === 'siap';
            const fotoSiap = !this.fotoAktif || (!!this.fotoPreview && !this.memprosesFoto);

            // Menahan tombol presensi sampai hasil verifikasi foto (Face Recognition dan Liveness Detection) dapat diverifikasi bila verifikasi diwajibkan.
            const verifikasiSiap = !this.fotoAktif || !this.verifikasiCfg || !this.verifikasiCfg.wajib || this.verifikasi.status === 'ok';

            return lokasiSiap && fotoSiap && verifikasiSiap;
        },

        // Mengelompokkan fungsi pengiriman presensi ke server.

        // Mengirim presensi lewat fetch() secara terlihat oleh karyawan: setiap tahap (memeriksa lokasi, memeriksa wajah, mengirim) ditampilkan di form, pengiriman dibatasi waktu agar tidak menggantung, dan hasilnya selalu dijelaskan, yaitu berhasil (konfirmasi lalu halaman dimuat ulang) atau ditolak/gagal (pesan tetap di form).
        async kirim() {
            if (this.mengirim) return;

            // Menolak pengiriman bila verifikasi diwajibkan tetapi foto belum dapat diverifikasi sebagai pengaman tambahan; server tetap menilai ulang setiap presensi yang dikirim.
            if (this.fotoAktif && this.verifikasiCfg && this.verifikasiCfg.wajib && this.verifikasi.status !== 'ok') {
                this.kesalahan = this.verifikasi.pesan || 'Foto belum dapat diverifikasi. Silakan ambil foto ulang.';
                return;
            }

            const form = this.$el;
            // Menangani kondisi browser yang sangat lama dengan mengirim form secara biasa (server membalas dengan redirect dan toast).
            if (typeof fetch === 'undefined' || typeof FormData === 'undefined') {
                form.submit();
                return;
            }

            // Mengosongkan status pengiriman sebelumnya, lalu menandai proses pengiriman dimulai.
            this.kesalahan = '';
            this.perluMuatUlang = false;
            this.selesai = false;
            this.mengirim = true;
            this.tahap = this.radiusAktif ? 'Memeriksa lokasi Anda...' : 'Menyiapkan presensi...';
            // Menandai halaman akan dimuat ulang (setelah berhasil atau karena status perlu disegarkan) sehingga tombol tetap nonaktif sampai itu terjadi.
            let akanMuatUlang = false;
            let batasWaktu = null;

            try {
                // Memastikan lokasi yang dikirim masih segar; bila gagal, pengiriman dihentikan dengan pesan kesalahan.
                if (!(await this.pastikanLokasiSegar())) {
                    this.kesalahan = this.lokasiPesan || 'Lokasi belum bisa diperbarui. Pastikan GPS aktif, lalu tekan \"Perbarui Lokasi\" dan coba lagi.';
                    return;
                }

                // Mengumpulkan data form dan menimpa koordinat GPS dengan pembacaan terbaru bila radius lokasi aktif.
                const data = new FormData(form);
                if (this.radiusAktif) {
                    data.set('latitude', this.latitude);
                    data.set('longitude', this.longitude);
                    data.set('accuracy', this.accuracy);
                }
                data.set('sumber_foto', this.sumberFoto);
                // Menyertakan hasil pengukuran Liveness Detection (bila foto diambil dari kamera); server menilai ulang dan menolak presensi bila hasilnya Tidak Dapat Diverifikasi, sedangkan foto dari galeri tidak memakai liveness sehingga tidak dinilai.
                data.set('liveness', this.livenessHasil && this.sumberFoto === 'kamera' ? JSON.stringify(this.livenessHasil) : '');
                // Menyertakan sidik wajah foto presensi (bila berhasil dihitung); bila wajah tidak terdeteksi, field dikirim kosong dan server menolak presensi karena wajah Tidak Dapat Diverifikasi.
                if (this.fotoAktif && this.faceJanji) {
                    this.tahap = 'Memeriksa wajah pada foto...';
                    const wajah = await Promise.race([this.faceJanji, new Promise((r) => setTimeout(() => r({ status: 'gagal' }), 45000))]);
                    data.set('face_descriptor', wajah && wajah.descriptor ? JSON.stringify(wajah.descriptor) : '');
                }

                this.tahap = 'Mengirim presensi...';
                // Mengirim presensi ke server dengan pembatalan otomatis setelah BATAS_KIRIM_MS agar tidak menggantung tanpa akhir.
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

                // Menampilkan konfirmasi berhasil lebih dahulu, lalu memuat ulang halaman untuk menampilkan status presensi terbaru.
                if (res.ok && hasil && hasil.ok) {
                    akanMuatUlang = true;
                    this.pesanSelesai = hasil.message || 'Presensi berhasil dicatat.';
                    this.selesai = true;
                    setTimeout(() => window.location.reload(), JEDA_MUAT_ULANG_MS);
                    return;
                }

                // Menangani respons penolakan atau respons tak terduga dari server.
                akanMuatUlang = this.tampilkanPenolakan(res, hasil);
            } catch (e) {
                // Menangani kondisi ketika balasan server tidak diterima (waktu habis atau koneksi terputus): presensi bisa saja sudah tersimpan sehingga karyawan diarahkan memeriksa status sebelum mencoba lagi.
                this.perluMuatUlang = true;
                this.kesalahan = e && e.name === 'AbortError'
                    ? 'Server terlalu lama merespons. Presensi Anda mungkin sudah tercatat; muat ulang halaman untuk memastikan statusnya sebelum mencoba lagi.'
                    : 'Gagal terhubung ke server. Periksa koneksi internet Anda lalu coba lagi. Bila Anda sudah sempat menekan tombol, muat ulang halaman untuk memastikan presensi belum tercatat.';
                if (window.showToast) window.showToast('error', this.kesalahan);
            } finally {
                // Membersihkan penghitung waktu dan status tahap, serta mengaktifkan kembali tombol kecuali halaman akan dimuat ulang.
                if (batasWaktu !== null) clearTimeout(batasWaktu);
                this.tahap = '';
                if (!akanMuatUlang) this.mengirim = false;
            }
        },

        // Menerjemahkan respons penolakan atau respons tak terduga menjadi pesan di form, lalu menyiapkan langkah lanjutan sesuai kode alasan penolakan: lokasi dicari ulang otomatis, foto galeri yang tidak diizinkan dikosongkan, dan kode sudah_tercatat (presensi sebenarnya sudah masuk) memuat ulang halaman otomatis.
        tampilkanPenolakan(res, hasil) {
            const status = res.status;
            const kode = hasil && hasil.kode;
            // Menentukan pesan yang ditampilkan berdasarkan status HTTP dan isi respons server.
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
            // Menampilkan tombol Muat Ulang apabila hasil belum pasti atau sesi berakhir agar karyawan dapat memeriksa status presensi yang sebenarnya.
            this.perluMuatUlang = !hasil || status === 419 || kode === 'sudah_tercatat';
            if (window.showToast) window.showToast('error', pesan);

            // Menangani kondisi ketika presensi sebenarnya sudah tersimpan (misalnya terkirim dua kali) dengan memuat ulang halaman otomatis agar tampilan menunjukkan status terbaru.
            if (kode === 'sudah_tercatat') {
                this.kesalahan = pesan + ' Halaman akan dimuat ulang otomatis.';
                setTimeout(() => window.location.reload(), 2500);
                return true;
            }

            // Menangani penolakan verifikasi dari server: foto dikosongkan agar karyawan mengulang pengambilan foto dengan tantangan liveness yang baru, dan tombol presensi tetap nonaktif sampai hasilnya dapat diverifikasi.
            if (kode === 'verifikasi') {
                this.ulangiFoto();
                this.verifikasi = { status: 'gagal', pesan };
                if (hasil && hasil.tantangan_baru) this.livenessTantangan = hasil.tantangan_baru;
            }

            // Mencari lokasi ulang secara otomatis ketika penolakan berkaitan dengan akurasi atau posisi di luar radius.
            if (['akurasi', 'lokasi_batas', 'lokasi_luar'].includes(kode) && this.radiusAktif) this.mulaiLokasi();
            // Mengosongkan foto ketika server menolak foto dari galeri.
            if (kode === 'galeri') this.ulangiFoto();

            return false;
        },

        // Memuat ulang halaman untuk menampilkan status presensi yang sebenarnya, dipakai tombol Muat Ulang pada pesan kesalahan.
        muatUlang() {
            window.location.reload();
        },

        // Mengelompokkan fungsi pengambilan dan pemrosesan foto presensi.

        // Membuka akses kamera depan perangkat melalui getUserMedia agar karyawan dapat mengambil foto selfie langsung untuk presensi.
        async bukaKamera() {
            this.kameraError = '';
            // Menentukan saran tambahan pada pesan kesalahan kamera sesuai izin galeri karyawan.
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
                    // Memulai tantangan Liveness Detection setelah kamera tampil.
                    this.mulaiLiveness();
                });
            } catch (e) {
                // Menangani kondisi ketika akses kamera ditolak atau gagal dengan pesan sesuai penyebabnya.
                if (e && e.name === 'NotAllowedError') {
                    this.kameraError = 'Izin kamera ditolak. Izinkan akses kamera untuk situs ini di pengaturan browser, lalu coba lagi.' + saranGaleri;
                } else if (e && e.name === 'NotFoundError') {
                    this.kameraError = 'Kamera tidak ditemukan di perangkat ini.' + saranGaleri;
                } else {
                    this.kameraError = 'Kamera tidak bisa dibuka (mungkin sedang dipakai aplikasi lain).' + saranGaleri;
                }
            }
        },
        // Memulai tantangan Liveness Detection pada video kamera yang sedang aktif; bila fitur dimatikan atau pustakanya tidak tersedia, pemeriksaan dilewati dan presensi berjalan seperti biasa.
        mulaiLiveness() {
            this._livenessSesi?.hentikan();
            this._livenessSesi = null;
            this.livenessHasil = null;
            this.livenessUI = { tahap: '', pesan: '', lolos: false };
            if (!this.livenessTantangan || !window.LivenessVerifier || !window.FaceVerifier || !this.$refs.video) return;

            this._livenessSesi = window.LivenessVerifier.mulai(this.$refs.video, this.livenessTantangan, (ubahan) => {
                this.livenessUI = ubahan;
            });
        },
        // Menghentikan stream kamera yang sedang aktif.
        tutupKamera() {
            // Menghentikan pemeriksaan liveness yang sedang berjalan bersama kamera.
            this._livenessSesi?.hentikan();
            this._livenessSesi = null;
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;
            this.kameraAktif = false;
        },
        // Mengambil foto selfie dari frame video kamera yang sedang berjalan, lalu menyimpannya sebagai file gambar JPEG.
        async ambilFoto() {
            const video = this.$refs.video;
            // Memastikan elemen video tersedia dan sudah memiliki dimensi gambar sebelum foto diambil.
            if (!video || !video.videoWidth) return;

            // Mengecilkan foto kamera (sisi terpanjang maksimal 800 px) agar ukuran file kecil; Face Recognition memakai kanvas 640 px sehingga akurasinya tidak terpengaruh.
            const skala = Math.min(1, 800 / Math.max(video.videoWidth, video.videoHeight));
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(video.videoWidth * skala));
            canvas.height = Math.max(1, Math.round(video.videoHeight * skala));
            const ctx = canvas.getContext('2d');
            // Membalik arah gambar secara horizontal agar foto yang tersimpan sesuai arah sebenarnya, karena tampilan video di layar sudah dibalik seperti cermin melalui CSS.
            ctx.translate(canvas.width, 0);
            ctx.scale(-1, 1);
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

            // Menunggu sidik wajah awal liveness selesai (biasanya sudah selesai) lalu mengambil hasil pengukuran liveness pada saat foto diambil, sebelum kamera ditutup, untuk dikirim bersama presensi.
            this.memprosesFoto = true;
            if (this._livenessSesi) await this._livenessSesi.siap();
            this.livenessHasil = this._livenessSesi ? this._livenessSesi.ambilHasil() : null;

            canvas.toBlob((blob) => {
                this.memprosesFoto = false;
                // Memastikan proses pengambilan gambar dari kamera menghasilkan data foto sebelum disimpan.
                if (!blob) return;
                this.setFoto(new File([blob], 'selfie-presensi.jpg', { type: 'image/jpeg' }));
                this.sumberFoto = 'kamera';
                this.tutupKamera();
                // Memeriksa Face Recognition dan Liveness Detection foto ini ke server agar tombol presensi hanya aktif bila keduanya Terverifikasi.
                this.periksaVerifikasi();
            }, 'image/jpeg', 0.72);
        },

        // Mengecilkan foto (sisi terpanjang maksimal 800 px) dan mengonversinya ke JPEG: foto langsung dari kamera HP sering berukuran besar sehingga melewati batas ukuran server, sedangkan hasil konversi jauh lebih kecil, formatnya selalu JPEG (menghindari penolakan format seperti HEIC), dan metadata EXIF ikut terbuang.
        async kecilkanFoto(file, sisiMaks = 800, kualitas = 0.72) {
            const gambar = await muatGambar(file);
            const lebar = gambar.width || gambar.naturalWidth;
            const tinggi = gambar.height || gambar.naturalHeight;
            const skala = Math.min(1, sisiMaks / Math.max(lebar, tinggi));

            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(lebar * skala));
            canvas.height = Math.max(1, Math.round(tinggi * skala));
            const ctx = canvas.getContext('2d');
            // Menggunakan latar putih agar gambar PNG transparan tidak menjadi hitam saat dikonversi ke JPEG.
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(gambar, 0, 0, canvas.width, canvas.height);
            if (gambar.close) gambar.close();

            const blob = await new Promise((selesai) => canvas.toBlob(selesai, 'image/jpeg', kualitas));
            if (!blob) throw new Error('Gagal mengonversi gambar');
            return new File([blob], 'presensi-galeri.jpg', { type: 'image/jpeg' });
        },

        // Menangani kondisi ketika karyawan memilih foto secara manual dari galeri perangkat: foto dikecilkan dan dikonversi terlebih dahulu sebelum disimpan sebagai foto presensi.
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
                // Memeriksa foto galeri (khusus karyawan dengan izin galeri berlaku): hanya Face Recognition dan pemakaian ulang foto yang dinilai, sedangkan liveness tidak dipakai dan tidak diberi status.
                this.periksaVerifikasi();
            } catch (e) {
                // Menangani kondisi ketika foto tidak dapat diproses dengan mengosongkan pilihan dan menampilkan pesan kesalahan.
                input.value = '';
                this.kameraError = 'Foto ini tidak bisa diproses (format tidak didukung browser). Pilih foto JPG/PNG lain atau ambil foto lewat kamera.';
            } finally {
                this.memprosesFoto = false;
            }
        },

        // Menyimpan file foto (dari kamera atau galeri) ke input file sesungguhnya agar ikut terkirim bersama form, sekaligus menampilkan pratinjaunya dan memulai pemeriksaan wajah.
        setFoto(file) {
            // Menyalin file yang diambil/dipilih ke input type=file yang sesungguhnya agar ikut terkirim seperti unggahan file biasa.
            const dt = new DataTransfer();
            dt.items.add(file);
            if (this.$refs.inputFoto) this.$refs.inputFoto.files = dt.files;

            // Menampilkan pratinjau foto dalam bentuk data URL.
            const reader = new FileReader();
            reader.onload = (e) => { this.fotoPreview = e.target.result; };
            reader.readAsDataURL(file);

            // Memulai pemeriksaan wajah di latar belakang untuk foto yang baru diambil/dipilih.
            this.faceInfo = 'Memeriksa wajah...';
            this.faceJanji = window.FaceVerifier
                ? window.FaceVerifier.hitungDescriptor(file).then((h) => {
                    // Mengosongkan teks bila wajah terdeteksi karena hasil verifikasi tidak diberitahukan kepada karyawan; teks hanya tampil bila wajah tidak terdeteksi.
                    this.faceInfo = h.status === 'ok'
                        ? ''
                        : (this.verifikasiCfg && this.verifikasiCfg.wajib
                            ? 'Wajah tidak terdeteksi pada foto ini. Ambil ulang foto dengan wajah menghadap kamera dan cahaya cukup.'
                            : 'Wajah tidak terdeteksi pada foto ini. Presensi tetap dapat dikirim, tetapi status verifikasi wajah: Tidak Dapat Diverifikasi.');
                    return h;
                })
                : Promise.resolve({ status: 'gagal' });
        },
        // Menghapus pratinjau foto yang sudah diambil agar karyawan dapat mengambil ulang foto presensi.
        ulangiFoto() {
            this.fotoPreview = null;
            this.faceJanji = null;
            this.faceInfo = '';
            this.livenessHasil = null;
            this.verifikasi = { status: '', pesan: '' };
            this.sumberFoto = '';
            if (this.$refs.inputFoto) this.$refs.inputFoto.value = '';
        },

        // Mengambil token CSRF dari form presensi (disimpan saat init) atau dari input _token mana pun pada halaman karena token sesi sama untuk semua form; bernilai kosong bila tidak ditemukan.
        tokenCsrf() {
            const input = (this._form && this._form.querySelector('input[name="_token"]')) || document.querySelector('input[name="_token"]');

            return input ? input.value : '';
        },

        // Memeriksa Face Recognition dan Liveness Detection foto yang baru diambil ke server sebelum presensi dikirim: status ok bila hasilnya dapat diverifikasi (Terverifikasi atau Tidak Terverifikasi, Lolos atau Tidak Lolos) tanpa menampilkan hasilnya, sedangkan hasil Tidak Dapat Diverifikasi atau foto galeri yang sudah pernah digunakan menampilkan peringatan dan meminta karyawan mengulang dengan tantangan liveness baru dari server.
        async periksaVerifikasi() {
            // Melewati pemeriksaan bila verifikasi tidak diwajibkan; presensi mengikuti aturan lama (hasil hanya dicatat).
            if (!this.verifikasiCfg || !this.verifikasiCfg.wajib) {
                this.verifikasi = { status: 'ok', pesan: '' };
                return;
            }

            // Menolak foto galeri bila izin galeri tidak berlaku serta karyawan tanpa foto referensi tanpa menghubungi server karena keduanya tidak dapat diperbaiki dengan memeriksa ulang.
            if (this.sumberFoto === 'galeri' && !this.verifikasiCfg.bolehGaleri) {
                this.verifikasi = { status: 'gagal', pesan: 'Foto dari galeri tidak diizinkan untuk akun Anda. Gunakan kamera untuk mengambil foto atau hubungi admin.' };
                return;
            }
            if (!this.verifikasiCfg.adaReferensi) {
                this.verifikasi = { status: 'gagal', pesan: 'Foto referensi wajah Anda belum tersedia sehingga wajah tidak dapat diverifikasi. Hubungi admin untuk mengunggah foto referensi Anda.' };
                return;
            }

            const galeri = this.sumberFoto === 'galeri';
            const janji = this.faceJanji;
            const hasilLiveness = this.livenessHasil;
            this.verifikasi = { status: 'memeriksa', pesan: 'Memeriksa foto...' };

            try {
                // Menunggu sidik wajah foto selesai dihitung (dengan batas waktu), lalu mengirimnya bersama hasil liveness ke server.
                const wajah = await Promise.race([janji, new Promise((r) => setTimeout(() => r({ status: 'gagal' }), 45000))]);
                if (janji !== this.faceJanji) return;

                const data = new FormData();
                const token = this.tokenCsrf();
                data.set('_token', token);
                data.set('face_descriptor', wajah && wajah.descriptor ? JSON.stringify(wajah.descriptor) : '');
                // Foto galeri hanya dinilai Face Recognition-nya sehingga hasil liveness tidak dikirim.
                data.set('liveness', !galeri && hasilLiveness ? JSON.stringify(hasilLiveness) : '');
                data.set('sumber_foto', galeri ? 'galeri' : 'kamera');
                // Menyertakan foto galeri agar server dapat memeriksa apakah foto sudah pernah digunakan pada presensi sebelumnya (foto lama).
                const berkasFoto = this.$refs.inputFoto && this.$refs.inputFoto.files ? this.$refs.inputFoto.files[0] : null;
                if (galeri && berkasFoto) data.set('foto', berkasFoto);
                const res = await fetch(this.verifikasiCfg.url, {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                });
                const hasil = await res.json().catch(() => null);
                // Mengabaikan hasil bila karyawan sudah mengambil ulang foto selama pemeriksaan berjalan.
                if (janji !== this.faceJanji) return;

                // Menandai foto dapat dikirim tanpa pesan karena hasil verifikasi tidak diberitahukan kepada karyawan saat presensi.
                if (res.ok && hasil && hasil.lolos) {
                    this.verifikasi = { status: 'ok', pesan: '' };
                    return;
                }

                // Menerima tantangan baru dari server (untuk foto kamera) agar pengambilan foto berikutnya memakai tantangan yang berlaku.
                if (hasil && hasil.tantangan_baru) this.livenessTantangan = hasil.tantangan_baru;
                this.verifikasi = {
                    status: 'gagal',
                    pesan: res.status === 419
                        ? 'Sesi Anda berakhir. Muat ulang halaman lalu coba lagi.'
                        : ((hasil && hasil.pesan) || 'Pemeriksaan wajah belum dapat diselesaikan. Ambil ulang foto lalu coba lagi.'),
                };
            } catch (e) {
                if (janji !== this.faceJanji) return;
                this.verifikasi = { status: 'gagal', pesan: 'Pemeriksaan wajah tidak dapat diselesaikan. Periksa koneksi internet Anda lalu ambil ulang foto.' };
            }
        },
    }));
});