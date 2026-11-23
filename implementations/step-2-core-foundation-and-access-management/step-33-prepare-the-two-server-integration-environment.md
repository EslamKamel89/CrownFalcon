# Step 33 — Prepare the two-server integration environment

[Approved milestone](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-33--prepare-the-two-server-integration-environment)

Prerequisite: Step 32 is accepted. Run from the repository root with Docker Compose, the existing test image or its build prerequisites, installed Composer dependencies, and the normal local `.env`. Only disposable testing projects are used below.

The existing `postgres` service retains the central database and its current volume. The new `postgres-secondary` service initializes an independent cluster with its own administrator and storage. The existing PHP service template provides the secondary endpoint to the app, workers, and runner. Both PostgreSQL services stay on the internal application network without published ports.

Apply the following three replacements before starting the stack. Test startup requires the secondary service and the new guarded environment values. Production tenant server configuration, restricted credentials, provisioning, and runtime routing stay at the Step 32 baseline. Step 34 supplies dedicated fixture-safety tests.

## Replace `docker-compose.testing.yaml`

```yaml
name: crownfalcon-tests

x-php: &php
  image: crownfalcon-php:testing
  build:
    context: ./docker/php
    dockerfile: Dockerfile
  working_dir: /var/www/html
  env_file: [.env]
  environment:
    APP_ENV: testing
    TEST_STACK: crownfalcon-tests
    DB_HOST: postgres
    DB_PORT: "5432"
    DB_DATABASE: crownfalcon_test
    DB_USERNAME: crownfalcon_test_app
    DB_PASSWORD: test-app-password
    POSTGRES_PASSWORD: test-admin-password
    TEST_SECONDARY_DB_HOST: postgres-secondary
    TEST_SECONDARY_DB_PORT: "5432"
    TEST_SECONDARY_DB_USERNAME: crownfalcon_test_secondary_admin
    TEST_SECONDARY_DB_PASSWORD: test-secondary-admin-password
    DB_URL: ""
    DB_SSLMODE: disable
    REDIS_HOST: redis
    REDIS_PORT: "6379"
    REDIS_PASSWORD: "null"
    MAIL_MAILER: array
    BROADCAST_CONNECTION: "null"
    COMPOSER_HOME: /tmp/composer
  volumes:
    # Containers copy from here; they cannot edit the checkout through this mount.
    - .:/source:ro
    # App, tests, and workers share this writable copy of the project.
    # Their Laravel storage and copied source live here.
    - test_app:/var/www/html
    # Share test markers and worker observation files.
    - test_work:/work
  entrypoint: [bash, /source/docker/php/test-entrypoint.sh]
  networks: [application]

services:
  app:
    <<: *php
    command: [php-fpm]
    depends_on:
      postgres:
        condition: service_healthy
      postgres-secondary:
        condition: service_healthy
      redis:
        condition: service_healthy
    healthcheck:
      test: [CMD, php, -r, "exit(@fsockopen('127.0.0.1', 9000) ? 0 : 1);"]
      interval: 5s
      timeout: 3s
      retries: 30
      start_period: 30s

  postgres:
    image: pgvector/pgvector:0.8.6-pg18-trixie
    environment:
      POSTGRES_USER: postgres
      POSTGRES_DB: postgres
      POSTGRES_PASSWORD: test-admin-password
      PLATFORM_DB_DATABASE: crownfalcon_test
      PLATFORM_DB_USERNAME: crownfalcon_test_app
      PLATFORM_DB_PASSWORD: test-app-password
    volumes:
      - postgres_data:/var/lib/postgresql
      - ./docker/postgres/10-create-platform.sh:/docker-entrypoint-initdb.d/10-create-platform.sh:ro
    healthcheck:
      test: [CMD-SHELL, "pg_isready -h 127.0.0.1 -U postgres -d postgres"]
      interval: 5s
      timeout: 5s
      retries: 20
      start_period: 10s
    networks: [application]

  postgres-secondary:
    image: pgvector/pgvector:0.8.6-pg18-trixie
    environment:
      POSTGRES_USER: crownfalcon_test_secondary_admin
      POSTGRES_DB: postgres
      POSTGRES_PASSWORD: test-secondary-admin-password
    volumes:
      - postgres_secondary_data:/var/lib/postgresql
    healthcheck:
      test:
        - CMD-SHELL
        - 'PGPASSWORD="$$POSTGRES_PASSWORD" psql -X -w -h 127.0.0.1 -U "$$POSTGRES_USER" -d "$$POSTGRES_DB" -v ON_ERROR_STOP=1 -Atc "SELECT 1"'
      interval: 5s
      timeout: 5s
      retries: 20
      start_period: 10s
    networks: [application]

  redis:
    image: redis:7.4.11-alpine
    command: [redis-server, --appendonly, "yes", --appendfsync, everysec]
    volumes:
      - redis_data:/data
    healthcheck:
      test: [CMD, redis-cli, ping]
      interval: 5s
      timeout: 5s
      retries: 20
    networks: [application]

  nginx:
    image: nginx:1.28.0
    volumes:
      - test_app:/var/www/html:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on: [app]
    networks: [application]

  worker-central:
    <<: *php
    entrypoint: [bash, /source/docker/php/test-entrypoint.sh, worker-central]
    pull_policy: never
    init: true
    user: www-data
    command:
      [
        php,
        artisan,
        "queue:work",
        central,
        "--queue=platform",
        "--sleep=1",
        "--tries=3",
        "--backoff=3",
        "--timeout=60",
        "--max-time=3600",
        --no-interaction,
      ]
    depends_on:
      app:
        condition: service_healthy
      redis:
        condition: service_healthy
    restart: unless-stopped
    stop_grace_period: 75s

  worker-tenant:
    <<: *php
    entrypoint: [bash, /source/docker/php/test-entrypoint.sh, worker-tenant]
    pull_policy: never
    init: true
    user: www-data
    command:
      [
        php,
        artisan,
        "queue:work",
        tenant,
        "--queue=tenants",
        "--sleep=1",
        "--tries=3",
        "--backoff=3",
        "--timeout=60",
        "--max-time=3600",
        --no-interaction,
      ]
    depends_on:
      app:
        condition: service_healthy
      redis:
        condition: service_healthy
    restart: unless-stopped
    stop_grace_period: 75s

  tests:
    <<: *php
    profiles: [tests]
    user: www-data
    command: [php, artisan, "test"]
    depends_on:
      app:
        condition: service_healthy
      nginx:
        condition: service_started
      worker-central:
        condition: service_started
      worker-tenant:
        condition: service_started

networks:
  application:
    internal: true

volumes:
  postgres_data:
  postgres_secondary_data:
  redis_data:
  test_app:
  test_work:
```

