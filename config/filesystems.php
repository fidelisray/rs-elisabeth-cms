<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Media Disk
    |--------------------------------------------------------------------------
    |
    | Satu-satunya disk untuk seluruh media konten (upload Filament, konversi
    | WebP, dan URL gambar di API). Semua kode harus memakai config ini, bukan
    | literal nama disk, agar upload dan URL tidak pernah menunjuk disk berbeda.
    | Berlaku sama di semua environment.
    |
    */

    'media_disk' => env('MEDIA_DISK', 's3'),

    /*
    |--------------------------------------------------------------------------
    | Dynamic Form Private Upload Disk
    |--------------------------------------------------------------------------
    |
    | Disk privat khusus lampiran responden form dinamis. Di lingkungan produksi
    | direkomendasikan menunjuk ke bucket MinIO terpisah lewat MINIO_PRIVATE_BUCKET
    | (100% privat tanpa URL publik maupun proxy media). Jika MINIO_PRIVATE_BUCKET
    | kosong, konfigurasi otomatis fallback aman ke MINIO_BUCKET dengan proteksi
    | Bucket Policy prefix-scoped pada "dynamic-forms/*".
    |
    */

    'dynamic_form_private_disk' => env('DYNAMIC_FORM_PRIVATE_DISK', 's3_private'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('MINIO_ACCESS_KEY'),
            'secret' => env('MINIO_SECRET_KEY'),
            'region' => env('MINIO_REGION', 'us-east-1'),
            'bucket' => env('MINIO_BUCKET'),
            'url' => env('MINIO_URL_PUBLIC'),
            'endpoint' => env('MINIO_ENDPOINT'),
            'use_path_style_endpoint' => env('MINIO_USE_PATH_STYLE_ENDPOINT', true),
            'throw' => false,
            'report' => false,
        ],

        's3_private' => [
            'driver' => 's3',
            'key' => env('MINIO_PRIVATE_ACCESS_KEY') ?: env('MINIO_ACCESS_KEY'),
            'secret' => env('MINIO_PRIVATE_SECRET_KEY') ?: env('MINIO_SECRET_KEY'),
            'region' => env('MINIO_PRIVATE_REGION') ?: env('MINIO_REGION', 'us-east-1'),
            'bucket' => env('MINIO_PRIVATE_BUCKET') ?: env('MINIO_BUCKET'),
            'endpoint' => env('MINIO_PRIVATE_ENDPOINT') ?: env('MINIO_ENDPOINT'),
            'use_path_style_endpoint' => env('MINIO_USE_PATH_STYLE_ENDPOINT', true),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],

        // 's3' => [
        //     'driver' => 's3',
        //     'key' => env('AWS_ACCESS_KEY_ID'),
        //     'secret' => env('AWS_SECRET_ACCESS_KEY'),
        //     'region' => env('AWS_DEFAULT_REGION'),
        //     'bucket' => env('AWS_BUCKET'),
        //     'url' => env('AWS_URL'),
        //     'endpoint' => env('AWS_ENDPOINT'),
        //     'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
        //     'throw' => false,
        //     'report' => false,
        // ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
