<?php

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
    'access_timezone' => env('ACCESS_TIMEZONE', 'UTC'),
    'mercadopago_api_url' => env('MERCADOPAGO_API_URL', 'https://api.mercadopago.com'),
    'mercadopago_webhook_url' => env('MERCADOPAGO_WEBHOOK_URL', env('APP_URL', 'http://localhost:8000').'/api/v1/webhooks/mercadopago'),
    'media' => [
        'disk' => env('MEDIA_FILESYSTEM', env('FILESYSTEM_DISK', 'local')),
        'image_max_mb' => (int) env('MEDIA_IMAGE_MAX_MB', 10),
        'video_max_mb' => (int) env('MEDIA_VIDEO_MAX_MB', 200),
        'video_max_seconds' => (int) env('MEDIA_VIDEO_MAX_SECONDS', 60),
        'audio_max_mb' => (int) env('MEDIA_AUDIO_MAX_MB', 10),
        'zip_expiration_minutes' => (int) env('MEDIA_ZIP_EXPIRATION_MINUTES', 60),
        'ffmpeg_binary' => env('MEDIA_FFMPEG_BINARY', 'ffmpeg'),
        'ffprobe_binary' => env('MEDIA_FFPROBE_BINARY', 'ffprobe'),
    ],
    'advertising' => [
        'default_duration_seconds' => 60,
        'max_duration_seconds' => 60,
        'manifest_url_minutes' => 10,
    ],
    'tv' => [
        'player_url' => env('TV_PLAYER_URL', env('APP_URL', 'http://localhost:8000').'/tv'),
        'pairing_minutes' => (int) env('TV_PAIRING_MINUTES', 60),
        'command_expiration_minutes' => (int) env('TV_COMMAND_EXPIRATION_MINUTES', 15),
    ],
];
