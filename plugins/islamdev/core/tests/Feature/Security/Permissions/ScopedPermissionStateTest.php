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
