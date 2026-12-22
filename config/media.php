<?php

return [
    /*
    |--------------------------------------------------------------------------
    | قرص التخزين للوسائط (يدعم محليًا 'public' أو سحابيًا 's3' / Cloudinary)
    |--------------------------------------------------------------------------
    */
    'disk' => env('MEDIA_DISK', 'public'),

    /*
    |--------------------------------------------------------------------------
    | إعدادات ضغط الصور وتحويلها تلقائيًا إلى WebP
    |--------------------------------------------------------------------------
    */
    'image' => [
        'profile_upload_mb' => 8,
        'format' => 'webp',
        'quality' => (int) env('MEDIA_WEBP_QUALITY', 82),
        // Bound decoded raster size before allocating GD image buffers.
        'max_decode_pixels' => (int) env('MEDIA_MAX_DECODE_PIXELS', 4000000),
        'max_decode_dimension' => 8192,
        'max_dimensions' => [
            'avatar' => [600, 600],
            'logo' => [600, 600],
            'cover' => [1600, 900],
            'store_cover' => [1620, 540],
            'product' => [1200, 1200],
            'story' => [1080, 1920],
            'document' => [1600, 1600],
            'default' => [1400, 1400],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | إعدادات القصص والفيديو والرفع السحابي المباشر
    |--------------------------------------------------------------------------
    */
    'story' => [
        'ttl_hours' => 24,
        'max_video_size_kb' => 15360, // 15 MB
        'max_video_duration_seconds' => 30,
        'max_image_size_kb' => 5120,
    ],

    'video' => [
        'queue' => env('MEDIA_QUEUE', 'default'),
        'ffmpeg_bin' => env('FFMPEG_BINARY', 'ffmpeg'),
        'ffprobe_bin' => env('FFPROBE_BINARY', 'ffprobe'),
        'target_height' => 720,
    ],

    'cloud_direct_upload' => [
        'enabled' => (bool) env('CLOUD_DIRECT_UPLOAD_ENABLED', false),
        'driver' => env('CLOUD_DIRECT_UPLOAD_DRIVER', 's3'),
        'webhook_secret' => env('MEDIA_WEBHOOK_SECRET'),
    ],
];
