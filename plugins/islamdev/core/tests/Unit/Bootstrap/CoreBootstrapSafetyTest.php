<?php

namespace IslamDev\Core\Tests\Unit\Bootstrap;

use Symfony\Component\Process\Process;

it('rejects development execution through the shared package bootstrap', function () {
    $root = dirname(__DIR__, 6);
    $process = new Process(
        [PHP_BINARY, $root.'/plugins/islamdev/core/tests/bootstrap.php'],
        $root,
        ['APP_ENV' => 'local'],
    );
    $process->setTimeout(10);
    $process->run();

    expect($process->isSuccessful())->toBeFalse();
    expect($process->getOutput().$process->getErrorOutput())
        ->toContain('Unsafe test environment: APP_ENV');
});

it('rejects database URL overrides without exposing secrets through the package bootstrap', function () {
    $root = dirname(__DIR__, 6);
    $secret = 'core-bootstrap-secret-that-must-not-appear';
    $process = new Process(
        [PHP_BINARY, $root.'/plugins/islamdev/core/tests/bootstrap.php'],
        $root,
        ['DB_URL' => 'pgsql://postgres:'.$secret.'@postgres/postgres'],
    );
    $process->setTimeout(10);
    $process->run();

    expect($process->isSuccessful())->toBeFalse();
    expect($process->getOutput().$process->getErrorOutput())
        ->toContain('Unsafe test environment: DB_URL')
        ->not->toContain($secret);
});
