<?php

declare(strict_types=1);

$expected = [
    'APP_ENV' => 'testing',
    'TEST_STACK' => 'crownfalcon-tests',
    'DB_CONNECTION' => 'central',
    'DB_HOST' => 'postgres',
    'DB_PORT' => '5432',
    'DB_DATABASE' => 'crownfalcon_test',
    'DB_USERNAME' => 'crownfalcon_test_app',
    'DB_URL' => '',
    'TEST_SECONDARY_DB_HOST' => 'postgres-secondary',
    'TEST_SECONDARY_DB_PORT' => '5432',
    'TEST_SECONDARY_DB_USERNAME' => 'crownfalcon_test_secondary_admin',
    'TEST_SECONDARY_DB_PASSWORD' => 'test-secondary-admin-password',
    'REDIS_HOST' => 'redis',
];

foreach ($expected as $name => $value) {
    $actualValue = getenv($name);
    if ($actualValue !== $value) {
        throw new RuntimeException("Unsafe test environment: {$name}");
    }
}

if (
    realpath(dirname(__DIR__)) !== '/var/www/html'
    || @file_get_contents('/work/test-environment') !== "crownfalcon-tests\n"
    || is_file(dirname(__DIR__).'/bootstrap/cache/config.php')
    || @file_get_contents(dirname(__DIR__).'/.env') !== ''
    || is_file(dirname(__DIR__).'/.env.testing')
) {
    throw new RuntimeException('Unsafe test workspace. Use the testing Compose file.');
}

require_once dirname(__DIR__).'/vendor/autoload.php';
