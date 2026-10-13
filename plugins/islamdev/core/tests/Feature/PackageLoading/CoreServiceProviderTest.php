<?php

use IslamDev\Core\Tests\Helpers\CoreLoaderProbe;

it('boots Core exactly once without database access or optional module state', function () {
    $probe = new CoreLoaderProbe;

    try {
        $result = $probe->run('inspect');

        expect($result)->toBe([
            'booted' => true,
            'cached' => false,
            'package_name' => 'core',
            'explicit_registrations' => 1,
            'configured_registrations' => 1,
            'registered_instances' => 1,
        ]);
    } finally {
        $probe->cleanup();
    }
});

it('boots Core exactly once from cached configuration in a new process', function () {
    $probe = new CoreLoaderProbe;

    try {
        expect($probe->run('cache'))->toBe(['cache_created' => true]);

        $result = $probe->run('inspect');

        expect($result)->toBe([
            'booted' => true,
            'cached' => true,
            'package_name' => 'core',
            'explicit_registrations' => 1,
            'configured_registrations' => 1,
            'registered_instances' => 1,
        ]);
    } finally {
        $probe->cleanup();
    }
});
