<?php
/*
 * Private case evidence and payment documents use Storage::disk('local')
 * throughout the app. For serverless deployment, configure that existing
 * disk to use PRIVATE_STORAGE_DRIVER=s3 so existing authenticated routes
 * keep authorization and files persist across container replacements.
 */
$remotePrivate = env('PRIVATE_STORAGE_DRIVER', 'local') === 's3';

return [
    'default' => 'local',
    'disks' => [
        'local' => $remotePrivate ? [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => filter_var(env('AWS_USE_PATH_STYLE_ENDPOINT', false), FILTER_VALIDATE_BOOL),
            'visibility' => 'private',
            'throw' => true,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
        ],
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],
    ],
];
