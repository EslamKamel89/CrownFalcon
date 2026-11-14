<?php

use IslamDev\Core\Tests\Helpers\CoreRoutingProbe;

it('preserves Core and contributed route boundaries with and without a tenant-free route cache', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new CoreRoutingProbe;

    try {
        $ids = [(string) $a->id, (string) $b->id];
        $uncached = $probe->run('uncached', $ids);
        expect($probe->run('cache'))->toBe(['cache_created' => true]);
        $cached = $probe->run('cached', $ids);

        expect($uncached['recovered'])->toBeTrue();
        expect($cached)->toBe($uncached);
    } finally {
        $probe->cleanup();
    }
});
