# Step 56 — Test permission state across context changes

Start from accepted Step 55. These tests use real PostgreSQL and Redis connections in the guarded testing stack. One test retains authorization models across scope switches. The other sends seven real jobs through one worker process, following Core's existing worker subprocess pattern. Each test owns a unique cache namespace and removes its own central records, cache entries, and queue artifacts.

Run from the repository root. Generate the Pest stub, then move it to Core.

```bash
php artisan make:test --pest ScopedPermissionStateTest --no-interaction
mv tests/Feature/ScopedPermissionStateTest.php \
    plugins/islamdev/core/tests/Feature/Security/Permissions/ScopedPermissionStateTest.php
```

## Add the test-only job and worker

Create `plugins/islamdev/core/tests/Helpers/PermissionStateProbeJob.php` with these complete contents.

```php
<?php

declare(strict_types=1);

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use RuntimeException;

final class PermissionStateProbeJob implements ShouldQueue
{
    use Queueable;

    private static ?User $previousUser = null;

    private static ?string $previousPermission = null;

    public function __construct(
        public string $run,
        public int $sequence,
        public int $userId,
        public string $roleName,
        public string $permission,
        public bool $revoke = false,
    ) {}

    public function handle(ScopedPermissionRegistrar $registrar): void
    {
        require base_path('tests/bootstrap.php');

        if (preg_match('/\Apermission56_[a-f0-9]{12}\z/', $this->run) !== 1) {
            throw new RuntimeException('Invalid permission worker fixture.');
        }

        $tenantKey = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        $priorGrant = self::$previousUser?->can(self::$previousPermission);
        $user = User::query()->findOrFail($this->userId);
        $allowedBefore = $user->can($this->permission);
        $permissionsBefore = $user->getAllPermissions()->pluck('name')->all();
        $cacheStore = $registrar->getCacheRepository();
        $warmBefore = $cacheStore->has($registrar->cacheKey);

        if ($this->revoke) {
            ScopedRole::findByName($this->roleName, $user->guardName())
                ->revokePermissionTo($this->permission);
        }

        $keyPresentAfterAction = $cacheStore->has($registrar->cacheKey);
        $allowedAfter = $user->can($this->permission);
        $permissionsAfter = $user->getAllPermissions()->pluck('name')->all();

        self::$previousUser = $user;
        self::$previousPermission = $this->permission;

        $written = file_put_contents('/work/'.$this->run.'.jsonl', json_encode([
            'type' => 'job',
            'pid' => getmypid(),
            'sequence' => $this->sequence,
            'tenant' => $tenantKey,
            'database' => DB::selectOne('SELECT current_database() AS name')->name,
            'key' => $registrar->cacheKey,
            'prior_grant' => $priorGrant,
            'allowed_before' => $allowedBefore,
            'allowed_after' => $allowedAfter,
            'permissions_before' => $permissionsBefore,
            'permissions_after' => $permissionsAfter,
            'key_warm_before' => $warmBefore,
            'key_present_after_action' => $keyPresentAfterAction,
        ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

        if ($written === false) {
            throw new RuntimeException('Could not record the permission worker observation.');
        }
    }
}
```

Create `plugins/islamdev/core/tests/Helpers/permission-worker.php` with these complete contents.

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__).'/bootstrap.php';

$run = $argv[1] ?? '';
$connections = explode(',', $argv[2] ?? '');

if (
    preg_match('/\Apermission56_[a-f0-9]{12}\z/', $run) !== 1
    || count($connections) > 10
    || array_diff($connections, ['central', 'tenant']) !== []
) {
    throw new RuntimeException('Invalid permission worker arguments.');
}

$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

config(['permission.cache.store' => 'redis', 'permission.cache.key' => $run]);
$registrar = $app->make(ScopedPermissionRegistrar::class);
$registrar->initializeCache();

