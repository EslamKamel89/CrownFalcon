<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\LivewireStateProbe;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\StateProbe;
use Livewire\Livewire;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

function step22RegisterRoutes(StateProbe $probe): void
{
    Livewire::component('testing.state-isolation', LivewireStateProbe::class);
    $handler = function () use ($probe): JsonResponse {
        return response()->json([
            'html' => Livewire::mount('testing.state-isolation', ['run' => $probe->run]),
            'session_id' => session()->getId(),
        ]);
    };

    Route::domain(config('domains.platform'))
        ->middleware('core.platform')
        ->get('/__step22/livewire', $handler)
        ->name('test.step22.platform');
    Route::domain('{tenant}.'.config('domains.platform'))
        ->middleware('core.tenant')
        ->get('/__step22/livewire', $handler)
        ->name('test.step22.tenant');
}

/** @return array{snapshot: string, cookies: array<string, string>, session_id: string} */
function step22Mount(TestCase $test, StateProbe $probe, ?Tenant $tenant): array
{
    $response = $probe->visit($test, $tenant, '/__step22/livewire')->assertOk();
    Assert::assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $response->json('html'), $matches));
    $snapshot = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $decoded = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
    Assert::assertArrayHasKey('tenancy_tenant_id', $decoded['memo']);
    Assert::assertSame($tenant?->id, $decoded['memo']['tenancy_tenant_id']);

    return [
        'snapshot' => $snapshot,
        'cookies' => $probe->cookies($response),
        'session_id' => $response->json('session_id'),
    ];
}

/**
 * @param  array<string, string>  $cookies
 * @param  list<string>  $parameters
 */
function step22Update(
    TestCase $test,
    StateProbe $probe,
    ?Tenant $tenant,
    string $snapshot,
    array $cookies,
    string $method,
    array $parameters = [],
): TestResponse {
    $payload = [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => $method, 'params' => $parameters]],
        ]],
    ];
    $response = $test->call('POST', RequestProbe::url(Livewire::getUpdateUri(), $tenant), [], $cookies, [], [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_LIVEWIRE' => 'true',
        'CONTENT_TYPE' => 'application/json',
    ], json_encode($payload, JSON_THROW_ON_ERROR));
    $probe->assertRestored();

    return $response;
}

function step22AssertValues(TestResponse $response, string $value, ?Tenant $tenant): string
{
    $response->assertOk();
    $snapshot = $response->json('components.0.snapshot');
    Assert::assertIsString($snapshot);
    $decoded = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
    Assert::assertSame($value, $decoded['data']['cacheValue']);
    Assert::assertSame($value, $decoded['data']['sessionValue']);
    Assert::assertSame($value, $decoded['data']['fileValue']);
    Assert::assertSame($tenant?->id, $decoded['data']['tenantId']);
    Assert::assertSame($tenant?->id, $decoded['memo']['tenancy_tenant_id']);
    Assert::assertSame(
        $tenant?->tenancy_db_name ?? config('database.connections.central.database'),
        $decoded['data']['databaseName'],
    );

    return $snapshot;
}

it('isolates persisted state while real Livewire updates switch A B and platform contexts', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    step22RegisterRoutes($probe);
    $contexts = ['a' => $a, 'b' => $b, 'central' => null];
    $clients = [];

    try {
        foreach ($contexts as $label => $tenant) {
            $client = step22Mount($this, $probe, $tenant);
            $initial = json_decode($client['snapshot'], true, flags: JSON_THROW_ON_ERROR);
            expect($initial['data']['cacheValue'])->toBeNull();
            expect($initial['data']['sessionValue'])->toBeNull();
            expect($initial['data']['fileValue'])->toBeNull();
            $response = step22Update($this, $probe, $tenant, $client['snapshot'], $client['cookies'], 'writeState', [$label]);
            $client['snapshot'] = step22AssertValues($response, $label, $tenant);
            $clients[$label] = $client;
        }

        foreach (['a', 'b', 'central', 'a'] as $label) {
            $tenant = $contexts[$label];
            $client = $clients[$label];
            $response = step22Update($this, $probe, $tenant, $client['snapshot'], $client['cookies'], 'readState');
            $clients[$label]['snapshot'] = step22AssertValues($response, $label, $tenant);
            $probe->visit($this, $tenant, cookies: $client['cookies'])->assertOk()
                ->assertJsonPath('cache', $label)->assertJsonPath('session', $label)->assertJsonPath('file', $label);
        }
    } finally {
        $probe->cleanup();
    }
});

