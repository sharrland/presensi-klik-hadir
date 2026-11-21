// Digunakan untuk menjalankan Face Recognition di sisi browser tanpa server tambahan: memuat pustaka face-api beserta model hanya saat dibutuhkan (halaman presensi karyawan dan form foto karyawan),
// mengekstrak "sidik wajah" (vektor 128 angka) dari sebuah foto, lalu mengirimnya ke server; server yang membandingkan dan memutuskan statusnya (App\Support\FaceRecognition).
// Berkas pustaka dan model berada di public/assets/vendor/face-api/ (disajikan lokal, bukan dari CDN).
(function () {
    // Menentukan folder pustaka dari lokasi berkas ini agar tetap benar walaupun aplikasi berada di sub-folder (misalnya /klikhadir/public).
    const sumberSkrip = document.currentScript ? document.currentScript.src : '';
    const BASE = sumberSkrip.replace(/\/js\/face-verifier\.js.*$/, '/vendor/face-api/');
    // Menentukan batas waktu maksimal (40 detik) untuk proses pemeriksaan wajah.
    const BATAS_WAKTU_MS = 40000;

    // Menyimpan Promise pemuatan model agar pustaka dan model hanya dimuat sekali per halaman.
    let janjiModel = null;

    // Memuat satu berkas skrip secara dinamis dan menunggu sampai selesai dimuat.
    function muatSkrip(src) {
        return new Promise((selesai, gagal) => {
            const el = document.createElement('script');
            el.src = src;
            el.onload = selesai;
            el.onerror = () => gagal(new Error('Gagal memuat ' + src));
            document.head.appendChild(el);
        });
    }

    // Memuat pustaka dan tiga model (detektor wajah ringan, titik wajah, pengenalan wajah) sekali saja per halaman.
    function muatModel() {
        if (!janjiModel) {
            janjiModel = (async () => {
                if (!window.faceapi) await muatSkrip(BASE + 'face-api.js');
                const fa = window.faceapi;
                // Mencoba memakai backend webgl; bila gagal, proses dilanjutkan dengan backend bawaan (cpu).
                try { await fa.tf.setBackend('webgl'); } catch (e) {}
                await fa.tf.ready();
                await Promise.all([
                    fa.nets.tinyFaceDetector.loadFromUri(BASE + 'model'),
                    fa.nets.faceLandmark68TinyNet.loadFromUri(BASE + 'model'),
                    fa.nets.faceRecognitionNet.loadFromUri(BASE + 'model'),
                ]);
                return fa;
            })();
            // Menangani kondisi ketika pemuatan gagal dengan mengosongkan janjiModel agar pemuatan dapat dicoba ulang.
            janjiModel.catch(() => { janjiModel = null; });
        }
        return janjiModel;
    }

    // Menggambar foto ke canvas dengan sisi terpanjang dibatasi (orientasi EXIF diterapkan otomatis oleh createImageBitmap), dengan latar putih agar gambar transparan tidak menjadi hitam.
    async function keCanvas(berkas, sisiMaks) {
        const bmp = await createImageBitmap(berkas);
        const skala = Math.min(1, sisiMaks / Math.max(bmp.width, bmp.height));
        const kanvas = document.createElement('canvas');
        kanvas.width = Math.max(1, Math.round(bmp.width * skala));
        kanvas.height = Math.max(1, Math.round(bmp.height * skala));
        const ctx = kanvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, kanvas.width, kanvas.height);
        ctx.drawImage(bmp, 0, 0, kanvas.width, kanvas.height);
        bmp.close?.();
        return kanvas;
    }

    // Membatasi waktu proses sesuai BATAS_WAKTU_MS agar presensi tidak tertahan lama bila perangkat lambat.
    function denganBatasWaktu(janji) {
        return Promise.race([janji, new Promise((_, tolak) => setTimeout(() => tolak(new Error('waktu habis')), BATAS_WAKTU_MS))]);
    }

    // Mendeteksi wajah pada canvas dan mengembalikan sidik wajah dari wajah terbesar; dilakukan dua percobaan dengan pengaturan yang lebih longgar pada percobaan kedua.
    async function deteksi(kanvas, referensi) {
        const fa = await muatModel();
        let hasil = [];
        // Mencoba deteksi dengan ukuran input dan ambang skor yang berbeda, lalu berhenti begitu ada wajah yang terdeteksi.
        for (const [ukuran, ambang] of [[416, 0.5], [608, 0.35]]) {
            hasil = await fa.detectAllFaces(kanvas, new fa.TinyFaceDetectorOptions({ inputSize: ukuran, scoreThreshold: ambang }))
                .withFaceLandmarks(true).withFaceDescriptors();
            if (hasil.length) break;
        }
        // Menangani kondisi ketika tidak ada wajah yang terdeteksi dengan mengembalikan status tidak_terdeteksi.
        if (!hasil.length) return { status: 'tidak_terdeteksi' };

        // Mengurutkan wajah berdasarkan luas area dari yang terbesar.
        const luas = (d) => d.detection.box.width * d.detection.box.height;
        hasil.sort((a, b) => luas(b) - luas(a));
        // Menangani kondisi pada foto referensi: foto harus berisi satu wajah utama sehingga wajah lain yang ukurannya sebanding (minimal 35% dari luas wajah terbesar) dianggap tidak valid.
        if (referensi && hasil.length > 1 && luas(hasil[1]) >= luas(hasil[0]) * 0.35) {
            return { status: 'banyak_wajah', jumlah: hasil.length };
        }
        return { status: 'ok', descriptor: Array.from(hasil[0].descriptor), jumlah: hasil.length };
    }

    // Menyediakan objek global FaceVerifier yang dipakai oleh halaman presensi dan form foto karyawan.
    window.FaceVerifier = {
        // Menyediakan pemuatan pustaka dan model (sekali per halaman) agar dapat dipakai bersama oleh Liveness Detection (liveness-verifier.js).
        muat: muatModel,

        // Menghitung sidik wajah dari foto presensi (File/Blob); tidak pernah melempar error karena kegagalan dikembalikan sebagai status.
        async hitungDescriptor(berkas) {
            try {
                return await denganBatasWaktu((async () => deteksi(await keCanvas(berkas, 640), false))());
            } catch (e) {
                return { status: 'gagal', pesan: String(e && e.message || e) };
            }
        },

        // Menyiapkan foto referensi karyawan: dikecilkan (maksimal 1200 px, JPEG) lalu sidik wajahnya dihitung dari hasil kecilan tersebut agar sesuai dengan foto yang benar-benar tersimpan; mengembalikan { berkas, hasil }.
        async siapkanReferensi(berkas) {
            let kanvas;
            try {
                kanvas = await keCanvas(berkas, 1200);
            } catch (e) {
                return { berkas, hasil: { status: 'gagal', pesan: 'Foto tidak dapat dibaca browser.' } };
            }
            const blob = await new Promise((res) => kanvas.toBlob(res, 'image/jpeg', 0.9));
            const hasilBerkas = blob ? new File([blob], (berkas.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : berkas;
            try {
                return { berkas: hasilBerkas, hasil: await denganBatasWaktu(deteksi(kanvas, true)) };
            } catch (e) {
                return { berkas: hasilBerkas, hasil: { status: 'gagal', pesan: String(e && e.message || e) } };
            }
        },
    };

    // Digunakan untuk mendefinisikan komponen Alpine fotoKaryawanForm pada form "Foto Karyawan" di Master Data Karyawan (khusus admin): menampilkan foto saat ini, memilih/mengganti foto dengan deteksi wajah langsung, dan menghapus foto, serta mengisi input tersembunyi face_descriptor dan hapus_foto.
    document.addEventListener('alpine:init', () => {
        Alpine.data('fotoKaryawanForm', (urlAwal = '') => ({
            urlAwal,
            preview: urlAwal || null,
            adaFotoLama: !!urlAwal,
            descriptor: '',
            hapus: false,
            status: '',
            pesan: '',
            memproses: false,

            // Menangani pemilihan foto baru: memvalidasi tipe berkas, mengecilkan foto, mendeteksi wajah, lalu memasang hasilnya ke input file asli.
            async pilih(event) {
                const input = event.target;
                const file = input.files[0];
                if (!file) return;
                this.status = '';
                this.pesan = '';

                // Memastikan foto berformat JPG atau PNG sebelum diproses.
                if (!/\.(jpe?g|png)$/i.test(file.name) && !['image/jpeg', 'image/png'].includes(file.type)) {
                    return this.tolak(input, 'Foto hanya boleh berformat JPG atau PNG.');
                }

                this.memproses = true;
                // Memberi tahu komponen lain (event foto-memproses) bahwa pemrosesan foto sedang berjalan.
                window.dispatchEvent(new CustomEvent('foto-memproses', { detail: true }));
                try {
                    const { berkas, hasil } = await window.FaceVerifier.siapkanReferensi(file);
                    if (hasil.status === 'tidak_terdeteksi') return this.tolak(input, 'Wajah tidak terdeteksi pada foto ini. Gunakan foto wajah menghadap depan dengan cahaya cukup.');
                    if (hasil.status === 'banyak_wajah') return this.tolak(input, 'Terdeteksi lebih dari satu wajah. Gunakan foto yang hanya berisi satu orang.');

                    // Memasang foto hasil pemrosesan ke input file asli agar ikut terkirim bersama form.
                    const dt = new DataTransfer();
                    dt.items.add(berkas);
                    input.files = dt.files;
                    this.hapus = false;
                    this.pratinjau(berkas);
                    // Menyimpan sidik wajah (dibulatkan hingga enam desimal) sebagai JSON ke field tersembunyi ketika wajah terdeteksi.
                    if (hasil.status === 'ok') {
                        this.descriptor = JSON.stringify(hasil.descriptor.map((x) => Math.round(x * 1e6) / 1e6));
                        this.status = 'ok';
                        this.pesan = 'Wajah terdeteksi. Foto siap disimpan sebagai data referensi.';
                    } else {
                        // Menangani kondisi ketika pustaka tidak dapat dijalankan di browser ini: foto tetap dapat disimpan, tetapi tanpa sidik wajah.
                        this.descriptor = '';
                        this.status = 'gagal';
                        this.pesan = 'Pemeriksaan wajah tidak dapat dijalankan di browser ini. Foto tetap disimpan, tetapi Face Recognition belum aktif untuk karyawan ini.';
                    }
                // Mengakhiri status pemrosesan dan memberi tahu komponen lain bahwa pemrosesan foto sudah selesai.
                } finally {
                    this.memproses = false;
                    window.dispatchEvent(new CustomEvent('foto-memproses', { detail: false }));
                }
            },

            // Menolak foto yang tidak memenuhi syarat dengan mengosongkan pilihan agar tidak ikut terkirim.
            tolak(input, pesan) {
                input.value = '';
                this.descriptor = '';
                this.status = 'tolak';
                this.pesan = pesan;
                this.memproses = false;
                window.dispatchEvent(new CustomEvent('foto-memproses', { detail: false }));
            },

            // Menampilkan pratinjau foto yang baru dipilih dalam bentuk data URL, karena CSP tidak mengizinkan blob: untuk gambar.
            pratinjau(berkas) {
                const pembaca = new FileReader();
                pembaca.onload = (e) => { this.preview = e.target.result; };
                pembaca.readAsDataURL(berkas);
            },

            // Menghapus foto: membatalkan pilihan baru dan, bila sebelumnya sudah ada foto tersimpan, menandainya untuk dihapus saat disimpan.
            hapusFoto() {
                if (this.$refs.inputFoto) this.$refs.inputFoto.value = '';
                this.preview = null;
                this.descriptor = '';
                this.status = '';
                this.pesan = '';
                this.hapus = this.adaFotoLama;
            },
        }));
    });
})();