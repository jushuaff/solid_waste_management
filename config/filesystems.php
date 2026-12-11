<?php
/*
 * LINIS keeps all case documents on Storage::disk('local') to preserve
 * authenticated access checks in the controllers.
 *
 * - local: persistent local development / conventional VPS
 * - s3: persistent private S3-compatible bucket for production hosting
 * - ephemeral: /tmp scratch disk for explicitly flagged FICTIONAL DEMOS ONLY
 *
 * Ephemeral uploads are not durable across Vercel instances or restarts.
 */
$privateDriver = env('PRIVATE_STORAGE_DRIVER', 'local');
$demoEphemeral = $privateDriver === 'ephemeral'
    && filter_var(env('LINIS_DEMO_HOSTING', false), FILTER_VALIDATE_BOOL);

$privateDisk = match (true) {
    $privateDriver === 's3' => [
        'driver' => 's3',
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
        'bucket' => env('AWS_BUCKET'),
        'endpoint' => env('AWS_ENDPOINT'),
        'use_path_style_endpoint' => filter_var(env('AWS_USE_PATH_STYLE_ENDPOINT', false), FILTER_VALIDATE_BOOL),
        'visibility' => 'private',
        'throw' => true,
    ],
    $demoEphemeral => [
        'driver' => 'local',
        'root' => '/tmp/linis-demo-private',
        'serve' => false,
        'throw' => true,
    ],
    default => [
        'driver' => 'local',
        'root' => storage_path('app/private'),
        'serve' => false,
        'throw' => false,
    ],
};

return [
    'default' => 'local',
    'disks' => [
        'local' => $privateDisk,
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],
    ],
];
