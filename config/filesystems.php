<?php

// Digunakan untuk menentukan konfigurasi penyimpanan berkas (disk) aplikasi beserta tautan simbolik storage.
return [

    // Menentukan disk bawaan berdasarkan FILESYSTEM_DISK (bawaan local).
    'default' => env('FILESYSTEM_DISK', 'local'),

    // Menentukan daftar disk penyimpanan yang tersedia beserta driver dan lokasinya.
    'disks' => [

        // Menentukan disk lokal pada storage/app yang tidak dapat diakses langsung dari web.
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            'throw' => false,
        ],

        // Menentukan disk publik pada storage/app/public yang dapat diakses melalui URL /storage setelah tautan storage dibuat.
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],

        // Menentukan disk privat pada storage/app/presensi_private untuk berkas presensi (misalnya bukti pengajuan) yang tidak boleh diakses langsung dari web dan disajikan melalui FileController.
        'presensi_private' => [
            'driver' => 'local',
            'root' => storage_path('app/presensi_private'),
            'visibility' => 'private',
            'throw' => false,
        ],

        // Menentukan disk Amazon S3 beserta kredensial, bucket, dan endpoint dari berkas .env.
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
        ],

    ],

    // Menentukan tautan simbolik yang dibuat oleh perintah storage:link, yaitu public/storage menuju storage/app/public.
    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];