// Digunakan untuk menampung komponen Alpine kecil yang dapat dipakai ulang di berbagai halaman, seperti dropdown, modal CRUD, form Lembur, dan searchable select.
document.addEventListener('alpine:init', () => {
    // Digunakan untuk mengelola status buka/tutup dropdown generik, misalnya pada filter kategori Komposisi Stok.
    Alpine.data('dropdown', () => ({
        open: false,
    }));

    // Digunakan untuk mengelola status modal tambah/ubah data secara inline pada halaman yang memakai modal "Tambah" dan "Ubah" (Kategori Barang, Satuan Barang), bukan halaman create/edit terpisah.
    Alpine.data('crudModal', () => ({
        showAdd: false,
        editItem: null,
    }));

    // Digunakan untuk mengelola form Ajukan Lembur oleh admin: mengambil shift karyawan yang dipilih, lalu menampilkan nama dan jam shiftnya secara otomatis (read-only) sesuai karyawan tsb. Shift tidak lagi memiliki aturan rentang jam lembur sendiri; jam lembur selalu diisi manual pada form ini.
    Alpine.data('lemburForm', (shifts = [], idShiftAwal = '', shiftKaryawanMap = {}) => ({
        shifts,
        idShift: idShiftAwal,

        // Mengambil data shift yang sedang terpilih dari daftar shift berdasarkan idShift saat ini.
        get shiftTerpilih() {
            return this.shifts.find((s) => String(s.id_shift) === String(this.idShift)) || null;
        },

        // Menampilkan nama shift beserta jam masuk dan jam pulangnya, atau pesan jika karyawan belum dipilih.
        get shiftLabel() {
            const s = this.shiftTerpilih;
            if (!s) return 'Pilih karyawan terlebih dahulu.';
            return s.jam_masuk && s.jam_pulang ? `${s.nama_shift} (${s.jam_masuk} - ${s.jam_pulang})` : s.nama_shift;
        },

        // Menangani kondisi ketika karyawan dipilih pada searchable select, dengan menyesuaikan shift secara otomatis mengikuti shift tetap milik karyawan tsb.
        setShiftDariKaryawan(idKaryawan) {
            const idShiftKaryawan = shiftKaryawanMap[idKaryawan];
            this.idShift = (idShiftKaryawan !== undefined && idShiftKaryawan !== null) ? String(idShiftKaryawan) : '';
        },
    }));

    // Digunakan untuk mengelola komponen searchable select satu pilihan: mendukung pencarian, submit otomatis, navigasi ke halaman lain, atau nilai "clear" yang dianggap sebagai pilihan sah.
    Alpine.data('searchableSelect', (items = [], selected = '', placeholderOrClearLabel = 'Pilih', autoSubmit = false, navigateTemplate = null, clearIsValue = false) => ({
        items,
        query: '',
        open: false,
        highlighted: -1,
        selectedValue: selected,

        // Menampilkan daftar item hasil penyaringan berdasarkan kata kunci pencarian yang diketik pengguna.
        get filteredItems() {
            const q = this.query.trim().toLowerCase();
            if (!q) return this.items;
            return this.items.filter((item) => String(item.label).toLowerCase().includes(q));
        },

        // Menentukan apakah sudah ada nilai yang terpilih, termasuk kasus nilai "clear" yang dianggap sebagai pilihan sah.
        get hasSelection() {
            return clearIsValue || (this.selectedValue !== null && this.selectedValue !== '' && this.selectedValue !== undefined);
        },

        // Menampilkan label dari item yang sedang terpilih, atau teks placeholder jika belum ada pilihan.
        get selectedLabel() {
            const found = this.items.find((item) => String(item.value) === String(this.selectedValue));
            return found ? found.label : placeholderOrClearLabel;
        },

        // Digunakan untuk membuka daftar pilihan dan menyiapkan ulang kolom pencarian.
        openList() {
            this.open = true;
            this.query = '';
            this.highlighted = -1;
            this.$nextTick(() => this.$refs.searchInput && this.$refs.searchInput.focus());
        },

        // Digunakan untuk menutup daftar pilihan.
        closeList() {
            this.open = false;
            this.highlighted = -1;
        },

        // Menentukan item yang dipilih pengguna, lalu mengarahkan ke halaman lain atau mengirim form secara otomatis sesuai konfigurasi yang diberikan.
        select(item) {
            this.selectedValue = item ? item.value : '';
            this.closeList();
            this.$dispatch('searchable-select-change', { value: this.selectedValue, item });
            // Menangani kondisi ketika navigateTemplate diberikan, pengguna diarahkan ke halaman tujuan sesuai nilai yang dipilih.
            if (navigateTemplate && item) {
                window.location.href = navigateTemplate.replace('__VALUE__', encodeURIComponent(item.value));
                return;
            }
            // Menangani kondisi ketika autoSubmit diaktifkan, form terdekat langsung dikirim setelah pilihan ditentukan.
            if (autoSubmit) {
                this.$nextTick(() => {
                    const form = this.$el.closest('form');
                    if (form) form.submit();
                });
            }
        },

        // Digunakan untuk memindahkan sorotan (highlight) ke item berikutnya pada daftar pilihan.
        highlightNext() {
            if (this.highlighted < this.filteredItems.length - 1) this.highlighted++;
        },

        // Digunakan untuk memindahkan sorotan (highlight) ke item sebelumnya pada daftar pilihan.
        highlightPrev() {
            if (this.highlighted > 0) this.highlighted--;
        },

        // Digunakan untuk memilih item yang sedang disorot, misalnya saat pengguna menekan tombol Enter.
        selectHighlighted() {
            const item = this.filteredItems[this.highlighted];
            if (item) this.select(item);
        },
    }));

    // Digunakan untuk mengelola komponen searchable select multi-pilihan: memilih item menambah/menghapusnya dari daftar terpilih tanpa menutup panel, agar pengguna dapat memilih beberapa item sekaligus.
    Alpine.data('searchableMultiSelect', (items = [], selectedValues = [], placeholder = 'Pilih') => ({
        items,
        query: '',
        open: false,
        highlighted: -1,
        selected: Array.isArray(selectedValues) ? selectedValues.map(String) : [],

        // Menampilkan daftar item hasil penyaringan berdasarkan kata kunci pencarian yang diketik pengguna.
        get filteredItems() {
            const q = this.query.trim().toLowerCase();
            if (!q) return this.items;
            return this.items.filter((item) => String(item.label).toLowerCase().includes(q));
        },

        // Menentukan apakah sudah ada satu atau lebih item yang terpilih.
        get hasSelection() {
            return this.selected.length > 0;
        },

        // Menampilkan daftar label item yang terpilih dipisahkan koma, atau teks placeholder jika belum ada yang dipilih.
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

        // Digunakan untuk membuka daftar pilihan dan menyiapkan ulang kolom pencarian.
        openList() {
            this.open = true;
            this.query = '';
            this.highlighted = -1;
            this.$nextTick(() => this.$refs.searchInput && this.$refs.searchInput.focus());
        },

        // Digunakan untuk menutup daftar pilihan.
        closeList() {
            this.open = false;
            this.highlighted = -1;
        },

        // Menambahkan atau menghapus suatu item dari daftar pilihan yang terpilih.
        toggle(item) {
            const v = String(item.value);
            this.selected = this.selected.includes(v)
                ? this.selected.filter((x) => x !== v)
                : [...this.selected, v];
        },

        // Digunakan untuk memindahkan sorotan (highlight) ke item berikutnya pada daftar pilihan.
        highlightNext() {
            if (this.highlighted < this.filteredItems.length - 1) this.highlighted++;
        },

        // Digunakan untuk memindahkan sorotan (highlight) ke item sebelumnya pada daftar pilihan.
        highlightPrev() {
            if (this.highlighted > 0) this.highlighted--;
        },

        // Digunakan untuk menambah/menghapus item yang sedang disorot dari daftar pilihan, misalnya saat pengguna menekan tombol Enter.
        toggleHighlighted() {
            const item = this.filteredItems[this.highlighted];
            if (item) this.toggle(item);
        },
    }));
});