## Replace `tests/bootstrap.php`

```php
<?php

declare(strict_types=1);

$expected = [
    'APP_ENV' => 'testing',
    'TEST_STACK' => 'crownfalcon-tests',
    'DB_CONNECTION' => 'central',
    'DB_HOST' => 'postgres',
    'DB_PORT' => '5432',
    'DB_DATABASE' => 'crownfalcon_test',
    'DB_USERNAME' => 'crownfalcon_test_app',
    'DB_URL' => '',
    'TEST_SECONDARY_DB_HOST' => 'postgres-secondary',
    'TEST_SECONDARY_DB_PORT' => '5432',
    'TEST_SECONDARY_DB_USERNAME' => 'crownfalcon_test_secondary_admin',
    'TEST_SECONDARY_DB_PASSWORD' => 'test-secondary-admin-password',
    'REDIS_HOST' => 'redis',
];

foreach ($expected as $name => $value) {
    $actualValue = getenv($name);
    if ($actualValue !== $value) {
        throw new RuntimeException("Unsafe test environment: {$name}");
    }
}

if (
    realpath(dirname(__DIR__)) !== '/var/www/html'
    || @file_get_contents('/work/test-environment') !== "crownfalcon-tests\n"
    || is_file(dirname(__DIR__).'/bootstrap/cache/config.php')
    || @file_get_contents(dirname(__DIR__).'/.env') !== ''
    || is_file(dirname(__DIR__).'/.env.testing')
) {
    throw new RuntimeException('Unsafe test workspace. Use the testing Compose file.');
}

require_once dirname(__DIR__).'/vendor/autoload.php';
```

## Replace `plugins/islamdev/core/tests/Helpers/TenantFixtures.php`

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use PDO;
use PDOException;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;

