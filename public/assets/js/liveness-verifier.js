// Digunakan untuk menjalankan Liveness Detection di sisi browser: selama kamera presensi aktif, halaman memberi satu tantangan acak dari server (kedip 1 kali, kedip 2 kali, atau menoleh) lalu memeriksa gerakan wajah pada video memakai face-api yang sudah dimuat oleh face-verifier.js (detektor ringan dan 68 titik wajah), tanpa pustaka atau layanan tambahan.
// Browser hanya mengukur dan melaporkan angka (jumlah kedipan, rasio bukaan mata, simpangan menoleh, sidik wajah awal, serta metrik waktu tiap tahap); server yang menilai angka tersebut dan memutuskan statusnya (App\Support\Liveness).
// Foto cetak atau gambar diam tidak dapat berkedip atau menoleh, dan sidik wajah awal dicocokkan dengan foto presensi agar tantangan tidak dikerjakan orang lain.
// Pemeriksaan dibuat responsif: frame dibaca tepat saat video menghasilkan gambar baru (tanpa jeda tetap), detektor pemantau memakai ukuran kecil, pengukuran awal singkat, dan sidik wajah dihitung di latar belakang selama karyawan mengikuti arahan.
(function () {
    // Menentukan jumlah frame awal untuk mengukur kondisi normal (nilai tengah dari beberapa frame menghadap depan) dan batas simpangan posisi hidung agar wajah dianggap menghadap depan.
    const FRAME_AWAL = 5;
    const BATAS_LURUS = 0.12;
    // Menentukan batas simpangan untuk dianggap sudah kembali menghadap depan setelah menoleh.
    const BATAS_KEMBALI = 0.08;
    // Menentukan ukuran masukan detektor: kecil untuk memantau gerakan (cepat), sedang untuk sidik wajah awal, dan besar sebagai cadangan bila wajah tidak ditemukan.
    const UKURAN_PANTAU = 160;
    const UKURAN_SIDIK = 224;
    const UKURAN_CADANGAN = 416;
    // Menentukan sisi terpanjang (piksel) kanvas untuk menghitung sidik wajah awal, sama dengan foto presensi pada face-verifier.js.
    const SISI_MAKS = 640;
    // Menentukan batas waktu menunggu sidik wajah awal saat foto diambil agar pengambilan foto tidak tertahan.
    const BATAS_TUNGGU_SIDIK_MS = 8000;

    // Menyediakan teks arahan untuk setiap tantangan yang ditampilkan pada layar kamera.
    const ARAHAN = {
        kedip1: 'Kedipkan mata 1 kali',
        kedip2: 'Kedipkan mata 2 kali',
        toleh: 'Tolehkan kepala sedikit ke kiri atau kanan',
    };

    // Menunggu frame video berikutnya tampil agar setiap pemeriksaan memakai gambar baru; bila browser tidak mendukung, memakai jeda singkat. Pengaman waktu mencegah menunggu selamanya bila video berhenti.
    function tungguFrame(video) {
        return new Promise((selesai) => {
            const pengaman = setTimeout(selesai, 250);
            const lanjut = () => { clearTimeout(pengaman); selesai(); };
            if (typeof video.requestVideoFrameCallback === 'function') video.requestVideoFrameCallback(lanjut);
            else setTimeout(lanjut, 16);
        });
    }

    // Menghitung jarak dua titik wajah.
    function jarak(a, b) {
        return Math.hypot(a.x - b.x, a.y - b.y);
    }

    // Menghitung rasio bukaan mata (EAR) dari enam titik satu mata: makin kecil makin tertutup.
    function ear(titik, awal) {
        const lebar = jarak(titik[awal], titik[awal + 3]);
        if (!lebar) return 0;
        return (jarak(titik[awal + 1], titik[awal + 5]) + jarak(titik[awal + 2], titik[awal + 4])) / (2 * lebar);
    }

    // Menghitung rata-rata bukaan kedua mata dari 68 titik wajah (titik 36-41 mata kiri dan 42-47 mata kanan).
    function bukaanMata(titik) {
        return (ear(titik, 36) + ear(titik, 42)) / 2;
    }

    // Menghitung posisi hidung terhadap titik tengah rahang dibagi lebar wajah: 0 berarti lurus, makin jauh dari 0 makin menoleh.
    function posisiHidung(titik) {
        const lebar = titik[16].x - titik[0].x;
        return lebar ? (titik[30].x - (titik[0].x + titik[16].x) / 2) / lebar : 0;
    }

    // Mengambil nilai tengah (median) dari sekumpulan angka agar kedipan sesaat tidak merusak pengukuran awal.
    function median(daftar) {
        const urut = daftar.slice().sort((a, b) => a - b);
        return urut.length ? urut[Math.floor(urut.length / 2)] : 0;
    }

    // Menyalin frame video ke kanvas dengan arah dibalik seperti foto presensi (lihat ambilFoto pada presensi.js) agar sidik wajahnya sebanding dengan sidik wajah foto.
    function kanvasDariVideo(video) {
        const skala = Math.min(1, SISI_MAKS / Math.max(video.videoWidth, video.videoHeight));
        const kanvas = document.createElement('canvas');
        kanvas.width = Math.max(1, Math.round(video.videoWidth * skala));
        kanvas.height = Math.max(1, Math.round(video.videoHeight * skala));
        const ctx = kanvas.getContext('2d');
        ctx.translate(kanvas.width, 0);
        ctx.scale(-1, 1);
        ctx.drawImage(video, 0, 0, kanvas.width, kanvas.height);
        return kanvas;
    }

    // Memulai tantangan pada elemen video yang sedang menampilkan kamera; tantangan berisi token, jenis tantangan, dan ambang dari server.
    // Parameter onUbah dipanggil setiap tahap berubah dengan { tahap, pesan, lolos } untuk ditampilkan di layar; mengembalikan { hentikan(), siap(), ambilHasil(), metrik() }.
    function mulai(video, tantangan, onUbah) {
        let berhenti = false;
        let lolos = false;
        let waktuMulai = 0;
        const hasil = { frame: 0, kedip: 0, rasioMin: null, deviasiMaks: 0, kembaliDepan: false, descriptor: null, durasi: 0 };
        // Menyimpan metrik waktu tiap tahap (milidetik), jumlah deteksi, dan total waktu deteksi untuk evaluasi kecepatan pemeriksaan.
        const metrik = { model: null, awal: null, sidik: null, tantangan: null, deteksi: 0, totalDeteksi: 0 };
        // Menyediakan janji yang selesai ketika perhitungan sidik wajah awal di latar belakang sudah selesai (berhasil atau gagal).
        let selesaiSidik;
        const janjiSidik = new Promise((resolve) => { selesaiSidik = resolve; });

        // Melaporkan tahap dan pesan terbaru ke tampilan.
        function lapor(tahap, pesan) {
            if (onUbah) onUbah({ tahap, pesan, lolos });
        }

        // Mendeteksi satu wajah beserta 68 titiknya pada video, sambil mencatat lamanya deteksi untuk metrik.
        async function deteksiVideo(fa, opsi) {
            const awal = performance.now();
            const d = await fa.detectSingleFace(video, opsi).withFaceLandmarks(true);
            metrik.totalDeteksi += performance.now() - awal;
            metrik.deteksi++;
            return d;
        }

        // Menghitung sidik wajah awal dari kanvas yang disalin saat kondisi awal diukur; berjalan di latar belakang selama karyawan mengikuti arahan, dengan percobaan ulang memakai ukuran lebih besar bila wajah tidak ditemukan.
        async function hitungSidikAwal(fa, kanvas) {
            const awal = performance.now();
            try {
                let opsi = new fa.TinyFaceDetectorOptions({ inputSize: UKURAN_SIDIK, scoreThreshold: 0.5 });
                for (let percobaan = 0; percobaan < 3 && !hasil.descriptor && !berhenti; percobaan++) {
                    const d = await fa.detectSingleFace(kanvas, opsi).withFaceLandmarks(true).withFaceDescriptor();
                    if (d) hasil.descriptor = Array.from(d.descriptor).map((x) => Math.round(x * 1e6) / 1e6);
                    else opsi = new fa.TinyFaceDetectorOptions({ inputSize: UKURAN_CADANGAN, scoreThreshold: 0.4 });
                }
            } catch (e) {
                hasil.descriptor = null;
            }
            metrik.sidik = performance.now() - awal;
            selesaiSidik();
        }

        // Menjalankan seluruh proses: memuat model, mengukur kondisi awal, memulai sidik wajah di latar belakang, lalu memeriksa gerakan sesuai tantangan.
        async function jalankan() {
            try {
                lapor('memuat', 'Menyiapkan pemeriksaan wajah...');
                const awalModel = performance.now();
                const fa = await window.FaceVerifier.muat();
                metrik.model = performance.now() - awalModel;
                // Menunggu video siap menampilkan gambar.
                while (!berhenti && (!video.videoWidth || video.readyState < 2)) await tungguFrame(video);
                const opsiPantau = new fa.TinyFaceDetectorOptions({ inputSize: UKURAN_PANTAU, scoreThreshold: 0.45 });
                const opsiCadangan = new fa.TinyFaceDetectorOptions({ inputSize: UKURAN_SIDIK, scoreThreshold: 0.45 });

                // Mengukur kondisi awal (bukaan mata dan posisi hidung normal) dari beberapa frame ketika wajah menghadap depan.
                const awalMata = [];
                const awalHidung = [];
                const waktuAwal = performance.now();
                let tanpaWajahAwal = 0;
                lapor('awal', 'Hadapkan wajah lurus ke kamera');
                while (!berhenti && awalMata.length < FRAME_AWAL) {
                    await tungguFrame(video);
                    // Memakai ukuran detektor lebih besar bila wajah sulit ditemukan pada ukuran kecil.
                    const d = await deteksiVideo(fa, tanpaWajahAwal >= 6 ? opsiCadangan : opsiPantau);
                    if (!d) {
                        tanpaWajahAwal++;
                        lapor('awal', 'Hadapkan wajah lurus ke kamera');
                        continue;
                    }
                    tanpaWajahAwal = 0;
                    const titik = d.landmarks.positions;
                    if (Math.abs(posisiHidung(titik)) <= BATAS_LURUS) {
                        awalMata.push(bukaanMata(titik));
                        awalHidung.push(posisiHidung(titik));
                    } else {
                        awalMata.length = 0;
                        awalHidung.length = 0;
                        lapor('awal', 'Hadap lurus ke kamera');
                    }
                }
                if (berhenti) return;
                metrik.awal = performance.now() - waktuAwal;
                const mataDasar = median(awalMata);
                const hidungDasar = median(awalHidung);

                // Menyalin frame menghadap depan lalu menghitung sidik wajah di latar belakang (tanpa ditunggu) agar arahan tantangan langsung tampil.
                hitungSidikAwal(fa, kanvasDariVideo(video));

                // Memulai tantangan: sejak titik ini gerakan wajah dihitung.
                waktuMulai = performance.now();
                lapor('tantangan', ARAHAN[tantangan.tantangan] || 'Ikuti arahan di layar');
                let tutup = false;
                let sudahToleh = false;
                let tanpaWajah = 0;

                while (!berhenti && !lolos) {
                    await tungguFrame(video);
                    const d = await deteksiVideo(fa, tanpaWajah >= 6 ? opsiCadangan : opsiPantau);
                    if (!d) {
                        // Menangani kondisi ketika wajah tidak terlihat dengan meminta karyawan menghadap kamera.
                        if (++tanpaWajah > 10) lapor('tantangan', 'Wajah tidak terlihat, hadapkan wajah ke kamera');
                        continue;
                    }
                    tanpaWajah = 0;
                    hasil.frame++;
                    const titik = d.landmarks.positions;

                    if (tantangan.jumlah_kedip > 0) {
                        // Menghitung kedipan: mata dianggap tertutup saat rasio bukaan turun di bawah ambang, dan satu kedipan selesai saat mata terbuka kembali.
                        const rasio = mataDasar > 0 ? bukaanMata(titik) / mataDasar : 1;
                        hasil.rasioMin = hasil.rasioMin === null ? rasio : Math.min(hasil.rasioMin, rasio);
                        if (!tutup && rasio <= tantangan.rasio_kedip) {
                            tutup = true;
                        } else if (tutup && rasio >= tantangan.rasio_buka) {
                            tutup = false;
                            hasil.kedip++;
                            if (hasil.kedip < tantangan.jumlah_kedip) lapor('tantangan', 'Bagus, kedipkan sekali lagi');
                        }
                        if (hasil.kedip >= tantangan.jumlah_kedip) lolos = true;
                    } else {
                        // Menghitung simpangan posisi hidung dari posisi awal: tantangan selesai setelah menoleh cukup jauh lalu kembali menghadap depan.
                        const simpangan = Math.abs(posisiHidung(titik) - hidungDasar);
                        hasil.deviasiMaks = Math.max(hasil.deviasiMaks, simpangan);
                        if (!sudahToleh && simpangan >= tantangan.ambang_toleh) {
                            sudahToleh = true;
                            lapor('tantangan', 'Sekarang hadap depan lagi');
                        } else if (sudahToleh && simpangan <= BATAS_KEMBALI) {
                            hasil.kembaliDepan = true;
                            lolos = true;
                        }
                    }

                    // Mencatat waktu selesai ketika tantangan terpenuhi agar durasi tidak ikut bertambah selama karyawan bersiap mengambil foto.
                    if (lolos) {
                        hasil.durasi = performance.now() - waktuMulai;
                        metrik.tantangan = hasil.durasi;
                        // Menampilkan pesan netral karena status Liveness Detection ditentukan server dan tidak diberitahukan kepada karyawan saat presensi.
                        lapor('lolos', 'Pemeriksaan selesai. Silakan ambil foto.');
                    }
                }
            } catch (e) {
                // Menangani kondisi ketika pemeriksaan tidak dapat dijalankan (model gagal dimuat atau perangkat terlalu lambat) dengan menandainya tidak didukung.
                waktuMulai = 0;
                lapor('tidak_didukung', 'Pemeriksaan wajah hidup tidak dapat dijalankan di perangkat ini.');
                selesaiSidik();
            }
        }

        jalankan();

        return {
            // Menghentikan pemeriksaan ketika kamera ditutup.
            hentikan() {
                berhenti = true;
                selesaiSidik();
            },
            // Menunggu sidik wajah awal selesai dihitung (dengan batas waktu) sebelum hasil diambil, agar pengambilan foto tidak terjadi sebelum sidik wajah siap.
            siap() {
                return Promise.race([janjiSidik, new Promise((resolve) => setTimeout(resolve, BATAS_TUNGGU_SIDIK_MS))]);
            },
            // Menyediakan metrik waktu tiap tahap untuk evaluasi: waktu muat model, pengukuran awal, sidik wajah, penyelesaian tantangan (milidetik), rata-rata waktu deteksi, dan perkiraan frame per detik pada tahap tantangan.
            metrik() {
                const durasi = hasil.durasi || (waktuMulai ? performance.now() - waktuMulai : 0);
                return {
                    model_ms: metrik.model === null ? null : Math.round(metrik.model),
                    awal_ms: metrik.awal === null ? null : Math.round(metrik.awal),
                    sidik_ms: metrik.sidik === null ? null : Math.round(metrik.sidik),
                    tantangan_ms: Math.round(durasi),
                    deteksi_ms_rata: metrik.deteksi ? Math.round(metrik.totalDeteksi / metrik.deteksi) : null,
                    fps: durasi > 0 ? Math.round((hasil.frame / (durasi / 1000)) * 10) / 10 : null,
                };
            },
            // Menyusun hasil pengukuran untuk dikirim ke server; status ok berarti tantangan sempat dimulai (apa pun hasilnya), sedangkan selain itu server mencatat Tidak Dapat Diverifikasi.
            ambilHasil() {
                const durasi = hasil.durasi || (waktuMulai ? performance.now() - waktuMulai : 0);
                return {
                    versi: 1,
                    status: waktuMulai ? 'ok' : 'tidak_siap',
                    token: tantangan.token,
                    tantangan: tantangan.tantangan,
                    durasi_ms: Math.round(durasi),
                    frame: hasil.frame,
                    kedip: hasil.kedip,
                    rasio_min: hasil.rasioMin === null ? null : Math.round(hasil.rasioMin * 1e4) / 1e4,
                    deviasi_maks: Math.round(hasil.deviasiMaks * 1e4) / 1e4,
                    kembali_depan: hasil.kembaliDepan,
                    descriptor_awal: hasil.descriptor,
                    metrik: this.metrik(),
                };
            },
        };
    }

    // Menyediakan objek global LivenessVerifier yang dipakai oleh form presensi (lihat presensi.js) dan halaman uji coba.
    window.LivenessVerifier = { mulai };
})();