// Menerapkan mask otomatis "Jam:Menit" pada semua input jam manual berformat teks (bukan
// <input type="time"> atau dropdown), yaitu field Jam Masuk/Pulang Shift, Jam Mulai/Selesai
// Izin, Mulai/Selesai Lembur, dan Jam Masuk/Pulang pada koreksi presensi. Field-field ini
// dikenali lewat atribut pattern jam yang sama, jadi tidak perlu penanda class tambahan di
// tiap halaman. Digit yang diketik mengisi bagian jam dahulu (maks. 2 digit), lalu otomatis
// lanjut mengisi bagian menit (maks. 2 digit), dengan ':' selalu berada di antara keduanya.
// Contoh urutan mengetik: '' -> ':' -> '1:' -> '10:' -> '10:0' -> '10:00'.
(function () {
    const SELECTOR = 'input[pattern="([01][0-9]|2[0-3]):[0-5][0-9]"]';

    // Mengambil digit murni (maks. 4 digit) dari nilai input saat ini, mengabaikan ':' dan karakter lain.
    function digitsFromValue(value) {
        return (value || '').replace(/\D/g, '').slice(0, 4);
    }

    // Menampilkan hasil format ke input, lalu menempatkan kursor secara wajar: selama bagian
    // menit belum diisi sama sekali, kursor diletakkan tepat SEBELUM ':' (siap melanjutkan
    // mengisi/menimpa bagian jam), bukan di paling akhir teks (yang berarti melewati ':').
    // Begitu bagian menit sudah mulai diisi, kursor mengikuti akhir digit menit yang diketik.
    function setValue(el, digits) {
        digits = digits.slice(0, 4);
        const jam = digits.slice(0, 2);
        const menit = digits.slice(2, 4);
        el.value = jam + ':' + menit;

        const posisi = menit.length === 0 ? jam.length : jam.length + 1 + menit.length;
        el.setSelectionRange(posisi, posisi);
    }

    // Menampilkan ':' sebagai kondisi awal begitu field kosong difokus, sebagai penanda pola Jam:Menit.
    document.addEventListener('focusin', (e) => {
        const el = e.target;
        if (el.matches && el.matches(SELECTOR) && el.value === '') {
            setValue(el, '');
        }
    });

    // Mengosongkan kembali field yang ditinggalkan dalam keadaan hanya berisi ':' (tidak ada digit yang diisi),
    // supaya tidak tersimpan sebagai nilai ':' dan placeholder tampil kembali.
    document.addEventListener('focusout', (e) => {
        const el = e.target;
        if (el.matches && el.matches(SELECTOR) && el.value === ':') {
            el.value = '';
        }
    });

    // Mengendalikan penuh setiap perubahan ketikan/paste/hapus pada field jam, supaya ':' tidak
    // pernah bisa terhapus/tersisip sendiri secara tidak sengaja dan posisi jam/menit selalu konsisten.
    document.addEventListener('beforeinput', (e) => {
        const el = e.target;
        if (!(el.matches && el.matches(SELECTOR))) return;
        e.preventDefault();

        const semuaTerpilih = el.value.length > 0 && el.selectionStart === 0 && el.selectionEnd === el.value.length;
        let digits = digitsFromValue(el.value);

        if (e.inputType === 'insertText' || e.inputType === 'insertFromPaste' || e.inputType === 'insertCompositionText') {
            if (semuaTerpilih) digits = '';
            const tambahan = (e.data || '').replace(/\D/g, '');
            digits = (digits + tambahan).slice(0, 4);
        } else if (e.inputType && e.inputType.indexOf('delete') === 0) {
            digits = semuaTerpilih ? '' : digits.slice(0, -1);
        } else {
            // Jenis input lain (mis. undo/redo riwayat browser) dibiarkan memakai perilaku bawaan.
            return;
        }

        setValue(el, digits);
    });
})();