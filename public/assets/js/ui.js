// Digunakan untuk menampung komponen Alpine dan helper input kecil yang dapat dipakai ulang di berbagai halaman, yaitu dropdown, modal CRUD, form Lembur, searchable select (satu dan banyak pilihan), serta mask input jam.
document.addEventListener('alpine:init', () => {
    // Digunakan untuk mengelola status buka/tutup dropdown generik.
    Alpine.data('dropdown', () => ({
        open: false,
    }));

    // Digunakan untuk mengelola status modal tambah dan ubah data secara inline, yaitu showAdd untuk modal tambah dan editItem untuk data yang sedang diubah.
    Alpine.data('crudModal', () => ({
        showAdd: false,
        editItem: null,
    }));

    // Digunakan untuk mengelola form Ajukan Lembur oleh admin: mengambil shift karyawan yang dipilih, lalu menampilkan nama dan jam shift secara otomatis (read-only) sesuai karyawan tersebut; jam lembur sendiri selalu diisi manual pada form.
    Alpine.data('lemburForm', (shifts = [], idShiftAwal = '', shiftKaryawanMap = {}) => ({
        shifts,
        idShift: idShiftAwal,

        // Mengambil data shift yang sedang terpilih dari daftar shift berdasarkan idShift saat ini.
        get shiftTerpilih() {
            return this.shifts.find((s) => String(s.id_shift) === String(this.idShift)) || null;
        },

        // Menampilkan nama shift beserta jam masuk dan jam pulangnya, atau pesan bila karyawan belum dipilih.
        get shiftLabel() {
            const s = this.shiftTerpilih;
            if (!s) return 'Pilih karyawan terlebih dahulu.';
            return s.jam_masuk && s.jam_pulang ? `${s.nama_shift} (${s.jam_masuk} - ${s.jam_pulang})` : s.nama_shift;
        },

        // Menangani kondisi ketika karyawan dipilih pada searchable select dengan menyesuaikan shift secara otomatis mengikuti shift tetap milik karyawan tersebut.
        setShiftDariKaryawan(idKaryawan) {
            const idShiftKaryawan = shiftKaryawanMap[idKaryawan];
            this.idShift = (idShiftKaryawan !== undefined && idShiftKaryawan !== null) ? String(idShiftKaryawan) : '';
        },
    }));

    // Digunakan untuk mengelola komponen searchable select satu pilihan: mendukung pencarian, submit form otomatis, navigasi ke halaman lain, atau nilai "clear" yang dianggap sebagai pilihan sah.
    Alpine.data('searchableSelect', (items = [], selected = '', placeholderOrClearLabel = 'Pilih', autoSubmit = false, navigateTemplate = null, clearIsValue = false) => ({
        items,
        query: '',
        open: false,
        highlighted: -1,
        selectedValue: selected,

        // Menampilkan daftar item hasil penyaringan berdasarkan kata kunci pencarian yang diketik pengguna (tanpa membedakan huruf besar/kecil).
        get filteredItems() {
            const q = this.query.trim().toLowerCase();
            if (!q) return this.items;
            return this.items.filter((item) => String(item.label).toLowerCase().includes(q));
        },

        // Menentukan apakah sudah ada nilai yang terpilih, termasuk nilai "clear" yang dianggap sebagai pilihan sah bila clearIsValue aktif.
        get hasSelection() {
            return clearIsValue || (this.selectedValue !== null && this.selectedValue !== '' && this.selectedValue !== undefined);
        },

        // Menampilkan label dari item yang sedang terpilih, atau teks placeholder bila belum ada pilihan.
        get selectedLabel() {
            const found = this.items.find((item) => String(item.value) === String(this.selectedValue));
            return found ? found.label : placeholderOrClearLabel;
        },

        // Membuka daftar pilihan, mengosongkan kolom pencarian, lalu memfokuskan kursor ke kolom tersebut.
        openList() {
            this.open = true;
            this.query = '';
            this.highlighted = -1;
            this.$nextTick(() => this.$refs.searchInput && this.$refs.searchInput.focus());
        },

        // Menutup daftar pilihan dan menghapus sorotan item.
        closeList() {
            this.open = false;
            this.highlighted = -1;
        },

        // Menentukan item yang dipilih pengguna, memberi tahu komponen lain melalui event searchable-select-change, lalu mengarahkan ke halaman lain atau mengirim form otomatis sesuai konfigurasi yang diberikan.
        select(item) {
            this.selectedValue = item ? item.value : '';
            this.closeList();
            this.$dispatch('searchable-select-change', { value: this.selectedValue, item });
            // Menangani kondisi ketika navigateTemplate diberikan dengan mengarahkan pengguna ke halaman tujuan sesuai nilai yang dipilih.
            if (navigateTemplate && item) {
                window.location.href = navigateTemplate.replace('__VALUE__', encodeURIComponent(item.value));
                return;
            }
            // Menangani kondisi ketika autoSubmit diaktifkan dengan mengirim form terdekat setelah pilihan ditentukan.
            if (autoSubmit) {
                this.$nextTick(() => {
                    const form = this.$el.closest('form');
                    if (form) form.submit();
                });
            }
        },

        // Memindahkan sorotan (highlight) ke item berikutnya pada daftar pilihan.
        highlightNext() {
            if (this.highlighted < this.filteredItems.length - 1) this.highlighted++;
        },

        // Memindahkan sorotan (highlight) ke item sebelumnya pada daftar pilihan.
        highlightPrev() {
            if (this.highlighted > 0) this.highlighted--;
        },

        // Memilih item yang sedang disorot, misalnya saat pengguna menekan tombol Enter.
        selectHighlighted() {
            const item = this.filteredItems[this.highlighted];
            if (item) this.select(item);
        },
    }));

    // Digunakan untuk mengelola komponen searchable select banyak pilihan: memilih item menambah atau menghapusnya dari daftar terpilih tanpa menutup panel, sehingga pengguna dapat memilih beberapa item sekaligus.
    Alpine.data('searchableMultiSelect', (items = [], selectedValues = [], placeholder = 'Pilih') => ({
        items,
        query: '',
        open: false,
        highlighted: -1,
        // Menyiapkan daftar nilai terpilih awal dalam bentuk teks (string) agar perbandingan dengan nilai item konsisten.
        selected: Array.isArray(selectedValues) ? selectedValues.map(String) : [],

        // Menampilkan daftar item hasil penyaringan berdasarkan kata kunci pencarian yang diketik pengguna (tanpa membedakan huruf besar/kecil).
        get filteredItems() {
            const q = this.query.trim().toLowerCase();
            if (!q) return this.items;
            return this.items.filter((item) => String(item.label).toLowerCase().includes(q));
        },

        // Menentukan apakah sudah ada satu atau lebih item yang terpilih.
        get hasSelection() {
            return this.selected.length > 0;
        },

        // Menampilkan label item yang terpilih dipisahkan koma, atau teks placeholder bila belum ada yang dipilih.
        get selectedLabel() {
            if (this.selected.length === 0) return placeholder;
            const labels = this.selected
                .map((v) => this.items.find((item) => String(item.value) === String(v)))
                .filter(Boolean)
                .map((item) => item.label);
            return labels.length ? labels.join(', ') : placeholder;
        },

        // Menentukan apakah suatu item sudah termasuk dalam daftar pilihan yang terpilih.
        isSelected(item) {
            return this.selected.includes(String(item.value));
        },

        // Membuka daftar pilihan, mengosongkan kolom pencarian, lalu memfokuskan kursor ke kolom tersebut.
        openList() {
            this.open = true;
            this.query = '';
            this.highlighted = -1;
            this.$nextTick(() => this.$refs.searchInput && this.$refs.searchInput.focus());
        },

        // Menutup daftar pilihan dan menghapus sorotan item.
        closeList() {
            this.open = false;
            this.highlighted = -1;
        },

        // Menambahkan item ke daftar pilihan bila belum ada, atau menghapusnya bila sudah ada.
        toggle(item) {
            const v = String(item.value);
            this.selected = this.selected.includes(v)
                ? this.selected.filter((x) => x !== v)
                : [...this.selected, v];
        },

        // Memindahkan sorotan (highlight) ke item berikutnya pada daftar pilihan.
        highlightNext() {
            if (this.highlighted < this.filteredItems.length - 1) this.highlighted++;
        },

        // Memindahkan sorotan (highlight) ke item sebelumnya pada daftar pilihan.
        highlightPrev() {
            if (this.highlighted > 0) this.highlighted--;
        },

        // Menambah atau menghapus item yang sedang disorot dari daftar pilihan, misalnya saat pengguna menekan tombol Enter.
        toggleHighlighted() {
            const item = this.filteredItems[this.highlighted];
            if (item) this.toggle(item);
        },
    }));
});

