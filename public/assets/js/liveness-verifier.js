// Digunakan untuk menjalankan Liveness Detection di sisi browser: selama kamera presensi aktif, halaman memberi satu tantangan acak dari server (kedip 1 kali, kedip 2 kali, atau menoleh) lalu memeriksa gerakan wajah pada video memakai face-api yang sudah dimuat oleh face-verifier.js (detektor ringan dan 68 titik wajah), tanpa pustaka atau layanan tambahan.
// Browser hanya mengukur dan melaporkan angka (jumlah kedipan, rasio bukaan mata, simpangan menoleh, sidik wajah awal); server yang menilai angka tersebut dan memutuskan statusnya (App\Support\Liveness). Hasilnya bersifat informasi untuk admin dan tidak memblokir presensi.
// Foto cetak atau gambar diam tidak dapat berkedip atau menoleh, dan sidik wajah awal dicocokkan dengan foto presensi agar tantangan tidak dikerjakan orang lain.
(function () {
    // Menentukan jeda antar pemeriksaan frame (milidetik), jumlah frame awal untuk mengukur kondisi normal, dan batas simpangan posisi hidung agar wajah dianggap menghadap depan.
    const JEDA_MS = 120;
    const FRAME_AWAL = 8;
    const BATAS_LURUS = 0.12;
    // Menentukan batas simpangan untuk dianggap sudah kembali menghadap depan setelah menoleh.
    const BATAS_KEMBALI = 0.08;
    // Menentukan sisi terpanjang (piksel) kanvas untuk menghitung sidik wajah awal, sama dengan foto presensi pada face-verifier.js.
    const SISI_MAKS = 640;

    // Menyediakan teks arahan untuk setiap tantangan yang ditampilkan pada layar kamera.
    const ARAHAN = {
        kedip1: 'Kedipkan mata 1 kali',
        kedip2: 'Kedipkan mata 2 kali',
        toleh: 'Tolehkan kepala sedikit ke kiri atau kanan',
    };

    // Menunggu sejumlah milidetik sebelum melanjutkan proses.
    function tunggu(ms) {
        return new Promise((selesai) => setTimeout(selesai, ms));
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
    // Parameter onUbah dipanggil setiap tahap berubah dengan { tahap, pesan, lolos } untuk ditampilkan di layar; mengembalikan { hentikan(), ambilHasil() }.
    function mulai(video, tantangan, onUbah) {
        let berhenti = false;
        let lolos = false;
        let waktuMulai = 0;
        const hasil = { frame: 0, kedip: 0, rasioMin: null, deviasiMaks: 0, kembaliDepan: false, descriptor: null, durasi: 0 };

        // Melaporkan tahap dan pesan terbaru ke tampilan.
        function lapor(tahap, pesan) {
            if (onUbah) onUbah({ tahap, pesan, lolos });
        }

        // Menjalankan seluruh proses: memuat model, mengukur kondisi awal, menghitung sidik wajah awal, lalu memeriksa gerakan sesuai tantangan.
        async function jalankan() {
            try {
                lapor('memuat', 'Menyiapkan pemeriksaan wajah...');
                const fa = await window.FaceVerifier.muat();
                // Menunggu video siap menampilkan gambar.
                while (!berhenti && (!video.videoWidth || video.readyState < 2)) await tunggu(JEDA_MS);
                const opsi = new fa.TinyFaceDetectorOptions({ inputSize: 224, scoreThreshold: 0.5 });

                // Mengukur kondisi awal (bukaan mata dan posisi hidung normal) dari beberapa frame ketika wajah menghadap depan.
                const awalMata = [];
                const awalHidung = [];
                lapor('awal', 'Hadapkan wajah lurus ke kamera');
                while (!berhenti && awalMata.length < FRAME_AWAL) {
                    const d = await fa.detectSingleFace(video, opsi).withFaceLandmarks(true);
                    if (!d) {
                        lapor('awal', 'Hadapkan wajah lurus ke kamera');
                    } else {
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
                    await tunggu(JEDA_MS);
                }
                if (berhenti) return;
                const mataDasar = median(awalMata);
                const hidungDasar = median(awalHidung);

                // Menghitung sidik wajah awal dari frame yang menghadap depan untuk dicocokkan server dengan foto presensi; bila gagal, server mencatat Tidak Dapat Diverifikasi.
                for (let percobaan = 0; percobaan < 3 && !hasil.descriptor && !berhenti; percobaan++) {
                    const d = await fa.detectSingleFace(kanvasDariVideo(video), new fa.TinyFaceDetectorOptions({ inputSize: 416, scoreThreshold: 0.5 }))
                        .withFaceLandmarks(true).withFaceDescriptor();
                    if (d) hasil.descriptor = Array.from(d.descriptor).map((x) => Math.round(x * 1e6) / 1e6);
                    else await tunggu(JEDA_MS);
                }
                if (berhenti) return;

                // Memulai tantangan: sejak titik ini gerakan wajah dihitung.
                waktuMulai = performance.now();
                lapor('tantangan', ARAHAN[tantangan.tantangan] || 'Ikuti arahan di layar');
                let tutup = false;
                let sudahToleh = false;
                let tanpaWajah = 0;

                while (!berhenti && !lolos) {
                    const d = await fa.detectSingleFace(video, opsi).withFaceLandmarks(true);
                    if (!d) {
                        // Menangani kondisi ketika wajah tidak terlihat dengan meminta karyawan menghadap kamera.
                        if (++tanpaWajah > 10) lapor('tantangan', 'Wajah tidak terlihat, hadapkan wajah ke kamera');
                        await tunggu(JEDA_MS);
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
                        lapor('lolos', 'Wajah terverifikasi hidup. Silakan ambil foto.');
                    } else {
                        await tunggu(JEDA_MS);
                    }
                }
            } catch (e) {
                // Menangani kondisi ketika pemeriksaan tidak dapat dijalankan (model gagal dimuat atau perangkat terlalu lambat) dengan menandainya tidak didukung; presensi tetap dapat dilanjutkan.
                waktuMulai = 0;
                lapor('tidak_didukung', 'Pemeriksaan wajah hidup tidak dapat dijalankan di perangkat ini. Presensi tetap dapat dilanjutkan.');
            }
        }

        jalankan();

        return {
            // Menghentikan pemeriksaan ketika kamera ditutup.
            hentikan() {
                berhenti = true;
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
                };
            },
        };
    }

    // Menyediakan objek global LivenessVerifier yang dipakai oleh form presensi (lihat presensi.js).
    window.LivenessVerifier = { mulai };
})();
