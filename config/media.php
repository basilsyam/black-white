<?php

return [
    'disk' => env('MEDIA_DISK', 'public'),
    'cdn_url' => env('MEDIA_CDN_URL'),
    'max_file_size_kb' => (int) env('MEDIA_MAX_FILE_SIZE_KB', 5120),
    'max_source_width' => 5000,
    'max_source_height' => 5000,
    'allowed_mimes' => [
        'image/jpeg',
        'image/png',
        'image/webp',
    ],
    'quality' => [
        'webp' => 84,
        'jpeg' => 86,
        'png' => 6,
    ],
    'product_sizes' => [
        'card' => 400,
        'detail' => 800,
        'gallery' => 1400,
    ],
    'banner_sizes' => [
        'desktop' => 1600,
        'mobile' => 800,
    ],
    'search' => [
        'debounce_ms' => 300,
        'autocomplete_limit' => 8,
    ],
];
