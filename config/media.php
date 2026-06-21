<?php

return [
    'disk' => env('MEDIA_DISK', 'public'),

    'base_folder' => env('MEDIA_BASE_FOLDER', 'uploads'),

    'max_upload_size_kb' => 5120,

    'allowed_mime_types' => [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ],

    'allowed_extensions' => [
        'jpg',
        'jpeg',
        'png',
        'webp',
        'pdf',
    ],

    'disallowed_extensions' => [
        'php',
        'php3',
        'php4',
        'php5',
        'phtml',
        'phar',
        'exe',
        'sh',
        'bat',
        'cmd',
        'js',
        'html',
        'htm',
        'svg',
    ],

    'allowed_folders' => [
        'products',
        'products/{id}',
        'users/{id}/avatars',
        'documents',
    ],

    'max_image_pixels'=> 5000000,
];
