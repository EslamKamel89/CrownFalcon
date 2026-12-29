<?php

declare(strict_types=1);

use IslamDev\Core\CoreServiceProvider;

test('the host declares and loads mandatory Core once without opening a database', function (): void {
    $providers = require base_path('bootstrap/providers.php');

    expect(array_keys($providers, CoreServiceProvider::class, true))->toHaveCount(1);
    expect($this->app->getProviders(CoreServiceProvider::class))->toHaveCount(1);
    expect((new ReflectionClass(CoreServiceProvider::class))->getFileName())
        ->toBe(base_path('plugins/islamdev/core/src/CoreServiceProvider.php'));
    expect($this->app['db']->getConnections())->toBe([]);
});
