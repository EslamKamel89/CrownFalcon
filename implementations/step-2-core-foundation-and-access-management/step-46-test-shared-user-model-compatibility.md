# Step 46 — Test shared User model compatibility

[Approved Step 46](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-46--test-shared-user-model-compatibility)

Start from the accepted Step 45 implementation. Core Security owns the shared `User` model, and the central Spatie pivots still use the historical `App\Models\User` discriminator. This step adds one Pest feature file under the existing Core test suite. It uses the guarded Compose environment and existing central migrations. Tenant user records and factories are covered in Step 48 after the tenant schema exists.

## 1. Add the permanent compatibility tests

**Create `plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php` with the complete contents below.** Create its parent directories if needed.

```php
<?php

use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Illuminate\Contracts\Database\ModelIdentifier;
use Illuminate\Queue\SerializesAndRestoresModelIdentifiers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

it('authenticates a factory-created central account as the Core user', function (): void {
    $central = DB::connection('central');
    $central->beginTransaction();

    try {
        $guard = Auth::guard(Filament::getPanel('admin')->getAuthGuard());
        $created = User::factory()->create(['password' => 'step46-test-password']);

        $authenticated = $guard->once([
            'email' => $created->email,
            'password' => 'step46-test-password',
        ]);

        expect($authenticated)->toBeTrue();
        expect($guard->getProvider()->getModel())->toBe(User::class);
        expect($guard->user()::class)->toBe(User::class);
        expect($guard->id())->toBe($created->getKey());
    } finally {
        $central->rollBack();
    }
});

it('builds a Core user from the direct factory and preserves the unverified state', function (): void {
    $user = UserFactory::new()->unverified()->make();

    expect($user::class)->toBe(User::class);
    expect($user->email_verified_at)->toBeNull();
});

it('resolves the current default connection for a new user query', function (): void {
    $original = DB::getDefaultConnection();

    try {
        DB::setDefaultConnection('pgsql');

        expect(User::query()->getConnection()->getName())->toBe('pgsql');
    } finally {
        DB::setDefaultConnection($original);
    }
});

it('honors independent role and direct permissions from historical central pivots', function (): void {
    $central = DB::connection('central');
    $originalCacheStore = config('permission.cache.store');
    $registrar = app(PermissionRegistrar::class);
    $central->beginTransaction();

    try {
        config(['permission.cache.store' => 'array']);
        $registrar->initializeCache();

        $assigned = User::factory()->create();
        $unassigned = User::factory()->create();
        $role = Role::create(['name' => 'step46-legacy-role', 'guard_name' => 'web']);
        $inherited = Permission::create(['name' => 'step46-inherited', 'guard_name' => 'web']);
        $direct = Permission::create(['name' => 'step46-direct', 'guard_name' => 'web']);
        $role->givePermissionTo($inherited);

        $central->table('model_has_roles')->insert([
            'role_id' => $role->getKey(),
            'model_type' => 'App\Models\User',
            'model_id' => $assigned->getKey(),
        ]);
        $central->table('model_has_permissions')->insert([
            'permission_id' => $direct->getKey(),
            'model_type' => 'App\Models\User',
            'model_id' => $assigned->getKey(),
        ]);

        $user = User::query()->findOrFail($assigned->getKey());

        expect($user->hasRole($role))->toBeTrue();
        expect($user->can($inherited->name))->toBeTrue();
        expect($user->hasDirectPermission($inherited))->toBeFalse();
        expect($user->can($direct->name))->toBeTrue();
        expect($user->hasDirectPermission($direct))->toBeTrue();
        expect($unassigned->canAny([$inherited->name, $direct->name]))->toBeFalse();
    } finally {
        try {
            $central->rollBack();
        } finally {
            config(['permission.cache.store' => $originalCacheStore]);
            $registrar->initializeCache();
        }
    }
});

it('restores a PHP object serialized under the historical user class', function (): void {
    $user = unserialize('O:15:"App\Models\User":0:{}', [
        'allowed_classes' => ['App\Models\User'],
    ]);

    expect($user::class)->toBe(User::class);
});

it('restores a legacy queue user identifier on its recorded central connection', function (): void {
    $central = DB::connection('central');
    $central->beginTransaction();

    try {
        $created = User::factory()->create();
        $identifier = new ModelIdentifier('App\Models\User', $created->getKey(), [], 'central');
        $restorer = new class
        {
            use SerializesAndRestoresModelIdentifiers;
        };

        $user = $restorer->restoreModel(unserialize(serialize($identifier)));

        expect($user::class)->toBe(User::class);
        expect($user->is($created))->toBeTrue();
        expect($user->getConnectionName())->toBe('central');
    } finally {
        $central->rollBack();
    }
});
```