// Digunakan untuk menerapkan mask otomatis "Jam:Menit" pada input jam manual berformat teks (bukan input type="time" atau dropdown), yaitu Jam Masuk/Pulang Shift, Jam Mulai/Selesai Izin, Mulai/Selesai Lembur, dan Jam Masuk/Pulang pada koreksi presensi.
// Field dikenali melalui atribut pattern jam yang sama sehingga tidak perlu class tambahan di tiap halaman; digit mengisi bagian jam (maksimal 2 digit) lalu bagian menit (maksimal 2 digit), dengan ":" selalu berada di antara keduanya.
// Contoh urutan mengetik: "" -> ":" -> "1:" -> "10:" -> "10:0" -> "10:00".
(function () {
    // Menentukan selector input jam berdasarkan atribut pattern Jam:Menit (00:00 sampai 23:59).
    const SELECTOR = 'input[pattern="([01][0-9]|2[0-3]):[0-5][0-9]"]';

    // Mengambil digit murni (maksimal 4 digit) dari nilai input saat ini dengan mengabaikan ":" dan karakter lain.
    function digitsFromValue(value) {
        return (value || '').replace(/\D/g, '').slice(0, 4);
    }

    // Menampilkan hasil format ke input, lalu menempatkan kursor secara wajar: selama bagian menit belum diisi, kursor berada tepat sebelum ":" agar bagian jam dapat dilanjutkan atau ditimpa; setelah menit mulai diisi, kursor mengikuti akhir digit menit.
    function setValue(el, digits) {
        digits = digits.slice(0, 4);
        const jam = digits.slice(0, 2);
        const menit = digits.slice(2, 4);
        el.value = jam + ':' + menit;

        const posisi = menit.length === 0 ? jam.length : jam.length + 1 + menit.length;
        el.setSelectionRange(posisi, posisi);
    }

    // Menampilkan ":" sebagai kondisi awal ketika field jam yang kosong difokuskan, sebagai penanda pola Jam:Menit.
    document.addEventListener('focusin', (e) => {
        const el = e.target;
        if (el.matches && el.matches(SELECTOR) && el.value === '') {
            setValue(el, '');
        }
    });

    // Mengosongkan kembali field yang ditinggalkan dalam keadaan hanya berisi ":" agar tidak tersimpan sebagai nilai ":" dan placeholder tampil kembali.
    document.addEventListener('focusout', (e) => {
        const el = e.target;
        if (el.matches && el.matches(SELECTOR) && el.value === ':') {
            el.value = '';
        }
    });

    // Mengendalikan penuh setiap ketikan, paste, dan penghapusan pada field jam agar ":" tidak terhapus atau tersisip sendiri dan posisi jam/menit selalu konsisten.
    document.addEventListener('beforeinput', (e) => {
        const el = e.target;
        if (!(el.matches && el.matches(SELECTOR))) return;
        e.preventDefault();

        // Menentukan apakah seluruh isi field sedang diblok sehingga ketikan atau penghapusan berikutnya menggantikan seluruh isi.
        const semuaTerpilih = el.value.length > 0 && el.selectionStart === 0 && el.selectionEnd === el.value.length;
        let digits = digitsFromValue(el.value);

        // Menangani penambahan digit dari ketikan, paste, atau komposisi dengan menggabungkannya ke digit yang sudah ada (maksimal 4 digit).
        if (e.inputType === 'insertText' || e.inputType === 'insertFromPaste' || e.inputType === 'insertCompositionText') {
            if (semuaTerpilih) digits = '';
            const tambahan = (e.data || '').replace(/\D/g, '');
            digits = (digits + tambahan).slice(0, 4);
        // Menangani penghapusan dengan membuang digit terakhir, atau mengosongkan seluruh isi bila semuanya sedang diblok.
        } else if (e.inputType && e.inputType.indexOf('delete') === 0) {
            digits = semuaTerpilih ? '' : digits.slice(0, -1);
        } else {
            // Menangani jenis input lain (misalnya undo/redo riwayat browser) dengan membiarkannya memakai perilaku bawaan browser.
            return;
        }

        setValue(el, digits);
    });
})();