class TenantFixtures
{
    /** @var array<string, array{id: string, server: string, cluster: string, database: string, role: string}> */
    private array $owned = [];

    public function create(?string $label = null): Tenant
    {
        $label ??= 'test-'.bin2hex(random_bytes(6));
        if (Domain::query()->where('domain', $label)->exists()) {
            throw new RuntimeException('Fixture label already exists; refusing to adopt it.');
        }
        $exit = Artisan::call('tenants:create-local', ['subdomain' => $label]);
        $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
        if ($tenant instanceof Tenant) {
            $this->remember($tenant);
        }
        if ($exit !== 0 || ! $tenant instanceof Tenant) {
            throw new RuntimeException('Test tenant creation failed: '.Artisan::output());
        }

        return $tenant;
    }

    public function remember(Tenant $tenant): void
    {
        require base_path('tests/bootstrap.php');

        $id = (string) $tenant->getTenantKey();
        $server = $tenant->getAttribute('server_id');
        $database = $tenant->tenancy_db_name;
        $role = $tenant->tenancy_db_username;

        if (
            ! is_string($database) || ! preg_match('/\Acf_t_[a-f0-9]{32}\z/', $database)
            || ! is_string($role) || ! preg_match('/\Acf_u_[a-f0-9]{32}\z/', $role)
        ) {
            throw new RuntimeException('Refusing to track unexpected fixture identifiers.');
        }

        if (! in_array($server, ['primary', 'secondary'], true)) {
            throw new RuntimeException('Fixture has no supported testing server assignment.');
        }

        $key = $server.':'.$id;
        $resource = [
            'id' => $id,
            'server' => $server,
            'cluster' => $this->clusterId($this->administrator($server)),
            'database' => $database,
            'role' => $role,
        ];

        if (isset($this->owned[$key]) && $this->owned[$key] !== $resource) {
            throw new RuntimeException('Refusing to replace an existing fixture registration.');
        }

        $this->owned[$key] = $resource;
    }

    public function cleanup(): void
    {
        require base_path('tests/bootstrap.php');

        tenancy()->end();
        DB::purge('tenant');
        DB::purge('provisioning_tenant');

        $administrators = [];
        foreach ($this->owned as $key => $resource) {
            $server = $resource['server'];
            $admin = $administrators[$server] ??= $this->administrator($server);
            if ($this->clusterId($admin) !== $resource['cluster']) {
                throw new RuntimeException("Fixture PostgreSQL cluster changed for {$server}.");
            }

            $database = $resource['database'];
            $role = $resource['role'];
            $admin->exec('DROP DATABASE IF EXISTS "'.$database.'" WITH (FORCE)');
            $admin->exec('DROP ROLE IF EXISTS "'.$role.'"');
            DB::connection('central')->table('tenants')
                ->where('id', $resource['id'])
                ->where('server_id', $server)
                ->delete();

            unset($this->owned[$key]);
        }
    }

