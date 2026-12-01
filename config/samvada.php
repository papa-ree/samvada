<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Blind index nomor WhatsApp
    |--------------------------------------------------------------------------
    |
    | Kunci HMAC-SHA256 untuk `samvada_conversations.phone_hash`. Nomor asli
    | disimpan terenkripsi, tetapi tetap bisa dicari lewat index ini.
    |
    | Sengaja tidak ada fallback ke APP_KEY: kunci enkripsi dan kunci index
    | yang sama membuat dump tabel cukup untuk mencoba mendekripsi nomor.
    | Mengganti nilai ini membuat index lama tidak cocok lagi.
    |
    */

    'index_key' => env('SAMVADA_INDEX_KEY'),

    'timezone' => env('SAMVADA_TIMEZONE', 'Asia/Jakarta'),

    'queue' => [
        'connection' => env('SAMVADA_QUEUE_CONNECTION'),
        'name' => env('SAMVADA_QUEUE_NAME', 'default'),
        'tries' => (int) env('SAMVADA_QUEUE_TRIES', 3),
    ],

    'poll_seconds' => (int) env('SAMVADA_POLL_SECONDS', 10),

    'media' => [
        'disk' => env('SAMVADA_MEDIA_DISK', 'samvada'),
        'bucket' => env('SAMVADA_MEDIA_BUCKET'),
        'max_kb' => (int) env('SAMVADA_MEDIA_MAX_KB', 16384),
    ],

];
