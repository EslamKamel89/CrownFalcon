<?php

return [
    'default' => env('TENANT_DB_DEFAULT_SERVER', 'primary'),

    'servers' => [
        'primary' => [
            'driver' => 'pgsql',
            'url' => null,
            'host' => env('DB_HOST', 'postgres'),
            'port' => env('DB_PORT', '5432'),
            'charset' => 'utf8',
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'disable'),
            'administrator' => [
                'database' => env('TENANT_DB_PRIMARY_ADMIN_DATABASE', 'postgres'),
                'username' => env('TENANT_DB_PRIMARY_ADMIN_USERNAME', 'postgres'),
                'password' => env('TENANT_DB_PRIMARY_ADMIN_PASSWORD', env('POSTGRES_PASSWORD')),
            ],
        ],
        ...(env('TEST_STACK') === 'crownfalcon-tests' ? [
            'secondary' => [
                'driver' => 'pgsql',
                'url' => null,
                'host' => env('TEST_SECONDARY_DB_HOST'),
                'port' => env('TEST_SECONDARY_DB_PORT'),
                'charset' => 'utf8',
                'search_path' => 'public',
                'sslmode' => 'disable',
                'administrator' => [
                    'database' => 'postgres',
                    'username' => env('TEST_SECONDARY_DB_USERNAME'),
                    'password' => env('TEST_SECONDARY_DB_PASSWORD'),
                ],
            ],
        ] : []),
    ],
];
