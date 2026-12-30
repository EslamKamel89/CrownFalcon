<?php

declare(strict_types=1);

// Development hosts are postgres-primary and postgres-secondary in docker-compose.dev.yaml.
// Require explicit hosts in every environment so missing settings disable placement.
return [
    'primary' => [
        'host' => env('TENANT_DB_PRIMARY_HOST'),
        'port' => env('TENANT_DB_PRIMARY_PORT', 5432),
    ],
    'secondary' => [
        'host' => env('TENANT_DB_SECONDARY_HOST'),
        'port' => env('TENANT_DB_SECONDARY_PORT', 5432),
    ],
];