The auth test uses the configured platform panel guard and exercises the real Eloquent credential lookup. The existing session suite covers login cookies and logout. The connection test reads the connection name from a fresh query builder without executing SQL. The permission test inserts both pivot rows with the fixed historical string so a change to the model's morph identity cannot change the fixture. The two grants use separate permissions, and an unassigned account checks that the grants stay scoped to their owner.

## 2. Update the codebase map

Add this top-level entry to `CODEBASE_MAP.json`, keeping the other entries intact. The Pest file declares no named functions or classes of its own.

```json
{
  "plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php": {
    "summary": "Tests shared Core User authentication and factory binding, active default connection resolution, historical authorization pivots, and legacy PHP object and queue model restoration."
  }
}
```

From the repository root, format the new file and validate the map.

```bash
vendor/bin/pint --format agent plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php
php -l plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php
python3 - <<'PY'
import json
from pathlib import Path, PurePosixPath

def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise SystemExit(f'Duplicate JSON key: {key}')
        result[key] = value
    return result

index = json.loads(Path('CODEBASE_MAP.json').read_text(), object_pairs_hook=unique_object)
new_path = 'plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php'
if not isinstance(index, dict) or new_path not in index:
    raise SystemExit(f'Missing map entry: {new_path}')
for name, metadata in index.items():
    path = PurePosixPath(name)
    if (path.is_absolute() or path.as_posix() != name or '\\' in name
            or '..' in path.parts or not isinstance(metadata, dict)):
        raise SystemExit(f'Invalid map entry: {name}')
    cursor = Path('.')
    for part in path.parts:
        if not cursor.is_dir() or part not in {entry.name for entry in cursor.iterdir()}:
            raise SystemExit(f'Missing path or incorrect casing: {name}')
        cursor /= part
    if not cursor.is_file():
        raise SystemExit(f'Missing file: {name}')
print('PASS: codebase map')
PY
git diff --check
```

## 3. Run focused and full verification

Use the existing testing image. If it is missing, run `docker compose -f docker-compose.testing.yaml build app` first. From the repository root, run the new tests with the default auth model, then run the central authentication case again in a fresh runner with the historical override. The related regression command also exercises the central HTTP session flow, central migration history, and frozen queue payloads.

```bash
(
    set -euo pipefail
    project="crownfalcon-step46-$(date +%s)-$$"
    compose() {
        docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
    }
    cleanup() {
        result=$?
        trap - EXIT
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$project"

    test_path=plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php
    compose run --rm tests env -u AUTH_MODEL php artisan test --compact --fail-on-skipped "$test_path"
    compose run --rm -e 'AUTH_MODEL=App\Models\User' tests php artisan test \
        --compact --fail-on-skipped "$test_path" --filter='authenticates a factory-created central account'
    compose run --rm tests env -u AUTH_MODEL php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Tenancy/Isolation/SessionIsolationTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueuedJobCompatibilityTest.php
)
```

Expect six focused tests and one override test to pass, followed by passing related tests, with zero skips. Each focused database case rolls back its records. Compose removes the disposable project on exit. If interrupted before cleanup, use the exact project name printed by the run with `docker compose -p PROJECT -f docker-compose.testing.yaml down --volumes --remove-orphans`.

After the focused checks pass, run the full serial regression and lifecycle checks.

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

Share the test and map diff, all test totals and skip counts, and the lifecycle and cleanup results. If legacy authorization fails, inspect the exact discriminator in both inserted rows and the Core model's morph identity. If the override check fails, inspect the resolved provider class and the container's `AUTH_MODEL`. Close the Steps 45–46 pair only after review and passing verification.
