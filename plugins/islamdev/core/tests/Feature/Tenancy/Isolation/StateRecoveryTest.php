<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Redis;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\StateProbe;
use Stancl\Tenancy\Events\TenancyBootstrapped;

it('clears session and authenticated-user memory after a controller exception', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    Exceptions::fake();
    try {
        $cookies = [];
        foreach ([[null, 'central'], [$a, 'A'], [$b, 'B']] as [$tenant, $value]) {
            $response = $probe->visit($this, $tenant, '/__step10/write', method: 'POST', data: ['value' => $value]);
            $response->assertOk();
            $cookies[$value] = $probe->cookies($response);
        }

        $probe->visit($this, $a, '/__step10/fail', $cookies['A'])->assertInternalServerError();
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 10 request failure');

        foreach ([[$b, 'B'], [null, 'central'], [$a, 'A']] as [$tenant, $value]) {
            $probe->visit($this, $tenant, cookies: $cookies[$value])->assertOk()
                ->assertJsonPath('cache', $value)->assertJsonPath('session', $value)
                ->assertJsonPath('file', $value)->assertJsonPath('user', null);
        }
    } finally {
        $probe->cleanup();
    }
});

it('restores completed bootstrappers when Redis initialization fails and recovers on the next request', function () {
    $a = $this->tenantFixtures->create();
    $probe = new StateProbe([$a]);
    $originalPassword = config('database.redis.sessions.password');
    $originalRedis = app('redis');

    Exceptions::fake();

    try {
        $response = $probe->visit(
            $this,
            path: '/__step10/write',
            method: 'POST',
            data: ['value' => 'central'],
        );
        $response->assertOk();
        $cookies = $probe->cookies($response);

        config([
            'database.redis.sessions.password' => 'step10-intentionally-invalid',
        ]);
        app()->forgetInstance('redis');
        Redis::clearResolvedInstance('redis');

        try {
            $probe->visit($this, $a, checkRestored: false)
                ->assertInternalServerError();

            Exceptions::assertReported(RedisException::class);
            RequestProbe::assertCentral();
        } finally {
            config(['database.redis.sessions.password' => $originalPassword]);
            app()->instance('redis', $originalRedis);
            Redis::clearResolvedInstance('redis');
        }

        $probe->assertRestored();

        $probe->visit(
            $this,
            $a,
            '/__step10/write',
            method: 'POST',
            data: ['value' => 'recovered'],
        )
            ->assertOk()
            ->assertJsonPath('cache', 'recovered')
            ->assertJsonPath('file', 'recovered');

        $probe->visit($this, cookies: $cookies)
            ->assertOk()
            ->assertJsonPath('session', 'central')
            ->assertJsonPath('cache', 'central')
            ->assertJsonPath('file', 'central');
    } finally {
        config(['database.redis.sessions.password' => $originalPassword]);
        app()->instance('redis', $originalRedis);
        Redis::clearResolvedInstance('redis');

        $probe->cleanup();
    }
});
it('restores all state after a final bootstrap listener throws and allows another initialization', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    $armed = true;
    Event::listen(TenancyBootstrapped::class, function () use (&$armed): void {
        if ($armed) {
            $armed = false;
            throw new RuntimeException('Intentional Step 10 bootstrap failure');
        }
    });
    Exceptions::fake();
    try {
        $probe->visit($this, $a)->assertInternalServerError();
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 10 bootstrap failure');
        expect($armed)->toBeFalse();
        foreach ([$b, $a, null] as $tenant) {
            $probe->visit($this, $tenant, '/__step10/write', method: 'POST', data: ['value' => 'healthy'])
                ->assertOk()->assertJsonPath('cache', 'healthy')->assertJsonPath('session', 'healthy')
                ->assertJsonPath('file', 'healthy')->assertJsonPath('user', null);
        }
    } finally {
        $armed = false;
        $probe->cleanup();
    }
});
