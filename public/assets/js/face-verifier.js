/*
 * Face Recognition di sisi browser (tanpa server tambahan). Memuat pustaka face-api + model HANYA saat dibutuhkan
 * (halaman presensi karyawan dan form foto karyawan), mengekstrak "sidik wajah" (vektor 128 angka) dari sebuah foto,
 * lalu mengirimnya ke server. Server yang membandingkan dan memutuskan status (App\Support\FaceRecognition).
 * Berkas pustaka & model ada di public/assets/vendor/face-api/ (disajikan lokal, bukan dari CDN).
 */
(function () {
    // Menentukan folder pustaka dari lokasi berkas ini, sehingga tetap benar walau aplikasi berada di sub-folder (mis. /klikhadir/public).
    const sumberSkrip = document.currentScript ? document.currentScript.src : '';
    const BASE = sumberSkrip.replace(/\/js\/face-verifier\.js.*$/, '/vendor/face-api/');
    const BATAS_WAKTU_MS = 40000;

    let janjiModel = null;

    // Memuat satu berkas skrip secara dinamis dan menunggu sampai selesai.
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
                try { await fa.tf.setBackend('webgl'); } catch (e) { /* lanjut dengan backend bawaan (cpu) */ }
                await fa.tf.ready();
                await Promise.all([
                    fa.nets.tinyFaceDetector.loadFromUri(BASE + 'model'),
                    fa.nets.faceLandmark68TinyNet.loadFromUri(BASE + 'model'),
                    fa.nets.faceRecognitionNet.loadFromUri(BASE + 'model'),
                ]);
                return fa;
            })();
            janjiModel.catch(() => { janjiModel = null; });
        }
        return janjiModel;
    }

    // Menggambar foto ke canvas dengan sisi terpanjang dibatasi (orientasi EXIF diterapkan otomatis oleh createImageBitmap).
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

    // Membatasi waktu proses agar presensi tidak tertahan lama bila perangkat lambat.
    function denganBatasWaktu(janji) {
        return Promise.race([janji, new Promise((_, tolak) => setTimeout(() => tolak(new Error('waktu habis')), BATAS_WAKTU_MS))]);
    }

    // Mendeteksi wajah pada canvas dan mengembalikan sidik wajah wajah terbesar. Dua percobaan (lebih longgar pada percobaan kedua).
    async function deteksi(kanvas, referensi) {
        const fa = await muatModel();
        let hasil = [];
        for (const [ukuran, ambang] of [[416, 0.5], [608, 0.35]]) {
            hasil = await fa.detectAllFaces(kanvas, new fa.TinyFaceDetectorOptions({ inputSize: ukuran, scoreThreshold: ambang }))
                .withFaceLandmarks(true).withFaceDescriptors();
            if (hasil.length) break;
        }
        if (!hasil.length) return { status: 'tidak_terdeteksi' };

        const luas = (d) => d.detection.box.width * d.detection.box.height;
        hasil.sort((a, b) => luas(b) - luas(a));
        // Untuk foto referensi, foto harus berisi satu wajah utama: wajah lain yang ukurannya sebanding dianggap tidak valid.
        if (referensi && hasil.length > 1 && luas(hasil[1]) >= luas(hasil[0]) * 0.35) {
            return { status: 'banyak_wajah', jumlah: hasil.length };
        }
        return { status: 'ok', descriptor: Array.from(hasil[0].descriptor), jumlah: hasil.length };
    }

    window.FaceVerifier = {
        // Menghitung sidik wajah dari foto presensi (File/Blob). Tidak pernah melempar error: kegagalan dikembalikan sebagai status.
        async hitungDescriptor(berkas) {
            try {
                return await denganBatasWaktu((async () => deteksi(await keCanvas(berkas, 640), false))());
            } catch (e) {
                return { status: 'gagal', pesan: String(e && e.message || e) };
            }
        },

        // Menyiapkan foto referensi karyawan: dikecilkan (maks 1200px, JPEG) lalu dihitung sidik wajahnya dari hasil kecilan itu
        // (agar sidik wajah sesuai dengan foto yang benar-benar tersimpan). Mengembalikan { berkas, hasil }.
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

    // Komponen form "Foto Karyawan" pada Master Data Karyawan (hanya admin). Menampilkan foto saat ini, memilih/mengganti foto
    // dengan deteksi wajah langsung, dan menghapus foto. Mengisi input tersembunyi face_descriptor dan hapus_foto.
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

            // Menangani pemilihan foto baru: validasi tipe/ukuran, kecilkan, deteksi wajah, lalu pasang ke input file asli.
            async pilih(event) {
                const input = event.target;
                const file = input.files[0];
                if (!file) return;
                this.status = '';
                this.pesan = '';

                if (!/\.(jpe?g|png)$/i.test(file.name) && !['image/jpeg', 'image/png'].includes(file.type)) {
                    return this.tolak(input, 'Foto hanya boleh berformat JPG atau PNG.');
                }

                this.memproses = true;
                window.dispatchEvent(new CustomEvent('foto-memproses', { detail: true }));
                try {
                    const { berkas, hasil } = await window.FaceVerifier.siapkanReferensi(file);
                    if (hasil.status === 'tidak_terdeteksi') return this.tolak(input, 'Wajah tidak terdeteksi pada foto ini. Gunakan foto wajah menghadap depan dengan cahaya cukup.');
                    if (hasil.status === 'banyak_wajah') return this.tolak(input, 'Terdeteksi lebih dari satu wajah. Gunakan foto yang hanya berisi satu orang.');

                    const dt = new DataTransfer();
                    dt.items.add(berkas);
                    input.files = dt.files;
                    this.hapus = false;
                    this.pratinjau(berkas);
                    if (hasil.status === 'ok') {
                        this.descriptor = JSON.stringify(hasil.descriptor.map((x) => Math.round(x * 1e6) / 1e6));
                        this.status = 'ok';
                        this.pesan = 'Wajah terdeteksi. Foto siap disimpan sebagai data referensi.';
                    } else {
                        // Pustaka tidak dapat dijalankan di browser ini: foto tetap bisa disimpan, tetapi tanpa sidik wajah.
                        this.descriptor = '';
                        this.status = 'gagal';
                        this.pesan = 'Pemeriksaan wajah tidak dapat dijalankan di browser ini. Foto tetap disimpan, tetapi Face Recognition belum aktif untuk karyawan ini.';
                    }
                } finally {
                    this.memproses = false;
                    window.dispatchEvent(new CustomEvent('foto-memproses', { detail: false }));
                }
            },

            // Menolak foto yang tidak memenuhi syarat dan mengosongkan pilihan agar tidak ikut terkirim.
            tolak(input, pesan) {
                input.value = '';
                this.descriptor = '';
                this.status = 'tolak';
                this.pesan = pesan;
                this.memproses = false;
                window.dispatchEvent(new CustomEvent('foto-memproses', { detail: false }));
            },

            // Menampilkan pratinjau foto yang baru dipilih (data URL, karena CSP tidak mengizinkan blob: untuk gambar).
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