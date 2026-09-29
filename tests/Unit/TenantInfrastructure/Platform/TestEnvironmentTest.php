<?php

use Symfony\Component\Process\Process;

it('rejects unsafe test configuration before loading the application', function (string $name, string $value) {
    $process = new Process(
        command: [PHP_BINARY, 'tests/bootstrap.php'],
        cwd: dirname(__DIR__, 4),
        env: [$name => $value],
    );
    $process->run();
    expect($process->isSuccessful())->toBeFalse();
    expect($process->getOutput() . $process->getErrorOutput())->toContain('Unsafe test environment: ' . $name);
})->with([
    'development environment' => ['APP_ENV', 'local'],
    'SQLite fallback' => ['DB_CONNECTION', 'sqlite'],
    'development PostgreSQL' => ['DB_HOST', 'postgres'],
    'development database' => ['DB_DATABASE', 'crownfalcon_platform'],
    'administrator login' => ['DB_USERNAME', 'postgres'],
    'database URL override' => ['DB_URL', 'pgsql://postgres@postgres/postgres'],
    'development Redis' => ['REDIS_HOST', 'redis'],
]);