Event::listen(JobAttempted::class, static function (JobAttempted $event) use ($run, $registrar): void {
    $written = file_put_contents('/work/'.$run.'.jsonl', json_encode([
        'type' => 'attempt',
        'pid' => getmypid(),
        'connection' => $event->connectionName,
        'central' => ! tenancy()->initialized && tenancy()->tenant === null && DB::getDefaultConnection() === 'central',
        'key' => $registrar->cacheKey,
        'exception' => $event->exception?->getMessage(),
    ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

    if ($written === false) {
        throw new RuntimeException('Could not record the permission worker teardown.');
    }
});

foreach ($connections as $connection) {
    $input = new ArrayInput([
        'command' => 'queue:work',
        'connection' => $connection,
        '--queue' => $run,
        '--once' => true,
        '--sleep' => 0,
        '--tries' => 1,
        '--no-interaction' => true,
    ]);

    $status = $kernel->handle($input);
    $kernel->terminate($input, $status);

    if ($status !== 0) {
        exit($status);
    }
}
```

## Add the regression tests

Replace `plugins/islamdev/core/tests/Feature/Security/Permissions/ScopedPermissionStateTest.php` with these complete contents.

```php
<?php

use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\PermissionStateProbeJob;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Symfony\Component\Process\Process;

function step56PermissionFixture(TenantFixtures $fixtures, Closure $test): void
{
    $run = 'permission56_'.bin2hex(random_bytes(6));
    $roleName = $run.'-role';
    $grants = [
        'central' => $run.'.central',
        'primary' => $run.'.primary',
        'secondary' => $run.'.secondary',
    ];
    $tenants = [];
    foreach (['primary', 'secondary'] as $server) {
        $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
        $tenant = Tenant::query()->findOrFail($result->tenantId);
        $fixtures->remember($tenant);
        expect($result->created)->toBeTrue();
        expect($tenant->serverId())->toBe($server);
        $tenants[$server] = $tenant;
    }

    $registrar = app(ScopedPermissionRegistrar::class);
    $originalCache = ['permission.cache.store' => config('permission.cache.store'), 'permission.cache.key' => config('permission.cache.key')];
    config(['permission.cache.store' => 'redis', 'permission.cache.key' => $run]);
    $registrar->initializeCache();
    $repository = $registrar->getCacheRepository();
    $centralUser = null;
    $centralRole = null;
    $keys = ['central' => $registrar->cacheKey];

    try {
        expect($registrar->getCacheStore())->toBeInstanceOf(RedisStore::class);
        $centralUser = User::factory()->create();
        $centralRole = ScopedRole::create(['name' => $roleName, 'guard_name' => 'web']);

        foreach (['central' => null, ...$tenants] as $scope => $tenant) {
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }

            try {
                $keys[$scope] = $registrar->cacheKey;
                $guard = $scope === 'central' ? 'web' : 'tenant';
                $user = $scope === 'central'
                    ? $centralUser
                    : User::factory()->create(['id' => $centralUser->id, 'email' => $centralUser->email]);
                $role = $centralRole;
                if ($tenant !== null) {
                    $role = new ScopedRole(['name' => $roleName, 'guard_name' => $guard]);
                    $role->setAttribute('id', $centralRole->id);
                    $role->save();
                }

                foreach ($grants as $permission) {
                    ScopedPermission::create(['name' => $permission, 'guard_name' => $guard]);
                }
                $role->givePermissionTo($grants[$scope]);
                $user->assignRole($role);
                expect($user->can($grants[$scope]))->toBeTrue();
            } finally {
                tenancy()->end();
            }
        }

        expect(array_unique($keys))->toHaveCount(3);
        foreach ($keys as $key) {
            expect($repository->has($key))->toBeTrue();
        }

        $test($run, $centralUser, $roleName, $tenants, $grants, $keys);
    } finally {
        try {
            tenancy()->end();
            $centralUser?->delete();
            $centralRole?->delete();
            ScopedPermission::query()->whereIn('name', array_values($grants))->get()
                ->each(fn (ScopedPermission $permission): ?bool => $permission->delete());
        } finally {
            foreach ($keys as $key) {
                $repository->forget($key);
            }
            config($originalCache);
            $registrar->initializeCache();
        }
    }
}

it('isolates warmed grants and refreshes retained models after a local role change', function (): void {
    step56PermissionFixture($this->tenantFixtures, function (string $run, User $centralUser, string $roleName, array $tenants, array $grants, array $keys): void {
        $registrar = app(ScopedPermissionRegistrar::class);
        $repository = $registrar->getCacheRepository();
        $centralValue = $repository->get($keys['central']);
        $secondaryValue = $repository->get($keys['secondary']);

        expect($centralUser->can($grants['central']))->toBeTrue();
        tenancy()->initialize($tenants['primary']);
        $primaryUser = User::query()->findOrFail($centralUser->id);
        $primaryRole = ScopedRole::findByName($roleName, 'tenant');
        expect($primaryUser->getAllPermissions()->pluck('name')->all())->toBe([$grants['primary']]);
        expect($primaryRole->hasPermissionTo($grants['primary']))->toBeTrue();
        expect($centralUser->can($grants['central']))->toBeFalse();

        tenancy()->initialize($tenants['secondary']);
        $secondaryUser = User::query()->findOrFail($centralUser->id);
        expect($secondaryUser->can($grants['secondary']))->toBeTrue();
        expect($secondaryUser->can($grants['primary']))->toBeFalse();
        expect($primaryUser->can($grants['primary']))->toBeFalse();
        expect(fn () => $primaryRole->getConnection())->toThrow(LogicException::class);

        tenancy()->initialize($tenants['primary']);
        expect($primaryUser->can($grants['primary']))->toBeTrue();
        ScopedRole::findByName($roleName, 'tenant')->revokePermissionTo($grants['primary']);

        expect($repository->has($keys['primary']))->toBeFalse();
        expect($repository->get($keys['central']))->toBe($centralValue);
        expect($repository->get($keys['secondary']))->toBe($secondaryValue);
        expect($primaryUser->can($grants['primary']))->toBeFalse();
        expect($primaryUser->getAllPermissions())->toBeEmpty();
        expect($primaryRole->hasPermissionTo($grants['primary']))->toBeFalse();

        tenancy()->end();
        expect($registrar->cacheKey)->toBe($keys['central']);
        expect($centralUser->can($grants['central']))->toBeTrue();
        tenancy()->initialize($tenants['secondary']);
        expect($secondaryUser->can($grants['secondary']))->toBeTrue();
    });
});

it('keeps grants local in one Redis worker across tenant switches and revocation', function (): void {
    step56PermissionFixture($this->tenantFixtures, function (string $run, User $centralUser, string $roleName, array $tenants, array $grants, array $keys): void {
        $journal = '/work/'.$run.'.jsonl';
        $scopes = ['central', 'primary', 'secondary', 'primary', 'central', 'secondary', 'primary'];
        $connections = array_map(fn (string $scope): string => $scope === 'central' ? 'central' : 'tenant', $scopes);
        $queue = Queue::connection('central');
        $repository = app(ScopedPermissionRegistrar::class)->getCacheRepository();
        $unaffectedValues = [
            'central' => $repository->get($keys['central']),
            'secondary' => $repository->get($keys['secondary']),
        ];

        try {
            foreach ($scopes as $index => $scope) {
                if (isset($tenants[$scope])) {
                    tenancy()->initialize($tenants[$scope]);
                }

                try {
                    $job = new PermissionStateProbeJob(
                        $run,
                        $index + 1,
                        $centralUser->id,
                        $roleName,
                        $grants[$scope],
                        revoke: $index === 3,
                    );
                    Queue::connection($connections[$index])->push($job, '', $run);
                } finally {
                    tenancy()->end();
                }
            }

            $worker = new Process([
                PHP_BINARY,
                base_path('plugins/islamdev/core/tests/Helpers/permission-worker.php'),
                $run,
                implode(',', $connections),
            ], base_path(), timeout: 60);
            $worker->mustRun();

            $this->assertFileExists($journal);
            $rows = array_map(
                fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
                file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
            );
            $jobs = array_values(array_filter($rows, fn (array $row): bool => $row['type'] === 'job'));
            $attempts = array_values(array_filter($rows, fn (array $row): bool => $row['type'] === 'attempt'));
            $expectedGrants = array_map(fn (string $scope): array => [$grants[$scope]], $scopes);
            $beforeGrants = $expectedGrants;
            $beforeGrants[6] = [];
            $afterGrants = $beforeGrants;
            $afterGrants[3] = [];

            expect(array_unique(array_column($rows, 'pid')))->toHaveCount(1);
            expect(array_column($jobs, 'sequence'))->toBe(range(1, 7));
            expect(array_column($jobs, 'tenant'))->toBe(array_map(fn (string $scope): ?string => $tenants[$scope]->id ?? null, $scopes));
            expect(array_column($jobs, 'database'))->toBe(array_map(
                fn (string $scope): string => $tenants[$scope]->tenancy_db_name ?? config('database.connections.central.database'),
                $scopes,
            ));
            expect(array_column($jobs, 'key'))->toBe(array_map(fn (string $scope): string => $keys[$scope], $scopes));
            expect(array_column($jobs, 'prior_grant'))->toBe([null, false, false, false, false, false, false]);
            expect(array_column($jobs, 'permissions_before'))->toBe($beforeGrants);
            expect(array_column($jobs, 'permissions_after'))->toBe($afterGrants);
            expect(array_column($jobs, 'allowed_before'))->toBe([true, true, true, true, true, true, false]);
            expect(array_column($jobs, 'allowed_after'))->toBe([true, true, true, false, true, true, false]);
            expect(array_column($jobs, 'key_warm_before'))->toBe(array_fill(0, 7, true));
            expect(array_column($jobs, 'key_present_after_action'))->toBe([true, true, true, false, true, true, true]);

            expect(array_column($attempts, 'connection'))->toBe($connections);
            expect(array_column($attempts, 'central'))->toBe(array_fill(0, 7, true));
            expect(array_column($attempts, 'key'))->toBe(array_fill(0, 7, $keys['central']));
            expect(array_column($attempts, 'exception'))->toBe(array_fill(0, 7, null));
            foreach ($unaffectedValues as $scope => $value) {
                expect($repository->get($keys[$scope]))->toBe($value);
            }
            expect($queue->size($run))->toBe(0);
            expect(DB::connection('central')->table('failed_jobs')->where('queue', $run)->exists())->toBeFalse();
        } finally {
            try {
                $queue->clear($run);
                DB::connection('central')->table('failed_jobs')->where('queue', $run)->delete();
            } finally {
                if (is_file($journal)) {
                    unlink($journal);
                }
            }
        }
    });
});
```

## Maintain the codebase map

Add these three top-level entries to `CODEBASE_MAP.json` with full repository-relative paths.

- `plugins/islamdev/core/tests/Helpers/PermissionStateProbeJob.php` records permission decisions and cache state in the reused worker. Index its class, namespace, `Queueable` trait, `ShouldQueue` contract, two retained-model properties, promoted constructor parameters, and `handle(ScopedPermissionRegistrar $registrar): void`.
- `plugins/islamdev/core/tests/Helpers/permission-worker.php` boots a guarded subprocess and runs one worker through the supplied connection sequence. Record its responsibility.
- `plugins/islamdev/core/tests/Feature/Security/Permissions/ScopedPermissionStateTest.php` verifies warm permission scope switches, local invalidation, and Redis worker reuse. Index `step56PermissionFixture(TenantFixtures $fixtures, Closure $test): void`.

Run these checks after saving the files and map entries.

```bash
php -l plugins/islamdev/core/tests/Helpers/PermissionStateProbeJob.php
php -l plugins/islamdev/core/tests/Helpers/permission-worker.php
php -l plugins/islamdev/core/tests/Feature/Security/Permissions/ScopedPermissionStateTest.php
vendor/bin/pint --dirty --format agent
python3 - <<'PYINDEX'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for key, value in pairs:
        assert key not in result, key
        result[key] = value
    return result

entries = json.loads(Path('CODEBASE_MAP.json').read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for key, value in entries.items():
    path = PurePosixPath(key)
    assert not path.is_absolute() and '..' not in path.parts and str(path) == key, key
    assert Path(key).is_file() and isinstance(value, dict), key
print('Codebase map passed')
PYINDEX
git diff --check
```

## Run the database checks

If the testing image is missing, run `docker compose -f docker-compose.testing.yaml build app`. Run this verification block in Bash from the repository root. The worker helper runs only inside the guarded test stack.

```bash
(
    set -euo pipefail
    step56_project="crownfalcon-step56-$(date +%s)-$$"
    compose() { docker compose -p "${step56_project:?}" -f docker-compose.testing.yaml "$@"; }
    cleanup() {
        result=$?
        trap - EXIT
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$step56_project"

    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security/Permissions/ScopedPermissionStateTest.php
    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security \
        plugins/islamdev/core/tests/Feature/Tenancy/Queues
    compose run --rm tests php artisan test --compact --fail-on-skipped
)
```

Expect two dedicated cases to pass, followed by the related and full serial suites with zero skips. If interrupted before cleanup, run `down --volumes --remove-orphans` with the printed project name and `docker-compose.testing.yaml`. Submit the test and map diff, verification counts, and cleanup result before advancing.
