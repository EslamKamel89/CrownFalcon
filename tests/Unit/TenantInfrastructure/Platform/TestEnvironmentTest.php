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
    expect($process->getOutput().$process->getErrorOutput())->toContain('Unsafe test environment: '.$name);
})->with([
    'development environment' => ['APP_ENV', 'local'],
    'wrong Compose stack' => ['TEST_STACK', 'crownfalcon'],
    'SQLite fallback' => ['DB_CONNECTION', 'sqlite'],
    'external PostgreSQL target' => ['DB_HOST', 'host.docker.internal'],
    'development database' => ['DB_DATABASE', 'crownfalcon_platform'],
    'administrator login' => ['DB_USERNAME', 'postgres'],
    'database URL override' => ['DB_URL', 'pgsql://postgres@postgres/postgres'],
    'external Redis target' => ['REDIS_HOST', 'host.docker.internal'],
]);

it('does not expose a rejected database URL password', function () {
    $secret = 'step8-secret-that-must-not-appear';
    $process = new Process(
        command: [PHP_BINARY, 'tests/bootstrap.php'],
        cwd: dirname(__DIR__, 4),
        env: ['DB_URL' => 'pgsql://postgres:'.$secret.'@postgres/postgres'],
    );
    $process->run();
    expect($process->isSuccessful())->toBeFalse();
    expect($process->getOutput().$process->getErrorOutput())
        ->toContain('Unsafe test environment: DB_URL')
        ->not->toContain($secret);
});
