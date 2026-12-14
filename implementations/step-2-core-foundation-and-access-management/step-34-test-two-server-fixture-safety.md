# Step 34 — Test two-server fixture safety

[Approved milestone](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-34--test-two-server-fixture-safety)

Prerequisite: Step 33 is applied and accepted. Run from the repository root with the existing isolated Compose stack, installed Composer dependencies, and the normal local `.env`. The test suite uses the existing Core discovery and guarded test bootstrap.

## Create `plugins/islamdev/core/tests/Feature/Tenancy/Platform/TwoServerFixtureSafetyTest.php`

Save the complete file below. The test seeds its own short-lived catalog resources through administrator sessions and uses the real `TenantFixtures` cleanup. It inserts the fixture registry row directly because selected-server provisioning is scheduled for Step 35. The random fixture names and per-statement ownership tracking allow cleanup after partial setup.

```php
<?php

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\TenantFixtures;

function fixture34Administrator(string $server): PDO
{
    [$host, $port, $username, $password] = match ($server) {
        'primary' => ['postgres', '5432', 'postgres', getenv('POSTGRES_PASSWORD')],
        'secondary' => [
            getenv('TEST_SECONDARY_DB_HOST'),
            getenv('TEST_SECONDARY_DB_PORT'),
            getenv('TEST_SECONDARY_DB_USERNAME'),
            getenv('TEST_SECONDARY_DB_PASSWORD'),
        ],
        default => throw new RuntimeException("Unknown fixture server: {$server}."),
    };

    try {
        return new PDO(
            "pgsql:host={$host};port={$port};dbname=postgres;sslmode=disable;connect_timeout=3",
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    } catch (PDOException) {
        throw new RuntimeException("Required PostgreSQL fixture server is unavailable: {$server}.");
    }
}

/** @return array{int, int} */
function fixture34CatalogCounts(PDO $admin, string $database, string $role): array
{
    $query = $admin->prepare(
        'SELECT (SELECT count(*) FROM pg_database WHERE datname = ?) AS databases,
                (SELECT count(*) FROM pg_roles WHERE rolname = ?) AS roles',
    );
    $query->execute([$database, $role]);
    $counts = $query->fetch(PDO::FETCH_ASSOC);

    return [(int) $counts['databases'], (int) $counts['roles']];
}

it('requires two independent PostgreSQL fixture servers', function () {
    $primary = fixture34Administrator('primary');
    $secondary = fixture34Administrator('secondary');

    $primaryId = $primary->query('SELECT system_identifier::text FROM pg_control_system()')->fetchColumn();
    $secondaryId = $secondary->query('SELECT system_identifier::text FROM pg_control_system()')->fetchColumn();

    expect($primaryId)->toMatch('/\A[0-9]+\z/');
    expect($secondaryId)->toMatch('/\A[0-9]+\z/')->not->toBe($primaryId);
    expect($primary->query('SELECT current_user')->fetchColumn())->toBe('postgres');
    expect($secondary->query('SELECT current_user')->fetchColumn())->toBe('crownfalcon_test_secondary_admin');
    expect(fixture34CatalogCounts($primary, 'crownfalcon_test', 'crownfalcon_test_app'))->toBe([1, 1]);
    expect(fixture34CatalogCounts($secondary, 'crownfalcon_test', 'crownfalcon_test_app'))->toBe([0, 0]);
});

it('cleans only registered resources on the assigned fixture server', function (string $assignedServer) {
    $admins = [
        'primary' => fixture34Administrator('primary'),
        'secondary' => fixture34Administrator('secondary'),
    ];
    $otherServer = $assignedServer === 'primary' ? 'secondary' : 'primary';
    $id = bin2hex(random_bytes(16));
    $database = 'cf_t_'.$id;
    $role = 'cf_u_'.$id;
    $domain = 'fixture34-'.$id;
    $controlSuffix = bin2hex(random_bytes(16));
    $controlDatabase = 'cf_t_'.$controlSuffix;
    $controlRole = 'cf_u_'.$controlSuffix;
    $central = DB::connection('central');
    $fixtures = new TenantFixtures;
    $registryInserted = false;
    $ownedDatabases = [];
    $ownedRoles = [];

    try {
        foreach ([
            [$assignedServer, $database, $role],
            [$otherServer, $database, $role],
            [$assignedServer, $controlDatabase, $controlRole],
        ] as [$server, $databaseName, $roleName]) {
            $admin = $admins[$server];
            $admin->exec('CREATE ROLE "'.$roleName.'" NOLOGIN');
            $ownedRoles[] = [$admin, $roleName];
            $admin->exec('CREATE DATABASE "'.$databaseName.'" OWNER "'.$roleName.'"');
            $ownedDatabases[] = [$admin, $databaseName];
            expect(fixture34CatalogCounts($admin, $databaseName, $roleName))->toBe([1, 1]);
        }

        $central->table('tenants')->insert([
            'id' => $id,
            'server_id' => $assignedServer,
            'tenancy_db_name' => $database,
            'tenancy_db_username' => $role,
        ]);
        $registryInserted = true;
        $central->table('domains')->insert(['domain' => $domain, 'tenant_id' => $id]);

        $fixtures->remember(Tenant::query()->findOrFail($id));
        $fixtures->cleanup();

        expect(fixture34CatalogCounts($admins[$assignedServer], $database, $role))->toBe([0, 0]);
        expect(fixture34CatalogCounts($admins[$otherServer], $database, $role))->toBe([1, 1]);
        expect(fixture34CatalogCounts($admins[$assignedServer], $controlDatabase, $controlRole))->toBe([1, 1]);
        expect($central->table('tenants')->where('id', $id)->exists())->toBeFalse();
        expect($central->table('domains')->where('tenant_id', $id)->exists())->toBeFalse();
    } finally {
        foreach ($ownedDatabases as [$admin, $databaseName]) {
            $admin->exec('DROP DATABASE IF EXISTS "'.$databaseName.'" WITH (FORCE)');
        }
        foreach ($ownedRoles as [$admin, $roleName]) {
            $admin->exec('DROP ROLE IF EXISTS "'.$roleName.'"');
        }
        if ($registryInserted) {
            $central->table('tenants')->where('id', $id)->delete();
        }
    }
})->with(['primary', 'secondary']);
```

