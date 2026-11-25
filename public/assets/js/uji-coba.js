// Digunakan untuk menjalankan halaman Uji Coba Presensi (sementara) di peramban: menguji verifikasi lokasi (GPS), verifikasi foto kamera (Face Recognition, liveness, dan optimalisasi foto), serta verifikasi foto galeri (Face Recognition, dHash, dan optimalisasi foto), sambil mencatat waktu tiap tahap sebagai bahan evaluasi.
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
    const catatan = { perangkat: navigator.userAgent, dibuka: new Date().toISOString(), lokasi: null, foto_kamera: null, foto_galeri: null };
    function perbaruiRingkasan() {
        $('uc-ringkasan').value = JSON.stringify(catatan, null, 2);
    }

    // Menyusun satu baris tabel hasil (label dan nilai) dengan pewarnaan opsional untuk status baik, buruk, atau peringatan.
    function baris(label, nilai, jenis) {
        const warna = { baik: 'text-success', buruk: 'text-error', peringatan: 'text-on-warning-container' }[jenis] || '';
        return '<div class="flex justify-between gap-3 border-b border-outline-variant/20 py-1 text-body-md"><span class="text-on-surface-variant">' + aman(label) + '</span><span class="font-semibold text-right min-w-0 ' + warna + '">' + aman(nilai) + '</span></div>';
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

    // Menyediakan pembantu bersama bagian verifikasi foto kamera dan galeri: pembaca pilihan karyawan, pesan galat, pengirim berkas, kompres server, serta tampilan hasil pada card utama dan card detail.
    // Membaca ID karyawan terpilih dari input tersembunyi komponen pilihan karyawan dengan pencarian (searchable-select) berdasarkan namanya.
    function nilaiKaryawan(nama) {
        const el = akar.querySelector('input[name="' + nama + '"]');
        return el ? el.value : '';
    }

    // Menampilkan pesan galat kecil pada elemen berdasarkan id, atau menyembunyikannya bila pesan kosong.
    function tampilGalat(id, pesan) {
        const el = $(id);
        if (!el) return;
        el.textContent = pesan || '';
        el.classList.toggle('hidden', !pesan);
    }

    // Mengirim FormData (berisi berkas) ke endpoint uji coba beserta token CSRF dan mengembalikan jawaban JSON; kegagalan dilempar sebagai pesan yang mudah dibaca.
    async function kirimForm(url, form) {
        const res = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': data.token }, body: form });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(json.message || 'Unggahan gagal (HTTP ' + res.status + ').');
        return json;
    }

    // Mengompres foto di server dengan aturan foto presensi (sama seperti unggahan presensi sungguhan) dan mencatat total waktu unggah beserta kompres; berkas sementara dihapus server setelah diukur.
    async function kompresServer(berkas) {
        const form = new FormData();
        form.append('foto', berkas);
        form.append('jenis', 'presensi');
        const awal = performance.now();
        const hasil = await kirimForm(data.url.kompres, form);
        hasil.total_ms = performance.now() - awal;
        return hasil;
    }

    // Mengubah Blob menjadi data URL karena kebijakan keamanan tidak mengizinkan gambar dari blob.
    function blobKeDataUrl(blob) {
        return new Promise((selesai, gagal) => {
            const pembaca = new FileReader();
            pembaca.onload = () => selesai(pembaca.result);
            pembaca.onerror = () => gagal(pembaca.error);
            pembaca.readAsDataURL(blob);
        });
    }

    // Menyusun judul kecil untuk mengelompokkan baris hasil di dalam satu kartu hasil.
    function subjudul(teks) {
        return '<p class="text-caption font-semibold text-secondary mt-3 mb-1">' + aman(teks) + '</p>';
    }

    // Menampilkan hasil uji pada tiga tempat: hasil utama (card kiri atas), detail hasil verifikasi (card kiri bawah), dan optimalisasi foto (card kanan bawah); awalan menentukan bagian kamera (uc-kam) atau galeri (uc-gal).
    function tampilHasil(awalan, utama, detail, optimasi) {
        $(awalan + '-hasil').innerHTML = utama;
        $(awalan + '-detail').innerHTML = detail;
        $(awalan + '-optimasi').innerHTML = optimasi;
        $(awalan + '-bawah').classList.remove('hidden');
    }

    // Mengosongkan hasil uji: hasil utama kembali berisi keterangan awal (atau pesan proses) dan kedua card detail disembunyikan.
    function kosongkanHasil(awalan, pesan) {
        $(awalan + '-hasil').innerHTML = '<p class="text-body-md text-on-surface-variant">' + aman(pesan || 'Hasil verifikasi akan tampil di sini setelah foto diuji.') + '</p>';
        $(awalan + '-bawah').classList.add('hidden');
    }

    // Menyusun hasil utama: keputusan presensi (diterima atau ditolak) beserta pesan peringatan untuk karyawan bila ditolak, lalu baris ringkas status verifikasi dari pemanggil.
    function hasilUtama(hasil, barisRingkas) {
        const diterima = hasil.diterima;
        return '<div class="flex items-center gap-2 mb-2 ' + (diterima ? 'text-success' : 'text-error') + '">' +
            '<span class="material-symbols-outlined text-2xl">' + (diterima ? 'check_circle' : 'cancel') + '</span>' +
            '<p class="text-body-md font-semibold">' + (diterima ? 'Presensi diterima' : 'Presensi ditolak') + '</p></div>' +
            (hasil.pesan ? '<p class="text-caption text-error mb-2">' + aman(hasil.pesan) + '</p>' : '') +
            barisRingkas;
    }

    // Menyusun pesan kegagalan satu bagian hasil agar bagian lainnya tetap tampil bila salah satu proses (verifikasi atau optimalisasi) gagal.
    function galatBagian(alasan) {
        return '<p class="text-body-md text-error">' + aman(alasan && alasan.message ? alasan.message : alasan) + '</p>';
    }

    // Menyusun baris hasil optimalisasi foto: ukuran foto sebelum optimasi, setelah peramban, dan setelah server beserta penghematan, target ukuran, dan waktu proses.
    // Parameter berisi asliLabel, asliByte, asliDim (ukuran sebelum optimasi), kecilByte, kecilDim, waktuKecilMs (hasil peramban), dan server (jawaban endpoint kompres).
    function barisOptimasi(i) {
        const s = i.server;
        const hemat = i.asliByte ? (1 - s.ukuran_hasil / i.asliByte) * 100 : 0;
        const targetKb = data.foto.target_presensi_kb;
        return baris(i.asliLabel, kb(i.asliByte) + (i.asliDim ? ' (' + i.asliDim + ')' : '')) +
            baris('Setelah peramban (' + i.kecilDim + ', JPEG ' + data.foto.mutu_presensi + '%)', kb(i.kecilByte) + ' (' + Math.round(i.waktuKecilMs) + ' ms)') +
            baris('Setelah server (' + (s.dimensi_hasil || '-') + ', ' + (s.format_hasil || '-') + ')', kb(s.ukuran_hasil) + ' (' + s.waktu_ms + ' ms)') +
            baris('Penghematan total', hemat.toFixed(1) + '%', hemat > 30 ? 'baik' : 'peringatan') +
            baris('Ukuran akhir / target server', kb(s.ukuran_hasil) + ' / ' + targetKb + ' KB', s.ukuran_hasil <= targetKb * 1024 ? 'baik' : 'peringatan') +
            baris('Server mengompres ulang', s.diubah ? 'ya' : 'tidak (sudah cukup kecil)') +
            baris('Ekstensi GD di server', s.gd_aktif ? 'aktif' : 'TIDAK aktif (kompresi server tidak berjalan)', s.gd_aktif ? 'baik' : 'buruk') +
            baris('Total waktu unggah dan kompres', detik(s.total_ms));
    }

    // Meringkas hasil optimalisasi foto menjadi objek untuk dicatat pada ringkasan yang dapat disalin.
    function ringkasOptimasi(i) {
        return {
            sebelum_optimasi_kb: +(i.asliByte / 1024).toFixed(1),
            setelah_peramban_kb: +(i.kecilByte / 1024).toFixed(1),
            setelah_server_kb: +(i.server.ukuran_hasil / 1024).toFixed(1),
            hemat_persen: i.asliByte ? +((1 - i.server.ukuran_hasil / i.asliByte) * 100).toFixed(1) : null,
            waktu_peramban_ms: Math.round(i.waktuKecilMs),
            waktu_server_ms: i.server.waktu_ms,
            gd_aktif: i.server.gd_aktif,
        };
    }

    // Menentukan pewarnaan status Face Recognition: terverifikasi berwarna baik, tidak terverifikasi berwarna buruk, selain itu peringatan.
    const jenisWajah = (status) => ({ terverifikasi: 'baik', tidak_terverifikasi: 'buruk' }[status] || 'peringatan');

    // Menyusun baris Face Recognition yang sama untuk foto kamera maupun galeri: wajah terdeteksi, hasil, jarak terhadap ambang, dan waktu hitung sidik wajah.
    function barisFaceRecognition(desc, wajah, waktuSidikMs) {
        return baris('Wajah di foto', desc.status === 'ok' ? 'terdeteksi' : desc.status, desc.status === 'ok' ? 'baik' : 'peringatan') +
            baris('Hasil Face Recognition', wajah.label || 'tidak ada', jenisWajah(wajah.status)) +
            baris('Jarak wajah / ambang', wajah.jarak === null ? '-' : wajah.jarak + ' / ' + wajah.ambang) +
            baris('Waktu hitung sidik wajah', detik(waktuSidikMs));
    }

    // 2. Verifikasi foto kamera: kamera depan, tantangan liveness, lalu penilaian wajah dan liveness oleh server serta optimalisasi foto (tanpa menyimpan apa pun).
    const video = $('uc-video');
    const tombolBuka = $('uc-kam-buka');
    const tombolAmbil = $('uc-kam-ambil');
    let aliran = null;
    let sesiLiveness = null;
    let tantangan = data.tantangan;
    let waktu = {};

    // Mengatur tampilan card foto kamera: awal (tombol Buka Kamera), kamera (video dengan arahan liveness), atau foto (pratinjau dengan tombol Ambil Ulang).
    function tahapKamera(tahap) {
        $('uc-kam-awal').classList.toggle('hidden', tahap !== 'awal');
        $('uc-kam-kotak').classList.toggle('hidden', tahap !== 'kamera');
        $('uc-kam-foto').classList.toggle('hidden', tahap !== 'foto');
    }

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

    // Menggambar bingkai video ke kanvas dalam keadaan dibalik seperti cermin (sama seperti halaman presensi) dengan lebar dan tinggi yang ditentukan.
    function gambarBingkai(lebar, tinggi) {
        const kanvas = document.createElement('canvas');
        kanvas.width = Math.max(1, Math.round(lebar));
        kanvas.height = Math.max(1, Math.round(tinggi));
        const ctx = kanvas.getContext('2d');
        ctx.translate(kanvas.width, 0);
        ctx.scale(-1, 1);
        ctx.drawImage(video, 0, 0, kanvas.width, kanvas.height);
        return kanvas;
    }

    if (tombolBuka) {
        tombolBuka.addEventListener('click', async () => {
            tutupKamera();
            waktu = {};
            tampilGalat('uc-kam-galat', '');
            tampilGalat('uc-kam-error', '');
            kosongkanHasil('uc-kam');

            // Meminta karyawan dipilih lebih dahulu karena foto kamera dinilai terhadap foto referensi karyawan tersebut.
            if (!nilaiKaryawan('uc_karyawan_kamera')) {
                tampilGalat('uc-kam-galat', 'Pilih karyawan terlebih dahulu.');
                return;
            }

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                tampilGalat('uc-kam-error', 'Peramban ini tidak mendukung kamera (butuh HTTPS).');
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
                tahapKamera('kamera');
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
                tahapKamera('awal');
                tampilGalat('uc-kam-error', 'Kamera tidak dapat dibuka: ' + e.message);
            }
        });

        // Membatalkan pengambilan foto dengan menutup kamera dan kembali ke tampilan awal card foto.
        $('uc-kam-batal').addEventListener('click', () => {
            tutupKamera();
            tahapKamera('awal');
        });

        // Mengulang pengambilan foto dengan mengosongkan hasil dan kembali ke tampilan awal card foto.
        $('uc-kam-ulang').addEventListener('click', () => {
            kosongkanHasil('uc-kam');
            tahapKamera('awal');
        });

        tombolAmbil.addEventListener('click', async () => {
            if (!video.videoWidth) return;

            const idKaryawan = nilaiKaryawan('uc_karyawan_kamera');
            if (!idKaryawan) {
                tampilGalat('uc-kam-galat', 'Pilih karyawan terlebih dahulu.');
                return;
            }

            tombolAmbil.disabled = true;
            // Menunggu sidik wajah awal liveness selesai (biasanya sudah selesai) sebelum hasil pengukuran liveness diambil.
            if (sesiLiveness) await sesiLiveness.siap();
            const hasilLiveness = sesiLiveness ? sesiLiveness.ambilHasil() : null;

            // Mengambil foto dari video dengan aturan yang sama seperti halaman presensi: dibalik seperti cermin, sisi terpanjang 800 px, JPEG kualitas 0,72.
            const awalKecil = performance.now();
            const sisi = data.foto.sisi_presensi;
            const skala = Math.min(1, sisi / Math.max(video.videoWidth, video.videoHeight));
            const kanvas = gambarBingkai(video.videoWidth * skala, video.videoHeight * skala);
            const blob = await new Promise((selesai) => kanvas.toBlob(selesai, 'image/jpeg', data.foto.mutu_presensi / 100));
            const waktuKecilMs = performance.now() - awalKecil;
            const berkas = new File([blob], 'uji.jpg', { type: 'image/jpeg' });

            // Mengambil perkiraan ukuran foto tanpa optimasi (resolusi penuh kamera, JPEG 92%) sebagai pembanding penghematan, selagi kamera masih menyala.
            const kanvasPenuh = gambarBingkai(video.videoWidth, video.videoHeight);
            const blobPenuh = await new Promise((selesai) => kanvasPenuh.toBlob(selesai, 'image/jpeg', 0.92));
            const dimensiKamera = video.videoWidth + 'x' + video.videoHeight;
            tutupKamera();

            // Menampilkan pratinjau foto sebagai data URL karena kebijakan keamanan tidak mengizinkan gambar dari blob.
            $('uc-foto-preview').src = kanvas.toDataURL('image/jpeg', data.foto.mutu_presensi / 100);
            tahapKamera('foto');
            kosongkanHasil('uc-kam', 'Memverifikasi dan mengoptimalkan foto...');

            // Menjalankan verifikasi (sidik wajah di peramban lalu penilaian server) dan optimalisasi (kompres server) bersamaan; kegagalan satu proses tidak membatalkan hasil proses lainnya.
            const verifikasi = (async () => {
                const awalDesc = performance.now();
                const desc = window.FaceVerifier ? await window.FaceVerifier.hitungDescriptor(berkas) : { status: 'gagal' };
                waktu.sidik_wajah_ms = performance.now() - awalDesc;

                const awalServer = performance.now();
                const hasil = await kirimJson(data.url.wajah, {
                    id_karyawan: idKaryawan,
                    face_descriptor: desc.status === 'ok' ? JSON.stringify(desc.descriptor) : '',
                    liveness: hasilLiveness ? JSON.stringify(hasilLiveness) : '',
                });
                waktu.server_ms = performance.now() - awalServer;
                tantangan = hasil.tantangan_baru;
                return { desc, hasil };
            })();
            const [v, o] = await Promise.allSettled([verifikasi, kompresServer(berkas)]);

            // Menyusun hasil utama (keputusan presensi beserta status Face Recognition dan Liveness Detection), detail hasil verifikasi, dan optimalisasi foto; kegagalan satu proses tidak membatalkan tampilan proses lainnya.
            const metrikLiveness = hasilLiveness && hasilLiveness.metrik ? hasilLiveness.metrik : null;
            let utama;
            let detail;
            if (v.status === 'fulfilled') {
                const { desc, hasil } = v.value;
                const jenisLiveness = { lolos: 'baik', tidak_lolos: 'buruk' }[hasil.liveness.status] || 'peringatan';
                utama = hasilUtama(
                    hasil,
                    baris('Face Recognition', hasil.wajah.label || 'tidak ada', jenisWajah(hasil.wajah.status)) +
                    baris('Liveness Detection', hasil.liveness.aktif ? (hasil.liveness.label || 'tidak ada') : 'dimatikan (LIVENESS_AKTIF=false)', jenisLiveness)
                );
                detail =
                    subjudul('Face Recognition') +
                    barisFaceRecognition(desc, hasil.wajah, waktu.sidik_wajah_ms) +
                    baris('Waktu muat model wajah', waktu.model_ms ? detik(waktu.model_ms) : '-') +
                    subjudul('Liveness Detection') +
                    baris('Tantangan liveness', hasil.liveness.label_tantangan || '-') +
                    baris('Waktu menyelesaikan tantangan', waktu.liveness_ms ? detik(waktu.liveness_ms) : 'tidak selesai') +
                    baris('Rincian liveness (model / awal / sidik wajah / tantangan)', rincianLiveness(hasilLiveness)) +
                    baris('Kecepatan pemantauan liveness', metrikLiveness && metrikLiveness.fps ? metrikLiveness.fps + ' frame/dtk, deteksi rata-rata ' + metrikLiveness.deteksi_ms_rata + ' ms' : '-') +
                    subjudul('Waktu proses') +
                    baris('Waktu buka kamera', waktu.kamera_ms ? detik(waktu.kamera_ms) : '-') +
                    baris('Waktu penilaian server', detik(waktu.server_ms));
            } else {
                utama = galatBagian(v.reason);
                detail = galatBagian(v.reason);
            }

            // Menyusun optimalisasi foto: foto kamera dibandingkan dengan perkiraan ukuran tanpa optimasi (resolusi penuh kamera).
            let optimasi;
            let ringkasanOptimasi = null;
            if (o.status === 'fulfilled') {
                const info = { asliLabel: 'Perkiraan tanpa optimasi (resolusi penuh kamera, JPEG 92%)', asliByte: blobPenuh.size, asliDim: dimensiKamera, kecilByte: blob.size, kecilDim: kanvas.width + 'x' + kanvas.height, waktuKecilMs, server: o.value };
                optimasi = barisOptimasi(info);
                ringkasanOptimasi = ringkasOptimasi(info);
            } else {
                optimasi = galatBagian(o.reason);
            }

            tampilHasil('uc-kam', utama, detail, optimasi);
            catatan.foto_kamera = v.status === 'fulfilled' ? {
                wajah: v.value.hasil.wajah.status,
                jarak_wajah: v.value.hasil.wajah.jarak,
                ambang_wajah: v.value.hasil.wajah.ambang,
                liveness: v.value.hasil.liveness.status,
                presensi_diterima: v.value.hasil.diterima,
                metrik_liveness: metrikLiveness,
                tantangan: v.value.hasil.liveness.tantangan,
                optimalisasi: ringkasanOptimasi,
                waktu_dtk: Object.fromEntries(Object.entries(waktu).map(([k, nilai]) => [k.replace('_ms', ''), nilai === null || nilai === undefined ? null : +(nilai / 1000).toFixed(2)])),
            } : { galat: v.reason && v.reason.message };
            perbaruiRingkasan();
        });
    }

    // Mengecilkan gambar di peramban: sisi terpanjang dibatasi dan hasilnya JPEG; untuk target ukuran, kualitas diturunkan bertahap lalu dimensi dikecilkan, dan dimensi gambar asli ikut dikembalikan.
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
        return { blob, lebar: kanvas.width, tinggi: kanvas.height, asliLebar: bmp.width, asliTinggi: bmp.height };
    }

    // 3. Verifikasi foto galeri: foto dipilih dari galeri dan dikecilkan seperti presensi, lalu dinilai Face Recognition dan dHash (deteksi foto lama) oleh server serta dioptimalkan (tanpa menyimpan apa pun ke database).
    const inputGaleri = $('uc-gal-input');

    // Mengatur tampilan card foto galeri: awal (tombol Pilih dari Galeri) atau foto (pratinjau dengan tombol Ganti Foto).
    function tahapGaleri(tahap) {
        $('uc-gal-awal').classList.toggle('hidden', tahap !== 'awal');
        $('uc-gal-foto').classList.toggle('hidden', tahap !== 'foto');
    }

    if (inputGaleri) {
        // Membuka pemilih berkas galeri setelah karyawan dipilih, karena foto dinilai terhadap foto referensi dan riwayat foto karyawan tersebut.
        $('uc-gal-pilih').addEventListener('click', () => {
            tampilGalat('uc-gal-galat', '');
            tampilGalat('uc-gal-error', '');
            if (!nilaiKaryawan('uc_karyawan_galeri')) {
                tampilGalat('uc-gal-galat', 'Pilih karyawan terlebih dahulu.');
                return;
            }
            inputGaleri.click();
        });

        // Memilih foto lain dengan mengosongkan hasil dan kembali ke tampilan awal card foto.
        $('uc-gal-ulang').addEventListener('click', () => {
            kosongkanHasil('uc-gal');
            tahapGaleri('awal');
        });

        inputGaleri.addEventListener('change', async () => {
            const file = inputGaleri.files[0];
            // Mengosongkan pilihan berkas agar foto yang sama dapat dipilih lagi (untuk menguji deteksi foto lama).
            inputGaleri.value = '';
            if (!file) return;

            const idKaryawan = nilaiKaryawan('uc_karyawan_galeri');
            if (!idKaryawan) {
                tampilGalat('uc-gal-galat', 'Pilih karyawan terlebih dahulu.');
                return;
            }

            tampilGalat('uc-gal-galat', '');
            tampilGalat('uc-gal-error', '');
            kosongkanHasil('uc-gal', 'Memverifikasi dan mengoptimalkan foto...');

            try {
                // Mengecilkan foto galeri dengan aturan yang sama seperti halaman presensi: sisi terpanjang 800 px, JPEG kualitas 0,72.
                const awalKecil = performance.now();
                const kecil = await kecilkan(file, data.foto.sisi_presensi, data.foto.mutu_presensi / 100, 0);
                const waktuKecilMs = performance.now() - awalKecil;
                const berkas = new File([kecil.blob], 'uji-galeri.jpg', { type: 'image/jpeg' });
                $('uc-gal-preview').src = await blobKeDataUrl(kecil.blob);
                tahapGaleri('foto');

                // Menjalankan verifikasi (sidik wajah di peramban lalu Face Recognition dan dHash oleh server) dan optimalisasi (kompres server) bersamaan; kegagalan satu proses tidak membatalkan hasil proses lainnya.
                const verifikasi = (async () => {
                    const awalDesc = performance.now();
                    const desc = window.FaceVerifier ? await window.FaceVerifier.hitungDescriptor(berkas) : { status: 'gagal' };
                    const waktuSidikMs = performance.now() - awalDesc;

                    const form = new FormData();
                    form.append('id_karyawan', idKaryawan);
                    form.append('face_descriptor', desc.status === 'ok' ? JSON.stringify(desc.descriptor) : '');
                    form.append('foto', berkas);
                    const awalServer = performance.now();
                    const hasil = await kirimForm(data.url.galeri, form);
                    return { desc, hasil, waktuSidikMs, waktuServerMs: performance.now() - awalServer };
                })();
                const [v, o] = await Promise.allSettled([verifikasi, kompresServer(berkas)]);

                // Menyusun hasil utama (keputusan presensi beserta status Face Recognition dan dHash), detail hasil verifikasi, dan optimalisasi foto; kegagalan satu proses tidak membatalkan tampilan proses lainnya.
                let utama;
                let detail;
                if (v.status === 'fulfilled') {
                    const { desc, hasil, waktuSidikMs, waktuServerMs } = v.value;
                    const d = hasil.dhash;
                    // Menentukan keterangan dan pewarnaan hasil dHash: foto lama berwarna buruk, foto baru berwarna baik, dan dHash yang tidak dapat dihitung berwarna peringatan.
                    const hasilDhash = !d.tersedia ? 'tidak dapat dihitung (ekstensi GD tidak aktif)'
                        : d.foto_lama ? 'foto lama (sudah pernah digunakan)'
                        : (d.jumlah_pembanding === 0 ? 'foto baru (belum ada foto pembanding)' : 'foto baru');
                    const jenisDhash = !d.tersedia ? 'peringatan' : d.foto_lama ? 'buruk' : 'baik';
                    utama = hasilUtama(
                        hasil,
                        baris('Face Recognition', hasil.wajah.label || 'tidak ada', jenisWajah(hasil.wajah.status)) +
                        baris('dHash (deteksi foto lama)', hasilDhash, jenisDhash)
                    );
                    detail =
                        subjudul('Face Recognition') +
                        barisFaceRecognition(desc, hasil.wajah, waktuSidikMs) +
                        subjudul('dHash (deteksi foto lama)') +
                        baris('dHash foto (64-bit, heksadesimal)', d.hash_hex || '-') +
                        baris('Jumlah foto pembanding', d.jumlah_pembanding + ' foto') +
                        baris('Jarak Hamming terdekat / ambang', d.jarak_terdekat === null ? '-' : d.jarak_terdekat + ' / ' + d.ambang + ' (sama atau di bawah ambang = foto lama)', d.foto_lama ? 'buruk' : '') +
                        baris('Foto pembanding terdekat', d.sumber_terdekat || '-') +
                        subjudul('Izin dan waktu proses') +
                        baris('Izin galeri karyawan (informasi)', hasil.boleh_galeri ? 'berlaku' : 'tidak berlaku (presensi sungguhan ditolak)', hasil.boleh_galeri ? 'baik' : 'peringatan') +
                        baris('Waktu penilaian server', detik(waktuServerMs));
                } else {
                    utama = galatBagian(v.reason);
                    detail = galatBagian(v.reason);
                }

                // Menyusun optimalisasi foto: foto galeri asli dibandingkan dengan hasil peramban dan hasil server.
                let optimasi;
                let ringkasanOptimasi = null;
                if (o.status === 'fulfilled') {
                    const info = { asliLabel: 'Foto asli dari galeri', asliByte: file.size, asliDim: kecil.asliLebar + 'x' + kecil.asliTinggi, kecilByte: kecil.blob.size, kecilDim: kecil.lebar + 'x' + kecil.tinggi, waktuKecilMs, server: o.value };
                    optimasi = barisOptimasi(info);
                    ringkasanOptimasi = ringkasOptimasi(info);
                } else {
                    optimasi = galatBagian(o.reason);
                }

                tampilHasil('uc-gal', utama, detail, optimasi);
                catatan.foto_galeri = v.status === 'fulfilled' ? {
                    wajah: v.value.hasil.wajah.status,
                    jarak_wajah: v.value.hasil.wajah.jarak,
                    ambang_wajah: v.value.hasil.wajah.ambang,
                    dhash: v.value.hasil.dhash.hash_hex,
                    jarak_hamming_terdekat: v.value.hasil.dhash.jarak_terdekat,
                    ambang_hamming: v.value.hasil.dhash.ambang,
                    foto_lama: v.value.hasil.dhash.foto_lama,
                    presensi_diterima: v.value.hasil.diterima,
                    optimalisasi: ringkasanOptimasi,
                } : { galat: v.reason && v.reason.message };
            } catch (e) {
                // Menangani foto yang tidak dapat dibaca peramban (misalnya format HEIC) dengan kembali ke tampilan awal beserta pesan.
                tahapGaleri('awal');
                kosongkanHasil('uc-gal');
                tampilGalat('uc-gal-error', 'Foto ini tidak bisa diproses (format tidak didukung browser). Pilih foto JPG, PNG, atau WebP.');
            }
            perbaruiRingkasan();
        });

        // Menghapus dHash foto uji galeri yang tersimpan di sesi agar deteksi foto lama dapat dicoba dari awal.
        $('uc-gal-reset').addEventListener('click', async () => {
            try {
                const hasil = await kirimJson(data.url.galeri_reset, {});
                $('uc-gal-reset-info').textContent = hasil.dihapus + ' foto uji dihapus dari riwayat sesi.';
            } catch (e) {
                $('uc-gal-reset-info').textContent = e.message;
            }
        });
    }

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
        catatan.lokasi = catatan.foto_kamera = catatan.foto_galeri = null;
        perbaruiRingkasan();
    });

    // Membersihkan kamera saat halaman ditutup agar lampu kamera tidak tetap menyala.
    window.addEventListener('pagehide', tutupKamera);
    perbaruiRingkasan();
})();