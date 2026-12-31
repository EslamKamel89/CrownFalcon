<?php

declare(strict_types=1);

$root = dirname(__DIR__);

if (! preg_match('/^cf-test-[a-f0-9]{20}$/D', (string) getenv('CF_TEST_PROJECT'))
    || file_exists($root.'/.env')
    || ! is_file($root.'/.env.testing')
    || filesize($root.'/.env.testing') !== 0
    || file_exists($root.'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Run tests in a clean disposable project with python3 tests/Support/check-infrastructure.py');
}

$expected = [
    'APP_ENV' => 'testing',
    'PLATFORM_DOMAIN' => 'localhost',
    'DB_CONNECTION' => 'central',
    'DB_HOST' => 'postgres',
    'DB_DATABASE' => 'crownfalcon_test',
    'DB_USERNAME' => 'test_app',
    'SECONDARY_HOST' => 'postgres-secondary',
    'TENANT_DB_PRIMARY_HOST' => 'postgres',
    'TENANT_DB_SECONDARY_HOST' => 'postgres-secondary',
    'REDIS_HOST' => 'redis',
    'SESSION_DRIVER' => 'array',
    'CACHE_STORE' => 'array',
    'APP_CONFIG_CACHE' => '',
    'DB_URL' => '',
    'REDIS_URL' => '',
];

foreach ($expected as $key => $value) {
    if ((string) getenv($key) !== $value) {
        throw new RuntimeException("Unsafe test environment: $key");
    }
}

require_once $root.'/vendor/autoload.php';