## Maintain `CODEBASE_MAP.json`

Add one entry keyed by the exact new file path. Record that it verifies independent PostgreSQL clusters, required readiness, and assignment-scoped database, role, and central registry cleanup. Where the map records file functions, include `fixture34Administrator(string $server): PDO` and `fixture34CatalogCounts(PDO $admin, string $database, string $role): array`. Keep the other entries intact.

From the repository root, validate the map and format the new PHP file.

```bash
python3 - <<'PY'
import json
from pathlib import Path, PurePosixPath

def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f"Duplicate key: {key}")
        result[key] = value
    return result

index = json.loads(Path("CODEBASE_MAP.json").read_text(), object_pairs_hook=unique_object)
assert isinstance(index, dict)
assert "plugins/islamdev/core/tests/Feature/Tenancy/Platform/TwoServerFixtureSafetyTest.php" in index
for key, value in index.items():
    path = PurePosixPath(key)
    assert not path.is_absolute() and ".." not in path.parts and chr(92) not in key, key
    assert path.as_posix() == key and Path(key).is_file() and isinstance(value, dict), key
PY
vendor/bin/pint plugins/islamdev/core/tests/Feature/Tenancy/Platform/TwoServerFixtureSafetyTest.php --format agent
vendor/bin/pint --dirty --format agent
php -l plugins/islamdev/core/tests/Feature/Tenancy/Platform/TwoServerFixtureSafetyTest.php
git diff --check
```

## Verify against a disposable stack

Run the block below from the repository root. It creates an isolated Compose project and uses the already-built Step 33 test image. If that image is missing, first run `docker compose -f docker-compose.testing.yaml build app`. Compose startup runs the existing central migration setup. The negative check deliberately stops the secondary and executes Pest inside the already-running app so Compose does not restart the stopped dependency. The trap removes only this disposable project's containers, volumes and network.

```bash
bash <<'BASH'
set -euo pipefail
project="crownfalcon-step34-$(date +%s)-$$"
test_file=plugins/islamdev/core/tests/Feature/Tenancy/Platform/TwoServerFixtureSafetyTest.php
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
printf 'Disposable project %s\n' "$project"
compose config --quiet
compose up -d --wait --wait-timeout 240
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped "$test_file" < /dev/null

for service in postgres postgres-secondary; do
    container="$(compose ps -q "$service")"
    test -n "$container"
    mount="$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/var/lib/postgresql"}}{{println .Name}}{{end}}{{end}}' "$container")"
    expected_volume=postgres_data
    if [[ "$service" == postgres-secondary ]]; then
        expected_volume=postgres_secondary_data
    fi
    test "$mount" = "${project}_${expected_volume}"
    printf '%s uses %s\n' "$service" "$mount"
done

compose stop postgres-secondary
if output="$(compose exec -T --user www-data app vendor/bin/pest --compact --fail-on-skipped \
    "$test_file" --filter='requires two independent PostgreSQL fixture servers' < /dev/null 2>&1)"; then
    printf '%s\nExpected Pest to fail when the secondary is stopped.\n' "$output" >&2
    exit 1
fi
printf '%s\n' "$output"
grep -Fq 'Required PostgreSQL fixture server is unavailable: secondary.' <<< "$output"
grep -Eq '1 failed' <<< "$(sed -E $'s/\x1b\\[[0-9;]*m//g' <<< "$output")"
compose up -d --wait --wait-timeout 120 postgres-secondary
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning < /dev/null

compose down --volumes --remove-orphans
test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$project")"
test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$project")"
test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$project")"
BASH
```

Expect three focused cases to pass with both servers ready. The deliberate outage must produce one failing test with the secondary-specific message. After restart, the combined provisioning and platform suite must pass without skips. The project label queries must return no resources.

Run the final regression and lifecycle check using its independently disposable project.

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

Expect the full serial regression to pass without skips and the lifecycle script to print its final PASS. If it fails and retains volumes, diagnose using the printed project name and use the exact cleanup command the script prints. Start a fresh project after changing test source so the app copies the corrected files.

For review, provide the new test and map diff, focused and combined totals, both inspected volume names, the deliberate outage failure and successful restart, the full regression result, and cleanup evidence. Step 35 follows acceptance of the Step 34 tests.