it('rejects a foreign session owner on a same-tenant Livewire update and recovers without writes', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    step22RegisterRoutes($probe);

    try {
        $client = step22Mount($this, $probe, $a);
        $response = step22Update($this, $probe, $a, $client['snapshot'], $client['cookies'], 'writeState', ['a']);
        $snapshot = step22AssertValues($response, 'a', $a);
        $probe->seedSession($a, $client['session_id'], ['_tenant_id' => $b->id]);
        config(['step22.action_entered' => false]);

        step22Update($this, $probe, $a, $snapshot, $client['cookies'], 'writeState', ['forbidden'])->assertForbidden();
        expect(config('step22.action_entered'))->toBeFalse();

        foreach (['b' => $b, 'central' => null] as $label => $tenant) {
            $healthy = step22Mount($this, $probe, $tenant);
            $response = step22Update($this, $probe, $tenant, $healthy['snapshot'], $healthy['cookies'], 'writeState', [$label]);
            step22AssertValues($response, $label, $tenant);
        }

        $probe->seedSession($a, $client['session_id'], ['_tenant_id' => $a->id]);
        $probe->visit($this, $a, cookies: $client['cookies'])->assertOk()
            ->assertJsonPath('cache', 'a')->assertJsonPath('session', 'a')->assertJsonPath('file', 'a');
        $response = step22Update($this, $probe, $a, $snapshot, $client['cookies'], 'writeState', ['recovered']);
        step22AssertValues($response, 'recovered', $a);
    } finally {
        $probe->cleanup();
    }
});

it('rejects cross-context signed snapshot replays before an action can change stored state', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);
    step22RegisterRoutes($probe);
    $contexts = ['a' => $a, 'b' => $b, 'central' => null];
    $clients = [];

    try {
        foreach ($contexts as $label => $tenant) {
            $client = step22Mount($this, $probe, $tenant);
            $response = step22Update($this, $probe, $tenant, $client['snapshot'], $client['cookies'], 'writeState', [$label]);
            $client['snapshot'] = step22AssertValues($response, $label, $tenant);
            $clients[$label] = $client;
        }

        foreach ([['a', 'b'], ['b', 'a'], ['a', 'central'], ['central', 'a'], ['b', 'central'], ['central', 'b']] as [$source, $target]) {
            config(['step22.action_entered' => false]);
            step22Update(
                $this,
                $probe,
                $contexts[$target],
                $clients[$source]['snapshot'],
                $clients[$target]['cookies'],
                'writeState',
                ['forbidden'],
            )->assertForbidden();
            expect(config('step22.action_entered'))->toBeFalse();

            foreach ($contexts as $label => $tenant) {
                $probe->visit($this, $tenant, cookies: $clients[$label]['cookies'])->assertOk()
                    ->assertJsonPath('cache', $label)->assertJsonPath('session', $label)->assertJsonPath('file', $label);
            }
        }

        foreach (['a', 'b', 'central', 'a'] as $label) {
            $client = $clients[$label];
            $response = step22Update($this, $probe, $contexts[$label], $client['snapshot'], $client['cookies'], 'readState');
            $clients[$label]['snapshot'] = step22AssertValues($response, $label, $contexts[$label]);
        }
    } finally {
        $probe->cleanup();
    }
});
