<?php

return [
    'processor' => [
        'preferred_driver' => env('IMAGE_PROCESSOR_DRIVER', 'imagick'),
    ],

    'storage' => [
        'sources_disk' => 'image_sources',
        'temporary_disk' => 'image_temp',
        'public_disk' => 'image_public',
    ],

    'limits' => [
        'maximum_upload_kib' => (int) env('IMAGE_MAX_UPLOAD_KIB', 10 * 1024),
        'maximum_dimension' => (int) env('IMAGE_MAX_DIMENSION', 10_000),
        'maximum_pixels' => (int) env('IMAGE_MAX_PIXELS', 40_000_000),
    ],

    'upload_token_ttl_minutes' => (int) env('IMAGE_UPLOAD_TOKEN_TTL_MINUTES', 10),

    'service_api' => [
        'bearer_token' => env('IMAGE_SERVICE_API_TOKEN'),
        'client_id' => env('IMAGE_SERVICE_CLIENT_ID', 'client'),
    ],

    'admin' => [
        'username' => env('IMAGE_ADMIN_USERNAME', 'admin'),
        'password' => env('IMAGE_ADMIN_PASSWORD'),
    ],
];
