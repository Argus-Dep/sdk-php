<?php

return [
    'token'        => env('ARGUS_TOKEN'),
    'url'          => env('ARGUS_URL', 'https://app.argus-dep.app'),
    'project_name' => env('ARGUS_PROJECT_NAME', env('APP_NAME', 'My App')),
    'environment'  => env('ARGUS_ENV', env('APP_ENV', 'production')),
    'timeout'      => (int) env('ARGUS_TIMEOUT', 10),

    'composer' => [
        'enabled'       => (bool) env('ARGUS_COMPOSER_ENABLED', true),
        'lock_file'     => env('ARGUS_COMPOSER_LOCK',     base_path('composer.lock')),
        'manifest_file' => env('ARGUS_COMPOSER_MANIFEST', base_path('composer.json')),
        // Accepted values: 'daily' | 'hourly' | 'weekly' | false
        'schedule'      => env('ARGUS_COMPOSER_SCHEDULE', 'daily'),
    ],

    'npm' => [
        'enabled'       => (bool) env('ARGUS_NPM_ENABLED', false),
        'lock_file'     => env('ARGUS_NPM_LOCK',     base_path('package-lock.json')),
        'manifest_file' => env('ARGUS_NPM_MANIFEST', base_path('package.json')),
        'schedule'      => env('ARGUS_NPM_SCHEDULE', 'daily'),
    ],
];
