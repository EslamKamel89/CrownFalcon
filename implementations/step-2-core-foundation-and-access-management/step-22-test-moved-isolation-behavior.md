# Step 22 — Test moved isolation behavior

Implement [Step 22 of the Core plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-22--test-moved-isolation-behavior). Step 21 was accepted on 2026-11-14 following diff review and developer-confirmed passing checks. Apply this testing step manually and return the diff and verification evidence before advancing to Step 23.

Add two test files. The existing isolation tests cover direct HTTP sessions, cache and lock behavior, private files, and partial-bootstrap failure recovery. Existing Livewire routing tests cover context selection and replay status codes. The new tests exercise the moved provider and session middleware through actual shared-endpoint updates that read and write session, cache, and private-file values. They also verify that rejected updates cause no action execution or persisted writes and that healthy requests recover afterward.

Reuse Core's `StateProbe` for resource naming, cookies, session seeding, cleanup, and full restoration assertions. Use its existing cache key, session key, and relative file path so it owns everything the component writes. The component and its mount routes register inside each test application. Existing Core PSR-4 and Pest discovery cover both files.

The checked versions are Laravel 13.30.1, Livewire 4.4.3, Stancl Tenancy 3.10.1, Package Tools 1.93.3, and Pest 5.1.3. Boost documentation was consulted for snapshots, HTTP handling, and test structure. [Livewire snapshots](https://livewire.laravel.com/docs/4.x/javascript#the-snapshot-object)

## 1. Prepare the files

From the repository root with the development app running:

```bash
docker compose -f docker-compose.yaml exec -T app composer show --direct --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class LivewireStateProbe --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:test --pest LivewireStateIsolationTest --no-interaction
mv app/LivewireStateProbe.php plugins/islamdev/core/tests/Helpers/LivewireStateProbe.php
mv tests/Feature/LivewireStateIsolationTest.php plugins/islamdev/core/tests/Feature/Tenancy/Isolation/LivewireStateIsolationTest.php
```

Replace the generated placeholders with the complete contents below.

## 2. Add an observable state-writing test component

Create `plugins/islamdev/core/tests/Helpers/LivewireStateProbe.php` with the complete contents below.

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

final class LivewireStateProbe extends Component
{
    public string $run = '';

    public ?string $cacheValue = null;

    public ?string $sessionValue = null;

    public ?string $fileValue = null;

    public ?string $tenantId = null;

    public string $databaseName = '';

    public function mount(string $run): void
    {
        $this->run = $run;
        $this->readState();
    }

    public function writeState(string $value): void
    {
        $this->assertTestScope();
        config(['step22.action_entered' => true]);
        Cache::put($this->run, $value, 600);
        session()->put('step10_value', $value);
        Storage::disk('local')->put($this->run.'/same.txt', $value);
        $this->readState();
    }

    public function readState(): void
    {
        $this->assertTestScope();
        $this->cacheValue = Cache::get($this->run);
        $this->sessionValue = session()->get('step10_value');
        $path = $this->run.'/same.txt';
        $this->fileValue = Storage::disk('local')->exists($path)
            ? Storage::disk('local')->get($path)
            : null;
        $this->tenantId = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        $this->databaseName = DB::selectOne('SELECT current_database() AS name')->name;
    }

    public function render(): string
    {
        return '<div>'.e($this->tenantId ?? 'central').'</div>';
    }

    private function assertTestScope(): void
    {
        abort_unless(
            app()->environment('testing')
            && preg_match('/\Astep10_[a-f0-9]{12}\z/', $this->run) === 1,
            403,
        );
    }
}
```

## 3. Exercise the real update route and stored values

The helpers below mount a real component through Core's route groups and post its unchanged, signed snapshot to the configured shared update endpoint. Requests include the target context's encrypted cookie. Successful initial mounts register session IDs with `StateProbe`; update actions preserve those IDs. Every update checks the same full restoration baseline as the existing HTTP isolation tests.

A foreign snapshot is replayed with the target's own valid cookie, so the replay test exercises the snapshot boundary. A separate same-tenant snapshot test corrupts only its session owner and exercises the moved session middleware. Keep the existing tests alongside these three additional cases.

Create `plugins/islamdev/core/tests/Feature/Tenancy/Isolation/LivewireStateIsolationTest.php` with the complete contents below.

```php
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
 * @param array<string, string> $cookies
 * @param list<string> $parameters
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
    $response = $test->call('POST', RequestProbe::url(Livewire::getUpdateUri(), $tenant), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => $method, 'params' => $parameters]],
        ]],
    ], $cookies, [], [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_LIVEWIRE' => 'true',
    ]);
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
```

## 4. Format and verify

Run from the repository root. Use the existing isolated PostgreSQL and Redis stack and keep test execution serial. The disposable Compose project below gets a fresh source copy. The asset build supplies Nginx and home-page regression prerequisites.

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
git diff --check

bash <<'BASH'
set -euo pipefail
npm ci
npm run build
step22_project="crownfalcon-step22-$(date +%s)-$$"
compose() {
    docker compose -p "${step22_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. After diagnosis, remove its volumes with:\n' "$step22_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step22_project" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
printf 'Disposable test project %s\n' "$step22_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Isolation/LivewireStateIsolationTest.php

compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Isolation \
    plugins/islamdev/core/tests/Feature/Tenancy/Routing/TenantLivewireRoutingTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Routing/CoreRoutingBoundariesTest.php \
    tests/Feature/TenantInfrastructure/Routing/NginxBoundaryTest.php

compose run --rm tests php artisan test --compact --fail-on-skipped
BASH
```

Expected results:

- The three new cases pass alone. Writes through the actual Livewire update endpoint persist distinct values under identical logical keys and filenames for A, B, and platform. Later updates and direct HTTP reads retrieve the expected values and restore the baseline between requests.
- A valid same-tenant snapshot with a foreign session owner receives 403 before its action executes. Healthy B and platform updates succeed, then tenant A recovers after its session owner is repaired. Its original persisted values survive the rejected request.
- All six directed snapshot replays among A, B, and platform receive 403 using valid target cookies. The action flag remains false and all three stores retain their original values. Subsequent legitimate updates work.
- Existing cache-lock, cookie-replay, private-file, controller-failure, partial-bootstrap, Livewire routing, cached-route, and real Nginx regressions pass. The full suite passes without skips.

The test fixture uses real application routing, session middleware, Redis, storage, and database connections. Each test cleans its owned cache/file/session resources through `StateProbe` in `finally`; the inherited test case cleans its owned tenant databases and registry records. After success the script removes its disposable volumes. After failure it stops the services and prints the retained project's cleanup command. On an interrupted run, stop that project before removing only its volumes. Keep failure output and resolve the issue before rerunning the affected case and full suite.

## 5. Review handoff

Provide the two-file diff, the new file's focused results, the combined regression results, and the full-suite test/assertion totals and skip count. Confirm formatting, whitespace checks, and cleanup succeeded. Step 22 is complete only after the implementation diff and verification evidence are reviewed. The Steps 21–22 pair can then close and Step 23 can begin when requested.
