<?php

// PERBAIKAN (analisa black box BB-10): sebelumnya file ini tidak ada, jadi
// rule bawaan Laravel yang tidak diberi pesan kustom di masing-masing
// controller (mis. 'unique', 'required', 'min') menampilkan pesan default
// Bahasa Inggris - tidak konsisten dengan seluruh UI aplikasi yang
// berbahasa Indonesia. config/app.php sudah mengatur 'locale' => 'id',
// tapi tanpa file terjemahan ini Laravel otomatis jatuh ke
// 'fallback_locale' => 'en' untuk setiap rule yang belum diterjemahkan.
// Dengan file ini terpasang di lang/id/validation.php, SEMUA pesan
// validasi bawaan (termasuk field yang belum diberi pesan kustom di
// controller) otomatis berbahasa Indonesia.

return [
    /*
    |--------------------------------------------------------------------------
    | Baris Bahasa Validasi
    |--------------------------------------------------------------------------
    |
    | Baris berikut berisi pesan error default yang dipakai oleh kelas
    | validator. Sebagian rule memiliki beberapa versi seperti rule ukuran.
    | Anda bebas menyesuaikan pesan-pesan ini sesuai kebutuhan aplikasi.
    |
    */

    'accepted' => ':attribute harus disetujui.',
    'accepted_if' => ':attribute harus disetujui ketika :other adalah :value.',
    'active_url' => ':attribute bukan URL yang valid.',
    'after' => ':attribute harus tanggal setelah :date.',
    'after_or_equal' => ':attribute harus tanggal setelah atau sama dengan :date.',
    'alpha' => ':attribute hanya boleh berisi huruf.',
    'alpha_dash' => ':attribute hanya boleh berisi huruf, angka, strip, dan garis bawah.',
    'alpha_num' => ':attribute hanya boleh berisi huruf dan angka.',
    'array' => ':attribute harus berupa array.',
    'ascii' => ':attribute hanya boleh berisi karakter alfanumerik satu byte dan simbol.',
    'before' => ':attribute harus tanggal sebelum :date.',
    'before_or_equal' => ':attribute harus tanggal sebelum atau sama dengan :date.',
    'between' => [
        'array' => ':attribute harus memiliki antara :min - :max item.',
        'file' => ':attribute harus antara :min - :max kilobyte.',
        'numeric' => ':attribute harus antara :min - :max.',
        'string' => ':attribute harus antara :min - :max karakter.',
    ],
    'boolean' => ':attribute harus bernilai true atau false.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Password salah.',
    'date' => ':attribute bukan tanggal yang valid.',
    'date_equals' => ':attribute harus tanggal yang sama dengan :date.',
    'date_format' => ':attribute tidak cocok dengan format :format.',
    'decimal' => ':attribute harus memiliki :decimal desimal.',
    'declined' => ':attribute harus ditolak.',
    'declined_if' => ':attribute harus ditolak ketika :other adalah :value.',
    'different' => ':attribute dan :other harus berbeda.',
    'digits' => ':attribute harus :digits digit.',
    'digits_between' => ':attribute harus antara :min dan :max digit.',
    'dimensions' => ':attribute memiliki dimensi gambar yang tidak valid.',
    'distinct' => ':attribute memiliki nilai yang duplikat.',
    'doesnt_end_with' => ':attribute tidak boleh diakhiri dengan salah satu dari berikut: :values.',
    'doesnt_start_with' => ':attribute tidak boleh diawali dengan salah satu dari berikut: :values.',
    'email' => ':attribute harus berupa alamat email yang valid.',
    'ends_with' => ':attribute harus diakhiri dengan salah satu dari berikut: :values.',
    'enum' => ':attribute yang dipilih tidak valid.',
    'exists' => ':attribute yang dipilih tidak valid.',
    'file' => ':attribute harus berupa file.',
    'filled' => ':attribute harus diisi.',
    'gt' => [
        'array' => ':attribute harus memiliki lebih dari :value item.',
        'file' => ':attribute harus lebih besar dari :value kilobyte.',
        'numeric' => ':attribute harus lebih besar dari :value.',
        'string' => ':attribute harus lebih besar dari :value karakter.',
    ],
    'gte' => [
        'array' => ':attribute harus memiliki :value item atau lebih.',
        'file' => ':attribute harus lebih besar atau sama dengan :value kilobyte.',
        'numeric' => ':attribute harus lebih besar atau sama dengan :value.',
        'string' => ':attribute harus lebih besar atau sama dengan :value karakter.',
    ],
    'image' => ':attribute harus berupa gambar.',
    'in' => ':attribute yang dipilih tidak valid.',
    'in_array' => ':attribute tidak ada di dalam :other.',
    'integer' => ':attribute harus berupa bilangan bulat.',
    'ip' => ':attribute harus berupa alamat IP yang valid.',
    'ipv4' => ':attribute harus berupa alamat IPv4 yang valid.',
    'ipv6' => ':attribute harus berupa alamat IPv6 yang valid.',
    'json' => ':attribute harus berupa JSON string yang valid.',
    'lowercase' => ':attribute harus huruf kecil.',
    'lt' => [
        'array' => ':attribute harus memiliki kurang dari :value item.',
        'file' => ':attribute harus kurang dari :value kilobyte.',
        'numeric' => ':attribute harus kurang dari :value.',
        'string' => ':attribute harus kurang dari :value karakter.',
    ],
    'lte' => [
        'array' => ':attribute tidak boleh memiliki lebih dari :value item.',
        'file' => ':attribute harus kurang dari atau sama dengan :value kilobyte.',
        'numeric' => ':attribute harus kurang dari atau sama dengan :value.',
        'string' => ':attribute harus kurang dari atau sama dengan :value karakter.',
    ],
    'mac_address' => ':attribute harus berupa alamat MAC yang valid.',
    'max' => [
        'array' => ':attribute tidak boleh memiliki lebih dari :max item.',
        'file' => ':attribute tidak boleh lebih besar dari :max kilobyte.',
        'numeric' => ':attribute tidak boleh lebih besar dari :max.',
        'string' => ':attribute tidak boleh lebih besar dari :max karakter.',
    ],
    'max_digits' => ':attribute tidak boleh memiliki lebih dari :max digit.',
    'mimes' => ':attribute harus berupa file berjenis: :values.',
    'mimetypes' => ':attribute harus berupa file berjenis: :values.',
    'min' => [
        'array' => ':attribute harus memiliki minimal :min item.',
        'file' => ':attribute harus minimal :min kilobyte.',
        'numeric' => ':attribute harus minimal :min.',
        'string' => ':attribute harus minimal :min karakter.',
    ],
    'min_digits' => ':attribute harus memiliki minimal :min digit.',
    'missing' => ':attribute harus tidak ada.',
    'missing_if' => ':attribute harus tidak ada ketika :other adalah :value.',
    'missing_unless' => ':attribute harus tidak ada kecuali :other adalah :value.',
    'missing_with' => ':attribute harus tidak ada ketika :values ada.',
    'missing_with_all' => ':attribute harus tidak ada ketika :values ada.',
    'multiple_of' => ':attribute harus kelipatan dari :value.',
    'not_in' => ':attribute yang dipilih tidak valid.',
    'not_regex' => 'Format :attribute tidak valid.',
    'numeric' => ':attribute harus berupa angka.',
    'password' => [
        'letters' => ':attribute harus memiliki minimal satu huruf.',
        'mixed' => ':attribute harus memiliki minimal satu huruf besar dan satu huruf kecil.',
        'numbers' => ':attribute harus memiliki minimal satu angka.',
        'symbols' => ':attribute harus memiliki minimal satu simbol.',
        'uncompromised' => ':attribute yang diberikan telah muncul dalam kebocoran data. Silakan pilih :attribute yang berbeda.',
    ],
    'present' => ':attribute harus ada.',
    'prohibited' => ':attribute dilarang.',
    'prohibited_if' => ':attribute dilarang ketika :other adalah :value.',
    'prohibited_unless' => ':attribute dilarang kecuali :other ada di dalam :values.',
    'prohibits' => ':attribute melarang :other untuk ada.',
    'regex' => 'Format :attribute tidak valid.',
    'required' => ':attribute wajib diisi.',
    'required_array_keys' => ':attribute harus berisi entri untuk: :values.',
    'required_if' => ':attribute wajib diisi ketika :other adalah :value.',
    'required_if_accepted' => ':attribute wajib diisi ketika :other disetujui.',
    'required_unless' => ':attribute wajib diisi kecuali :other ada di dalam :values.',
    'required_with' => ':attribute wajib diisi ketika :values ada.',
    'required_with_all' => ':attribute wajib diisi ketika :values ada.',
    'required_without' => ':attribute wajib diisi ketika :values tidak ada.',
    'required_without_all' => ':attribute wajib diisi ketika tidak satupun dari :values ada.',
    'same' => ':attribute dan :other harus sama.',
    'size' => [
        'array' => ':attribute harus berisi :size item.',
        'file' => ':attribute harus berukuran :size kilobyte.',
        'numeric' => ':attribute harus berukuran :size.',
        'string' => ':attribute harus berukuran :size karakter.',
    ],
    'starts_with' => ':attribute harus diawali dengan salah satu dari berikut: :values.',
    'string' => ':attribute harus berupa string.',
    'timezone' => ':attribute harus berupa zona waktu yang valid.',
    'unique' => ':attribute sudah digunakan.',
    'uploaded' => ':attribute gagal diunggah.',
    'uppercase' => ':attribute harus huruf besar.',
    'url' => ':attribute harus berupa URL yang valid.',
    'ulid' => ':attribute harus berupa ULID yang valid.',
    'uuid' => ':attribute harus berupa UUID yang valid.',

    /*
    |--------------------------------------------------------------------------
    | Baris Bahasa Validasi Kustom
    |--------------------------------------------------------------------------
    |
    | Di sini Anda dapat menentukan pesan validasi kustom untuk atribut
    | menggunakan konvensi "atribut.aturan" untuk menamai baris. Ini
    | mempermudah pengaturan pesan spesifik untuk aturan atribut yang
    | diberikan.
    |
    */

    'custom' => [],

    /*
    |--------------------------------------------------------------------------
    | Nama Atribut Kustom
    |--------------------------------------------------------------------------
    |
    | Baris berikut dipakai untuk mengganti placeholder :attribute dengan
    | sesuatu yang lebih ramah baca, seperti "Alamat E-Mail" dibanding
    | "email". Ini membantu membuat pesan menjadi lebih ekspresif.
    |
    */

    'attributes' => [
        'nama' => 'nama',
        'username' => 'username',
        'email' => 'email',
        'password' => 'password',
        'current_password' => 'password saat ini',
        'id_jabatan' => 'jabatan',
        'id_shift' => 'shift',
        'no_hp' => 'no. HP',
        'alamat' => 'alamat',
        'tanggal_masuk' => 'tanggal masuk kerja',
        'status' => 'status',
        'nama_shift' => 'nama shift',
        'jam_masuk' => 'jam masuk',
        'jam_pulang' => 'jam pulang',
        'batas_waktu_presensi' => 'batas waktu presensi',
        'status_lembur' => 'status lembur',
        'buffer_awal' => 'buffer awal',
        'buffer_akhir' => 'buffer akhir',
        'toleransi' => 'toleransi keterlambatan',
        'lintas_hari' => 'lintas hari',
        'mulai_lembur' => 'jam mulai lembur',
        'selesai_lembur' => 'jam selesai lembur',
        'nama_jabatan' => 'nama jabatan',
        'jenis' => 'jenis pengajuan',
        'durasi' => 'durasi',
        'tanggal_mulai' => 'tanggal mulai',
        'tanggal_selesai' => 'tanggal selesai',
        'jam_mulai' => 'jam mulai',
        'jam_selesai' => 'jam selesai',
        'alasan' => 'alasan',
        'bukti' => 'bukti/lampiran',
        'id_karyawan' => 'karyawan',
        'tanggal_lembur' => 'tanggal lembur',
        'latitude' => 'garis lintang (latitude)',
        'longitude' => 'garis bujur (longitude)',
        'radius_nilai' => 'nilai radius',
        'radius_satuan' => 'satuan radius',
        'gunakan_foto_selfie' => 'foto selfie',
        'gunakan_radius_lokasi' => 'radius lokasi',
        'foto' => 'foto',
        'keterangan' => 'keterangan',
        'menit_terlambat' => 'menit terlambat',
        'jam_masuk_tanggal' => 'tanggal jam masuk',
        'jam_masuk_jam' => 'jam masuk',
        'jam_pulang_tanggal' => 'tanggal jam pulang',
        'jam_pulang_jam' => 'jam pulang',
        'pola_libur' => 'pola libur',
        'jenis_libur' => 'jenis libur',
        'hari_libur' => 'hari libur',
        'mulai_berlaku' => 'mulai berlaku',
        'sampai_tipe' => 'tipe akhir berulang',
        'sampai_tanggal' => 'tanggal akhir',
    ],

];