    private function administrator(string $server): PDO
    {
        [$host, $port, $username, $password] = match ($server) {
            'primary' => ['postgres', '5432', 'postgres', getenv('POSTGRES_PASSWORD')],
            'secondary' => [
                getenv('TEST_SECONDARY_DB_HOST'),
                getenv('TEST_SECONDARY_DB_PORT'),
                getenv('TEST_SECONDARY_DB_USERNAME'),
                getenv('TEST_SECONDARY_DB_PASSWORD'),
            ],
            default => throw new RuntimeException('Unsupported testing PostgreSQL server.'),
        };

        if ($password === false || $password === '') {
            throw new RuntimeException("Fixture PostgreSQL administrator password is missing for {$server}.");
        }

        try {
            return new PDO(
                "pgsql:host={$host};port={$port};dbname=postgres;sslmode=disable;connect_timeout=3",
                $username,
                $password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (PDOException) {
            throw new RuntimeException("Fixture PostgreSQL administrator connection failed for {$server}.");
        }
    }

    private function clusterId(PDO $admin): string
    {
        $identity = $admin->query('SELECT system_identifier::text FROM pg_control_system()')->fetchColumn();

        if (! is_string($identity) || ! preg_match('/\A[0-9]+\z/', $identity)) {
            throw new RuntimeException('Could not identify the fixture PostgreSQL cluster.');
        }

        return $identity;
    }
}
```

The fixture registry binds each registered tenant to its explicit test server and PostgreSQL system identifier. Register only resources owned by the calling fixture, including the existing pre-provisioning reservations. Cleanup opens a dedicated administrator session on that server, checks the cluster identity before DDL, and deletes the central row only for the same assignment. The existing foreign key cascades to the tenant's domains. An unreachable or replaced cluster leaves the registration available for diagnosis or retry. Stop and investigate a changed identity before any manual cleanup.

## Maintain the codebase map

Update the existing summaries for `docker-compose.testing.yaml` (independent PostgreSQL services and storage), `tests/bootstrap.php` (also validates the secondary test endpoint and administrator settings), and `plugins/islamdev/core/tests/Helpers/TenantFixtures.php` (server-scoped ownership, cluster identity verification, and central cleanup). Extend the fixture entry with the existing public `create(?string $label = null): Tenant`, `remember(Tenant $tenant): void`, and `cleanup(): void` signatures, the private `administrator(string $server): PDO` and `clusterId(PDO $admin): string` signatures, and the private `$owned` array. Match the map’s existing metadata conventions. Keep credentials out of the map.

After editing, validate unique keys, repository-relative file paths, existing file references, and object-valued metadata from the repository root:

```bash
python3 - <<'PY'
import json
from pathlib import Path, PurePosixPath

def unique_object(items):
    result = {}
    for key, value in items:
        if key in result:
            raise ValueError(f"Duplicate key: {key}")
        result[key] = value
    return result

index = json.loads(Path("CODEBASE_MAP.json").read_text(), object_pairs_hook=unique_object)
assert isinstance(index, dict)
for key, value in index.items():
    path = PurePosixPath(key)
    assert not path.is_absolute() and ".." not in path.parts and "\\" not in key, key
    assert path.as_posix() == key and Path(key).is_file(), key
    assert isinstance(value, dict), key
PY
php -l tests/bootstrap.php
php -l plugins/islamdev/core/tests/Helpers/TenantFixtures.php
vendor/bin/pint --dirty --format agent
git diff --check
```

Review the dirty files after Pint so that unrelated edits are preserved.

## Verify in a disposable project

Open a dedicated Bash session in the repository root with `bash`. Run these commands before replacing `playground.php`. The exit trap restores the exact original and deletes containers, networks, and volumes belonging to this project. If interrupted, exit the dedicated shell to run the trap.

```bash
set -euo pipefail
step33_project="crownfalcon-step33-$(date +%s)-$$"
step33_backup="$(mktemp -d)"
if [[ -f playground.php ]]; then
    cp -p playground.php "$step33_backup/playground.php"
fi
step33_compose() {
    docker compose -p "${step33_project:?}" -f docker-compose.testing.yaml "$@"
}
step33_restore() {
    if [[ -f "$step33_backup/playground.php" ]]; then
        cp -p "$step33_backup/playground.php" playground.php
    else
        rm -f playground.php
    fi
}
step33_cleanup() {
    result=$?
    trap - EXIT
    step33_restore || result=1
    if step33_compose down --volumes --remove-orphans; then
        rm -rf "${step33_backup:?}"
    else
        printf 'Cleanup failed for %s. Backup directory: %s\n' "$step33_project" "$step33_backup" >&2
        result=1
    fi
    exit "$result"
}
trap step33_cleanup EXIT
printf 'Disposable project: %s\n' "$step33_project"
```

Temporarily replace the root `playground.php` with this complete file. It uses the existing test bootstrap and queries process and database identity without creating data.

```php
<?php

declare(strict_types=1);

require __DIR__.'/tests/bootstrap.php';

$expected = match ($argv[1] ?? '') {
    'both' => ['primary', 'secondary'],
    'primary' => ['primary'],
    'secondary' => ['secondary'],
    default => throw new RuntimeException('Use both, primary, or secondary.'),
};

$servers = [
    'primary' => ['postgres', '5432', 'postgres', getenv('POSTGRES_PASSWORD')],
    'secondary' => [
        getenv('TEST_SECONDARY_DB_HOST'),
        getenv('TEST_SECONDARY_DB_PORT'),
        getenv('TEST_SECONDARY_DB_USERNAME'),
        getenv('TEST_SECONDARY_DB_PASSWORD'),
    ],
];

$identities = [];
foreach ($servers as $server => [$host, $port, $username, $password]) {
    try {
        $pdo = new PDO(
            "pgsql:host={$host};port={$port};dbname=postgres;sslmode=disable;connect_timeout=3",
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    } catch (PDOException) {
        if (in_array($server, $expected, true)) {
            throw new RuntimeException("Expected {$server} to accept an administrator connection.");
        }

        printf("%s=unavailable\n", $server);

        continue;
    }

    if (! in_array($server, $expected, true)) {
        throw new RuntimeException("Expected {$server} to be stopped.");
    }

    $identity = $pdo->query('SELECT system_identifier::text FROM pg_control_system()')->fetchColumn();
    $hasCentralDatabase = (int) $pdo->query(
        "SELECT count(*) FROM pg_database WHERE datname = 'crownfalcon_test'",
    )->fetchColumn() === 1;
    if (! is_string($identity) || ! preg_match('/\A[0-9]+\z/', $identity)
        || $hasCentralDatabase !== ($server === 'primary')) {
        throw new RuntimeException("Unexpected cluster or central database placement for {$server}.");
    }

    $identities[] = $identity;
    printf("%s=%s\n", $server, $identity);
}

if (count(array_unique($identities)) !== count($identities)) {
    throw new RuntimeException('Expected independent PostgreSQL clusters.');
}
```

Run in the same dedicated shell:

```bash
step33_compose config --quiet
step33_compose up --build -d --wait --wait-timeout 240
step33_probe() {
    step33_compose exec -T --user www-data "$1" php playground.php "$2"
}

app_identity="$(step33_probe app both)"
printf '%s\n' "$app_identity"
for service in worker-central worker-tenant; do
    test "$(step33_probe "$service" both)" = "$app_identity"
    printf 'PASS: %s reaches both PostgreSQL clusters\n' "$service"
done

step33_check_storage() {
    local service="$1" volume="$2" container mounted
    container="$(step33_compose ps -q "$service")"
    test -n "$container"
    mounted="$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/var/lib/postgresql"}}{{println .Name}}{{end}}{{end}}' "$container")"
    test "$mounted" = "${step33_project}_${volume}"
    test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$container")" = 0
    printf '%s volume=%s\n' "$service" "$mounted"
}
step33_check_storage postgres postgres_data
step33_check_storage postgres-secondary postgres_secondary_data
test "$(docker volume ls -q --filter "label=com.docker.compose.project=$step33_project" --filter label=com.docker.compose.volume=postgres_data)" = "${step33_project}_postgres_data"
test "$(docker volume ls -q --filter "label=com.docker.compose.project=$step33_project" --filter label=com.docker.compose.volume=postgres_secondary_data)" = "${step33_project}_postgres_secondary_data"
test "$(docker network inspect --format '{{.Internal}}' "${step33_project}_application")" = true

step33_compose stop postgres-secondary
step33_probe app primary
step33_compose up -d --wait --wait-timeout 120 postgres-secondary
test "$(step33_probe app both)" = "$app_identity"

step33_compose stop postgres
step33_probe app secondary
step33_compose up -d --wait --wait-timeout 120 postgres
test "$(step33_probe app both)" = "$app_identity"

step33_restore
step33_compose down --volumes --remove-orphans
step33_compose up -d --wait --wait-timeout 240
step33_compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform < /dev/null
step33_compose down --volumes --remove-orphans
test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$step33_project")"
test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$step33_project")"
test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$step33_project")"
exit
```

The app and both workers must see the same two distinct system identifiers. The storage commands must show separate project-owned volumes and an internal network. Each stop must report the selected cluster unavailable and query the other successfully. Both identities must survive restart. The focused suite must pass without skips. On failure, use the printed project name and the relevant Compose health status or service logs to diagnose the problem. After a source correction, run the checks with a fresh project so the app copies the corrected files.

Run the existing lifecycle and full regression check from the repository root after the focused checks pass:

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

The lifecycle check must complete with its final PASS and zero skips. If it fails, it prints the project holding the retained volumes. After diagnosis, use the exact cleanup command it prints. The implementation changes Compose, the test bootstrap, the fixture and the map. Review the diff and send it with the two cluster IDs, mount and outage results, focused and full test totals, and cleanup evidence before advancing.
