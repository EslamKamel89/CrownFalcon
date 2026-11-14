<?php

use Illuminate\Support\Facades\Cache;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\StateProbe;

it('isolates identical cache keys and preserves other caches and sessions when one tenant is cleared', function () {
    /* @var Tenant $a */
    $a = $this->tenantFixtures->create();
    /* @var Tenant $b */
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    try {
        $contexts = [[null, 'central'], [$a, 'A'], [$b, 'B']];
        $cookies = [];
        foreach ($contexts as [$tenant, $value]) {
            $response = $probe->visit($this, $tenant, '/__step10/write', method: 'POST', data: ['value' => $value]);
            $response->assertOk()->assertJsonPath('cache', $value);
            $cookies[$value] = $probe->cookies($response);
        }

        $probe->visit($this, $a, '/__step10/clear', $cookies['A'], 'POST')->assertOk()->assertJsonPath('cache', null);

        foreach ($contexts as [$tenant, $value]) {
            $probe->visit($this, $tenant, cookies: $cookies[$value])->assertOk()
                ->assertJsonPath('cache', $value === 'A' ? null : $value)
                ->assertJsonPath('session', $value)
                ->assertJsonPath('file', $value);
        }
    } finally {
        $probe->cleanup();
    }
});

it('isolates the same logical lock across contexts and retains ownership through cache clearing', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    $locks = [];
    try {
        foreach ([null, $a, $b] as $tenant) {
            $probe->within($tenant, function () use ($probe, &$locks): void {
                $lock = context_lock($probe->run, 120);
                $locks[] = $lock;
                expect($lock->get())->toBeTrue();
                expect(context_lock($probe->run, 120)->get())->toBeFalse();
                expect(context_lock($probe->run, 120)->release())->toBeFalse();
            });
        }
        $probe->within($a, function () use ($probe): void {
            Cache::flush();
            expect(context_lock($probe->run, 120)->get())->toBeFalse();
        });
        foreach ([null, $a, $b] as $index => $tenant) {
            expect($locks[$index]->release())->toBeTrue();
            $probe->within($tenant, function () use ($probe): void {
                expect(context_lock($probe->run)->get(fn (): string => 'acquired'))->toBe('acquired');
            });
        }
        $probe->assertRestored();
    } finally {
        foreach ($locks as $lock) {
            $lock->release();
        }
        $probe->cleanup();
    }
});

it('rejects a context lock without a bounded positive lifetime', function (int $seconds) {
    expect(fn () => context_lock('invalid-lifetime', $seconds))->toThrow(InvalidArgumentException::class);
})->with([0, -1]);
