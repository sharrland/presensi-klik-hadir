// Digunakan untuk menjalankan halaman Uji Coba Presensi (sementara) di peramban: menguji verifikasi lokasi (GPS), verifikasi foto (kamera, liveness, dan Face Recognition), serta optimasi foto, sambil mencatat waktu tiap tahap sebagai bahan evaluasi.
// Skrip ini tidak bergantung pada Alpine dan hanya memakai FaceVerifier dan LivenessVerifier yang sudah dimuat oleh layout; hapus bersama halaman uji coba setelah evaluasi selesai (lihat routes/uji-coba.php).
(function () {
    'use strict';

    // Menghentikan skrip bila halaman uji coba tidak sedang dibuka.
    const akar = document.getElementById('uji-coba');
    if (!akar) return;

    // Mengambil data dari server (alamat endpoint, token CSRF, titik presensi, tantangan liveness, dan aturan foto).
    const data = JSON.parse(document.getElementById('uji-coba-data').textContent);
    const $ = (id) => document.getElementById(id);

    // Menyediakan pembantu format: pengaman teks HTML, ukuran berkas (KB), dan durasi (detik).
    const aman = (teks) => String(teks ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const kb = (byte) => (byte / 1024).toFixed(1) + ' KB';
    const detik = (ms) => (ms / 1000).toFixed(1) + ' dtk';

    // Menyimpan seluruh hasil uji untuk ditampilkan pada ringkasan yang dapat disalin.
    const catatan = { perangkat: navigator.userAgent, dibuka: new Date().toISOString(), lokasi: null, foto: null, optimasi: null };
    function perbaruiRingkasan() {
        $('uc-ringkasan').value = JSON.stringify(catatan, null, 2);
    }

    // Menyusun satu baris tabel hasil (label dan nilai) dengan pewarnaan opsional untuk status baik, buruk, atau peringatan.
    function baris(label, nilai, jenis) {
        const warna = { baik: 'text-success', buruk: 'text-error', peringatan: 'text-on-warning-container' }[jenis] || '';
        return '<div class="flex justify-between gap-3 border-b border-outline-variant/20 py-1 text-body-md"><span class="text-on-surface-variant">' + aman(label) + '</span><span class="font-semibold text-right ' + warna + '">' + aman(nilai) + '</span></div>';
    }

    // Mengirim data JSON ke endpoint uji coba beserta token CSRF dan mengembalikan jawaban JSON; kegagalan dilempar sebagai pesan yang mudah dibaca.
    async function kirimJson(url, isi) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': data.token },
            body: JSON.stringify(isi),
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(json.message || 'Permintaan gagal (HTTP ' + res.status + ').');
        return json;
    }

    // 1. Verifikasi lokasi: mencari GPS seperti halaman presensi (berhenti saat akurasi 50 m atau lebih baik, maksimal 15 detik), lalu menilainya di server.
    $('uc-lok-btn').addEventListener('click', () => {
        if (!navigator.geolocation) {
            $('uc-lok-live').textContent = 'Peramban ini tidak mendukung geolokasi.';
            return;
        }

        const tombol = $('uc-lok-btn');
        tombol.disabled = true;
        $('uc-lok-hasil').innerHTML = '';
        const mulai = performance.now();
        let terbaik = null;
        let selesaiSudah = false;
        let pantauId = null;
        let pewaktu = null;

        // Mengakhiri pencarian lalu mengirim pembacaan terbaik ke server untuk dinilai.
        async function selesai(alasan) {
            if (selesaiSudah) return;
            selesaiSudah = true;
            navigator.geolocation.clearWatch(pantauId);
            clearTimeout(pewaktu);
            tombol.disabled = false;

            if (!terbaik) {
                $('uc-lok-live').textContent = 'Lokasi tidak terbaca (' + alasan + '). Periksa izin lokasi peramban.';
                catatan.lokasi = { status: 'tidak_terbaca', alasan };
                perbaruiRingkasan();
                return;
            }

            try {
                const hasil = await kirimJson(data.url.lokasi, { latitude: terbaik.lat, longitude: terbaik.lon, accuracy: terbaik.akurasi });
                const jenis = { dalam_radius: 'baik', titik_kosong: 'peringatan', akurasi_belum_cukup: 'peringatan' }[hasil.status] || 'buruk';
                $('uc-lok-hasil').innerHTML =
                    '<p class="text-body-md font-semibold mb-2 ' + (jenis === 'baik' ? 'text-success' : jenis === 'buruk' ? 'text-error' : 'text-on-warning-container') + '">' + aman(hasil.pesan) + '</p>' +
                    baris('Akurasi GPS', '±' + Math.round(hasil.akurasi) + ' m (batas ' + hasil.batas_akurasi + ' m)', hasil.akurasi > hasil.batas_akurasi ? 'buruk' : 'baik') +
                    baris('Jarak ke titik presensi', hasil.jarak === null ? 'titik belum diatur' : Math.round(hasil.jarak) + ' m (radius ' + Math.round(hasil.radius) + ' m)') +
                    baris('Waktu mendapatkan posisi ini', detik(terbaik.waktuMs)) +
                    baris('Total waktu pencarian', detik(performance.now() - mulai)) +
                    baris('Pembatasan radius di Pengaturan', hasil.radius_aktif ? 'aktif' : 'tidak aktif');
                catatan.lokasi = {
                    status: hasil.status,
                    akurasi_m: hasil.akurasi,
                    jarak_m: hasil.jarak,
                    radius_m: hasil.radius,
                    waktu_posisi_dtk: +(terbaik.waktuMs / 1000).toFixed(1),
                    total_pencarian_dtk: +((performance.now() - mulai) / 1000).toFixed(1),
                };
            } catch (e) {
                $('uc-lok-hasil').innerHTML = '<p class="text-body-md text-error">' + aman(e.message) + '</p>';
            }
            perbaruiRingkasan();
        }

        // Memantau posisi dan menyimpan pembacaan dengan akurasi terbaik; berhenti lebih awal bila akurasi sudah 50 m atau lebih baik.
        pantauId = navigator.geolocation.watchPosition(
            (pos) => {
                const akurasi = pos.coords.accuracy;
                if (!terbaik || akurasi <= terbaik.akurasi) {
                    terbaik = { lat: pos.coords.latitude, lon: pos.coords.longitude, akurasi, waktuMs: performance.now() - mulai };
                }
                $('uc-lok-live').textContent = 'Akurasi saat ini ±' + Math.round(akurasi) + ' m, terbaik ±' + Math.round(terbaik.akurasi) + ' m (' + detik(performance.now() - mulai) + ')';
                if (terbaik.akurasi <= 50) selesai('akurasi baik');
            },
            (err) => selesai(err.message || 'galat GPS'),
            { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 }
        );
        pewaktu = setTimeout(() => selesai('batas 15 detik'), 15000);
    });

    // 2. Verifikasi foto: kamera depan, tantangan liveness, lalu penilaian wajah dan liveness oleh server (tanpa menyimpan apa pun).
    const video = $('uc-video');
    const tombolBuka = $('uc-kam-buka');
    const tombolAmbil = $('uc-kam-ambil');
    let aliran = null;
    let sesiLiveness = null;
    let tantangan = data.tantangan;
    let waktu = {};

    // Menampilkan arahan liveness di atas kamera, atau menyembunyikannya bila kosong.
    function tampilArahan(pesan) {
        const el = $('uc-liveness-pesan');
        el.textContent = pesan || '';
        el.classList.toggle('hidden', !pesan);
    }

    // Menghentikan kamera dan pemeriksaan liveness yang sedang berjalan.
    function tutupKamera() {
        // Melewati proses bila bagian verifikasi foto tidak tampil (belum ada karyawan dengan foto referensi wajah).
        if (!video) return;
        if (sesiLiveness) sesiLiveness.hentikan();
        sesiLiveness = null;
        if (aliran) aliran.getTracks().forEach((t) => t.stop());
        aliran = null;
        video.srcObject = null;
        $('uc-kam-kotak').classList.add('hidden');
        tombolAmbil.disabled = true;
        tampilArahan('');
    }

    // Menyusun teks rincian waktu tahap liveness (muat model, pengukuran awal, sidik wajah, penyelesaian tantangan) dalam detik dari metrik hasil pengukuran.
    function rincianLiveness(hasilLiveness) {
        const m = hasilLiveness && hasilLiveness.metrik;
        if (!m) return '-';
        const dt = (ms) => (ms === null || ms === undefined ? '-' : (ms / 1000).toFixed(1));
        return dt(m.model_ms) + ' / ' + dt(m.awal_ms) + ' / ' + dt(m.sidik_ms) + ' / ' + dt(m.tantangan_ms) + ' dtk';
    }

    if (tombolBuka) {
        tombolBuka.addEventListener('click', async () => {
            tutupKamera();
            waktu = {};
            $('uc-wajah-hasil').innerHTML = '';
            $('uc-foto-preview').classList.add('hidden');

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                $('uc-wajah-hasil').innerHTML = '<p class="text-body-md text-error">Peramban ini tidak mendukung kamera (butuh HTTPS).</p>';
                return;
            }

            try {
                // Membuka kamera dan memuat model wajah bersamaan, masing-masing dicatat waktunya (model hanya diunduh sekali lalu tersimpan cache peramban).
                const mulai = performance.now();
                const kamera = navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false })
                    .then((s) => { waktu.kamera_ms = performance.now() - mulai; return s; });
                const model = window.FaceVerifier ? window.FaceVerifier.muat().then(() => { waktu.model_ms = performance.now() - mulai; }).catch(() => { waktu.model_ms = null; }) : Promise.resolve();
                aliran = await kamera;
                video.srcObject = aliran;
                await video.play().catch(() => {});
                $('uc-kam-kotak').classList.remove('hidden');
                tombolAmbil.disabled = false;

                // Memulai tantangan liveness dari server; waktu penyelesaian gerakan dicatat sejak tantangan dimulai.
                if (tantangan && window.LivenessVerifier && window.FaceVerifier) {
                    const awalLiveness = performance.now();
                    sesiLiveness = window.LivenessVerifier.mulai(video, tantangan, (u) => {
                        tampilArahan(u.pesan);
                        if (u.tahap === 'lolos' && !waktu.liveness_ms) waktu.liveness_ms = performance.now() - awalLiveness;
                    });
                } else {
                    tampilArahan('Liveness tidak aktif atau tidak tersedia.');
                }
                await model;
            } catch (e) {
                tutupKamera();
                $('uc-wajah-hasil').innerHTML = '<p class="text-body-md text-error">Kamera tidak dapat dibuka: ' + aman(e.message) + '</p>';
            }
        });

        tombolAmbil.addEventListener('click', async () => {
            if (!video.videoWidth) return;
            tombolAmbil.disabled = true;
            // Menunggu sidik wajah awal liveness selesai (biasanya sudah selesai) sebelum hasil pengukuran liveness diambil.
            if (sesiLiveness) await sesiLiveness.siap();
            const hasilLiveness = sesiLiveness ? sesiLiveness.ambilHasil() : null;

            // Mengambil foto dari video dengan aturan yang sama seperti halaman presensi: dibalik seperti cermin, sisi terpanjang 800 px, JPEG kualitas 0,72.
            const sisi = data.foto.sisi_presensi;
            const skala = Math.min(1, sisi / Math.max(video.videoWidth, video.videoHeight));
            const kanvas = document.createElement('canvas');
            kanvas.width = Math.max(1, Math.round(video.videoWidth * skala));
            kanvas.height = Math.max(1, Math.round(video.videoHeight * skala));
            const ctx = kanvas.getContext('2d');
            ctx.translate(kanvas.width, 0);
            ctx.scale(-1, 1);
            ctx.drawImage(video, 0, 0, kanvas.width, kanvas.height);
            const blob = await new Promise((selesai) => kanvas.toBlob(selesai, 'image/jpeg', data.foto.mutu_presensi / 100));
            const berkas = new File([blob], 'uji.jpg', { type: 'image/jpeg' });
            tutupKamera();

            // Menampilkan pratinjau foto sebagai data URL karena kebijakan keamanan tidak mengizinkan gambar dari blob.
            const pratinjau = $('uc-foto-preview');
            pratinjau.src = kanvas.toDataURL('image/jpeg', data.foto.mutu_presensi / 100);
            pratinjau.classList.remove('hidden');
            $('uc-wajah-hasil').innerHTML = '<p class="text-body-md text-on-surface-variant">Memverifikasi...</p>';

            try {
                // Menghitung sidik wajah pada foto di peramban, lalu mengirimnya bersama hasil liveness ke server untuk dinilai.
                const awalDesc = performance.now();
                const desc = window.FaceVerifier ? await window.FaceVerifier.hitungDescriptor(berkas) : { status: 'gagal' };
                waktu.sidik_wajah_ms = performance.now() - awalDesc;

                const awalServer = performance.now();
                const hasil = await kirimJson(data.url.wajah, {
                    id_karyawan: $('uc-wajah-karyawan').value,
                    face_descriptor: desc.status === 'ok' ? JSON.stringify(desc.descriptor) : '',
                    liveness: hasilLiveness ? JSON.stringify(hasilLiveness) : '',
                });
                waktu.server_ms = performance.now() - awalServer;
                tantangan = hasil.tantangan_baru;

                // Menentukan pewarnaan status: terverifikasi atau lolos berwarna baik, tidak terverifikasi atau tidak lolos berwarna buruk, selain itu peringatan.
                const jenisWajah = { terverifikasi: 'baik', tidak_terverifikasi: 'buruk' }[hasil.wajah.status] || 'peringatan';
                const jenisLiveness = { lolos: 'baik', tidak_lolos: 'buruk' }[hasil.liveness.status] || 'peringatan';
                // Menentukan apakah syarat presensi terpenuhi, yaitu Face Recognition Terverifikasi dan Liveness Lolos (liveness yang dimatikan tidak disyaratkan), serta menyiapkan metrik waktu liveness untuk ditampilkan.
                const memenuhiSyarat = hasil.wajah.status === 'terverifikasi' && (!hasil.liveness.aktif || hasil.liveness.status === 'lolos');
                const metrikLiveness = hasilLiveness && hasilLiveness.metrik ? hasilLiveness.metrik : null;
                $('uc-wajah-hasil').innerHTML =
                    baris('Wajah di foto', desc.status === 'ok' ? 'terdeteksi' : desc.status, desc.status === 'ok' ? 'baik' : 'peringatan') +
                    baris('Hasil Face Recognition', hasil.wajah.label || 'tidak ada', jenisWajah) +
                    baris('Jarak wajah / ambang', hasil.wajah.jarak === null ? '-' : hasil.wajah.jarak + ' / ' + hasil.wajah.ambang) +
                    baris('Hasil Liveness', hasil.liveness.aktif ? (hasil.liveness.label || 'tidak ada') : 'dimatikan (LIVENESS_AKTIF=false)', jenisLiveness) +
                    baris('Tantangan liveness', hasil.liveness.label_tantangan || '-') +
                    baris('Ukuran foto', kb(berkas.size) + ' (' + kanvas.width + 'x' + kanvas.height + ')') +
                    baris('Waktu buka kamera', waktu.kamera_ms ? detik(waktu.kamera_ms) : '-') +
                    baris('Waktu muat model wajah', waktu.model_ms ? detik(waktu.model_ms) : '-') +
                    baris('Waktu menyelesaikan tantangan', waktu.liveness_ms ? detik(waktu.liveness_ms) : 'tidak selesai') +
                    baris('Rincian liveness (model / awal / sidik wajah / tantangan)', rincianLiveness(hasilLiveness)) +
                    baris('Kecepatan pemantauan liveness', metrikLiveness && metrikLiveness.fps ? metrikLiveness.fps + ' frame/dtk, deteksi rata-rata ' + metrikLiveness.deteksi_ms_rata + ' ms' : '-') +
                    baris('Syarat presensi (wajah dan liveness Terverifikasi)', memenuhiSyarat ? 'terpenuhi' : 'belum terpenuhi', memenuhiSyarat ? 'baik' : 'buruk') +
                    baris('Waktu hitung sidik wajah', detik(waktu.sidik_wajah_ms)) +
                    baris('Waktu penilaian server', detik(waktu.server_ms));
                catatan.foto = {
                    wajah: hasil.wajah.status,
                    jarak_wajah: hasil.wajah.jarak,
                    ambang_wajah: hasil.wajah.ambang,
                    liveness: hasil.liveness.status,
                    syarat_presensi_terpenuhi: memenuhiSyarat,
                    metrik_liveness: metrikLiveness,
                    tantangan: hasil.liveness.tantangan,
                    ukuran_foto_kb: +(berkas.size / 1024).toFixed(1),
                    waktu_dtk: Object.fromEntries(Object.entries(waktu).map(([k, v]) => [k.replace('_ms', ''), v === null || v === undefined ? null : +(v / 1000).toFixed(2)])),
                };
            } catch (e) {
                $('uc-wajah-hasil').innerHTML = '<p class="text-body-md text-error">' + aman(e.message) + '</p>';
            }
            perbaruiRingkasan();
        });
    }

    // 3. Optimasi foto: gambar dikecilkan di peramban (sama seperti presensi.js), dikompres ulang oleh server, lalu dibandingkan ukurannya.
    let ukuranAsli = 0;
    let ukuranAkhir = 0;

    // Mengecilkan gambar di peramban: sisi terpanjang dibatasi dan hasilnya JPEG; untuk target ukuran, kualitas diturunkan bertahap lalu dimensi dikecilkan.
    async function kecilkan(file, sisiMaks, mutuAwal, targetByte) {
        const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' }).catch(() => createImageBitmap(file));
        let skala = Math.min(1, sisiMaks / Math.max(bmp.width, bmp.height));
        let mutu = mutuAwal;
        let blob = null;
        let kanvas = null;
        for (let i = 0; i < 6; i++) {
            kanvas = document.createElement('canvas');
            kanvas.width = Math.max(1, Math.round(bmp.width * skala));
            kanvas.height = Math.max(1, Math.round(bmp.height * skala));
            const ctx = kanvas.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, kanvas.width, kanvas.height);
            ctx.drawImage(bmp, 0, 0, kanvas.width, kanvas.height);
            blob = await new Promise((selesai) => kanvas.toBlob(selesai, 'image/jpeg', mutu));
            if (!targetByte || blob.size <= targetByte) break;
            if (mutu > 0.5) mutu -= 0.1; else skala *= 0.85;
        }
        return { blob, lebar: kanvas.width, tinggi: kanvas.height };
    }

    // Menentukan batas jarak sidik wajah antar versi gambar yang dianggap kecil; nilai acuan evaluasi (bukan aturan sistem) untuk menilai apakah kompresi memengaruhi pengenalan wajah.
    const BATAS_SELISIH_WAJAH = 0.15;

    // Mengubah data URL (pratinjau hasil server) menjadi File agar sidik wajahnya dapat dihitung di peramban.
    function dataUrlKeFile(dataUrl, nama) {
        const [kepala, isi] = dataUrl.split(',');
        const mime = (kepala.match(/data:([^;]+)/) || [])[1] || 'image/jpeg';
        const biner = atob(isi);
        const larik = new Uint8Array(biner.length);
        for (let i = 0; i < biner.length; i++) larik[i] = biner.charCodeAt(i);
        return new File([larik], nama, { type: mime });
    }

    // Menguji Face Recognition pada tiga versi gambar (asli, hasil peramban, hasil server): sidik wajah dihitung di peramban lalu dinilai server terhadap foto referensi karyawan terpilih dan antar versi; mengembalikan ringkasan untuk dicatat.
    async function ujiWajahGambar(fileAsli, blobPeramban, pratinjauServer) {
        const wadah = $('uc-opt-wajah');
        if (!window.FaceVerifier) {
            wadah.innerHTML = '<p class="text-body-md text-error">Pustaka Face Recognition tidak tersedia pada halaman ini.</p>';
            return null;
        }

        wadah.innerHTML = '<p class="text-body-md text-on-surface-variant">Menguji Face Recognition pada gambar...</p>';
        const berkas = {
            asli: fileAsli,
            peramban: new File([blobPeramban], 'peramban.jpg', { type: 'image/jpeg' }),
            server: pratinjauServer ? dataUrlKeFile(pratinjauServer, 'server.jpg') : null,
        };
        const sidik = {};
        const waktuMs = {};

        // Menghitung sidik wajah setiap versi gambar di peramban dan mencatat waktunya; versi yang tidak tersedia dilewati.
        for (const [kunci, isi] of Object.entries(berkas)) {
            if (!isi) {
                sidik[kunci] = '';
                continue;
            }
            const awal = performance.now();
            const desc = await window.FaceVerifier.hitungDescriptor(isi).catch(() => ({ status: 'gagal' }));
            waktuMs[kunci] = performance.now() - awal;
            sidik[kunci] = desc.status === 'ok' ? JSON.stringify(desc.descriptor) : '';
        }

        const hasil = await kirimJson(data.url.wajah_gambar, {
            id_karyawan: $('uc-opt-karyawan').value || null,
            asli: sidik.asli,
            peramban: sidik.peramban,
            server: sidik.server,
        });

        const nama = { asli: 'Gambar asli', peramban: 'Setelah peramban', server: 'Setelah server' };
        let html = '';
        for (const kunci of ['asli', 'peramban', 'server']) {
            const v = hasil.versi[kunci];
            let nilai;
            let jenis = 'peringatan';
            if (!berkas[kunci]) {
                nilai = 'tidak diuji (hasil terlalu besar untuk pratinjau)';
            } else if (!v.wajah_terdeteksi) {
                nilai = 'wajah tidak terdeteksi';
                jenis = 'buruk';
            } else if (hasil.ada_pembanding) {
                nilai = v.label + ' (jarak ' + v.jarak + ' / ambang ' + hasil.ambang + ')';
                jenis = v.status === 'terverifikasi' ? 'baik' : v.status === 'tidak_terverifikasi' ? 'buruk' : 'peringatan';
            } else {
                nilai = 'wajah terdeteksi';
                jenis = 'baik';
            }
            html += baris(nama[kunci], nilai + (waktuMs[kunci] ? ' - ' + detik(waktuMs[kunci]) : ''), jenis);
        }

        // Menampilkan jarak sidik wajah antar versi; makin kecil makin sedikit pengaruh kompresi terhadap pengenalan wajah.
        const pasangan = { asli_peramban: 'Jarak asli dan peramban', asli_server: 'Jarak asli dan server', peramban_server: 'Jarak peramban dan server' };
        for (const [kunci, label] of Object.entries(pasangan)) {
            const nilai = hasil.selisih[kunci];
            html += baris(label, nilai === null ? '-' : nilai, nilai === null ? '' : nilai <= BATAS_SELISIH_WAJAH ? 'baik' : 'peringatan');
        }

        // Menyimpulkan pengaruh kompresi: wajah hilang atau status berubah dinilai buruk, jarak melebihi batas acuan dinilai perlu dicermati, selain itu tidak berpengaruh.
        const asli = hasil.versi.asli;
        const hasilServer = hasil.versi.server;
        const hilang = asli.wajah_terdeteksi && ['peramban', 'server'].some((k) => berkas[k] && !hasil.versi[k].wajah_terdeteksi);
        const statusBerubah = hasil.ada_pembanding && hasilServer.wajah_terdeteksi && asli.status !== hasilServer.status;
        const jarakBesar = (hasil.selisih.asli_server ?? hasil.selisih.asli_peramban ?? 0) > BATAS_SELISIH_WAJAH;
        let simpulan = 'Kompresi tidak mengubah pengenalan wajah.';
        let jenisSimpulan = 'baik';
        if (!asli.wajah_terdeteksi) {
            simpulan = 'Gambar asli tidak berisi wajah yang terdeteksi; gunakan foto wajah menghadap depan.';
            jenisSimpulan = 'peringatan';
        } else if (hilang || statusBerubah) {
            simpulan = hilang ? 'Wajah tidak lagi terdeteksi setelah kompres; ukuran atau kualitas perlu dinaikkan.' : 'Hasil Face Recognition berubah setelah kompres; ukuran atau kualitas perlu dinaikkan.';
            jenisSimpulan = 'buruk';
        } else if (jarakBesar) {
            simpulan = 'Jarak wajah antar versi melebihi ' + BATAS_SELISIH_WAJAH + '; cermati dengan foto lain.';
            jenisSimpulan = 'peringatan';
        }
        wadah.innerHTML = '<p class="text-body-md font-semibold mb-1">Face Recognition pada gambar</p>' + html + baris('Pengaruh kompresi terhadap wajah', simpulan, jenisSimpulan);

        return {
            pembanding: hasil.ada_pembanding,
            versi: Object.fromEntries(Object.entries(hasil.versi).map(([k, v]) => [k, { terdeteksi: v.wajah_terdeteksi, status: v.status, jarak: v.jarak }])),
            selisih: hasil.selisih,
            simpulan,
        };
    }

    // Menghitung dan menampilkan proyeksi penyimpanan dari ukuran sebelum dan sesudah optimasi berdasarkan jumlah karyawan, foto per hari, dan hari kerja.
    function hitungProyeksi() {
        if (!ukuranAsli || !ukuranAkhir) return;
        const jumlah = Math.max(1, +$('uc-proy-karyawan').value || 1) * Math.max(1, +$('uc-proy-foto').value || 1) * Math.max(1, +$('uc-proy-hari').value || 1);
        const mb = (byte) => (byte / 1048576).toFixed(1) + ' MB';
        const gb = (byte) => (byte / 1073741824).toFixed(2) + ' GB';
        const retensi = data.retensi.normal;
        $('uc-proy-hasil').innerHTML =
            baris('Per bulan tanpa optimasi', mb(jumlah * ukuranAsli)) +
            baris('Per bulan dengan optimasi', mb(jumlah * ukuranAkhir), 'baik') +
            baris('Per tahun tanpa optimasi dan tanpa pembersihan', gb(jumlah * 12 * ukuranAsli), 'buruk') +
            baris('Per tahun dengan optimasi, tanpa pembersihan', gb(jumlah * 12 * ukuranAkhir)) +
            baris('Stabil dengan optimasi dan pembersihan (' + retensi + ' bulan)', gb(jumlah * retensi * ukuranAkhir), 'baik');
    }

    $('uc-opt-jalan').addEventListener('click', async () => {
        const file = $('uc-opt-file').files[0];
        const hasil = $('uc-opt-hasil');
        if (!file) {
            hasil.innerHTML = '<p class="text-body-md text-error">Pilih gambar terlebih dahulu.</p>';
            return;
        }

        const tombol = $('uc-opt-jalan');
        tombol.disabled = true;
        hasil.innerHTML = '<p class="text-body-md text-on-surface-variant">Memproses...</p>';
        $('uc-opt-wajah').innerHTML = '';
        const bukti = $('uc-opt-jenis').value === 'bukti';

        try {
            // Tahap 1: pengecilan di peramban dengan aturan yang sama seperti presensi.js (foto presensi: 800 px; bukti: 1400 px dengan target ukuran).
            const awalPeramban = performance.now();
            const kecil = await kecilkan(
                file,
                bukti ? data.foto.sisi_bukti : data.foto.sisi_presensi,
                (bukti ? 80 : data.foto.mutu_presensi) / 100,
                bukti ? Math.min(data.foto.target_bukti_kb * 1024, 5 * 1024 * 1024 * 0.9) : 0
            );
            const waktuPeramban = performance.now() - awalPeramban;

            // Tahap 2: hasil dari peramban diunggah ke server untuk dikompres ulang seperti pada unggahan presensi sungguhan; berkas sementara dihapus server setelah diukur.
            const form = new FormData();
            form.append('foto', new File([kecil.blob], 'uji.jpg', { type: 'image/jpeg' }));
            form.append('jenis', bukti ? 'bukti' : 'presensi');
            const res = await fetch(data.url.kompres, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': data.token }, body: form });
            const server = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(server.message || 'Unggahan gagal (HTTP ' + res.status + ').');

            ukuranAsli = file.size;
            ukuranAkhir = server.ukuran_hasil;
            const hemat = (1 - ukuranAkhir / ukuranAsli) * 100;

            hasil.innerHTML =
                baris('Gambar asli', kb(file.size)) +
                baris('Setelah peramban (' + kecil.lebar + 'x' + kecil.tinggi + ')', kb(kecil.blob.size) + ' (' + detik(waktuPeramban) + ')') +
                baris('Setelah server (' + (server.dimensi_hasil || '-') + ', ' + (server.format_hasil || '-') + ')', kb(server.ukuran_hasil) + ' (' + server.waktu_ms + ' ms)') +
                baris('Penghematan total', hemat.toFixed(1) + '%', hemat > 30 ? 'baik' : 'peringatan') +
                baris('Server mengompres ulang', server.diubah ? 'ya' : 'tidak (sudah cukup kecil)') +
                baris('Ekstensi GD di server', server.gd_aktif ? 'aktif' : 'TIDAK aktif (kompresi server tidak berjalan)', server.gd_aktif ? 'baik' : 'buruk') +
                (server.pratinjau ? '<img src="' + server.pratinjau + '" alt="Hasil kompresi" class="mt-3 max-h-48 rounded-xl border border-outline-variant/30">' : '');

            catatan.optimasi = {
                jenis: bukti ? 'bukti' : 'presensi',
                asli_kb: +(file.size / 1024).toFixed(1),
                setelah_peramban_kb: +(kecil.blob.size / 1024).toFixed(1),
                setelah_server_kb: +(server.ukuran_hasil / 1024).toFixed(1),
                hemat_persen: +hemat.toFixed(1),
                waktu_peramban_dtk: +(waktuPeramban / 1000).toFixed(2),
                waktu_server_ms: server.waktu_ms,
                gd_aktif: server.gd_aktif,
            };
            $('uc-opt-proyeksi').classList.remove('hidden');
            hitungProyeksi();

            // Menjalankan uji Face Recognition pada gambar bila dicentang; kegagalan di tahap ini tidak membatalkan hasil optimasi di atas.
            if ($('uc-opt-wajah-cek').checked) {
                try {
                    catatan.optimasi.wajah = await ujiWajahGambar(file, kecil.blob, server.pratinjau);
                } catch (e) {
                    $('uc-opt-wajah').innerHTML = '<p class="text-body-md text-error">' + aman(e.message) + '</p>';
                }
            } else {
                $('uc-opt-wajah').innerHTML = '';
            }
        } catch (e) {
            hasil.innerHTML = '<p class="text-body-md text-error">' + aman(e.message) + '</p>';
        }
        tombol.disabled = false;
        perbaruiRingkasan();
    });

    // Menghitung ulang proyeksi setiap angka asumsi diubah.
    ['uc-proy-karyawan', 'uc-proy-foto', 'uc-proy-hari'].forEach((id) => $(id).addEventListener('input', hitungProyeksi));

    // Ringkasan: menyalin hasil ke papan klip atau mengosongkannya.
    $('uc-salin').addEventListener('click', async () => {
        const area = $('uc-ringkasan');
        try {
            await navigator.clipboard.writeText(area.value);
        } catch (e) {
            area.select();
            document.execCommand('copy');
        }
        $('uc-salin').lastChild.textContent = ' Tersalin';
        setTimeout(() => { $('uc-salin').lastChild.textContent = ' Salin hasil'; }, 1500);
    });
    $('uc-reset').addEventListener('click', () => {
        catatan.lokasi = catatan.foto = catatan.optimasi = null;
        perbaruiRingkasan();
    });

    // Membersihkan kamera saat halaman ditutup agar lampu kamera tidak tetap menyala.
    window.addEventListener('pagehide', tutupKamera);
    perbaruiRingkasan();
})();