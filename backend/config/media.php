<?php

return [
    'verify_ssl' => filter_var(
        env('MEDIA_HTTP_VERIFY_SSL', env('WP_HTTP_VERIFY_SSL', env('AI_HTTP_VERIFY_SSL', true))),
        FILTER_VALIDATE_BOOLEAN
    ),
    'optimization' => [
        'enabled' => filter_var(env('MEDIA_OPTIMIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'max_width' => (int) env('MEDIA_OPTIMIZATION_MAX_WIDTH', 1200),
        'max_size_kb' => (int) env('MEDIA_OPTIMIZATION_MAX_SIZE_KB', 100),
        'prefer_webp' => filter_var(env('MEDIA_OPTIMIZATION_PREFER_WEBP', true), FILTER_VALIDATE_BOOLEAN),
        'jpeg_quality' => (int) env('MEDIA_OPTIMIZATION_JPEG_QUALITY', 82),
        'webp_quality' => (int) env('MEDIA_OPTIMIZATION_WEBP_QUALITY', 82),
        'png_compression' => (int) env('MEDIA_OPTIMIZATION_PNG_COMPRESSION', 6),
        'convert_to_jpeg' => filter_var(env('MEDIA_OPTIMIZATION_CONVERT_TO_JPEG', true), FILTER_VALIDATE_BOOLEAN),
    ],
];
