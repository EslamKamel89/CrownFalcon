<?php

namespace IslamDev\Core\Tests\Feature\Tenancy;

use IslamDev\Core\Tests\Helpers\CentralMigrationProbe;

it('creates a fresh central schema through Core without executing tenant migrations', function () {
    $probe = new CentralMigrationProbe;

    try {
        expect($probe->run('fresh'))->toBe(['mode' => 'fresh', 'passed' => true]);
    } finally {
        $probe->cleanup();
    }
});

it('preserves historical migration records and existing data when the migration path moves into Core', function () {
    $probe = new CentralMigrationProbe;

    try {
        expect($probe->run('upgrade'))->toBe(['mode' => 'upgrade', 'passed' => true]);
    } finally {
        $probe->cleanup();
    }
});

it('rejects central schema or history execution across database scope boundaries', function (string $mode) {
    $probe = new CentralMigrationProbe;

    try {
        expect($probe->run($mode))->toBe(['mode' => $mode, 'passed' => true]);
    } finally {
        $probe->cleanup();
    }
})->with([
    'tenant default after application boot' => 'guard-default',
    'explicit tenant connection with globally registered paths' => 'guard-explicit',
    'explicit central directory with a tenant history connection' => 'guard-path',
    'central credential migration with a tenant history connection' => 'guard-credential',
    'central rollback with a tenant history connection' => 'guard-rollback',
    'central history with a tenant schema connection' => 'guard-schema',
]);
