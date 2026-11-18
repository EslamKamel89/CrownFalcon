# Step 29 — Define configured database servers

Approved scope: [Step 29](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-29--define-configured-database-servers). Manual implementation instructions only. Steps 01–28 are accepted. This step adds a configuration contract and an unused resolver; it does not change current tenant placement, provision resources or complete Step 29. Dedicated tests follow in Step 30.

## 1. Preparation and boundary

Work from `/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon`. Preserve existing staged Step 28 code and progress changes. Confirm versions and inspect the working tree:

```bash
git status --short
composer show laravel/framework
composer show stancl/tenancy
composer show laravel/pint
```

Inspected: Laravel 13.30.1 and Stancl Tenancy 3.10.1. `.ai/rules` is absent. Read the current source before applying. No dependency, service-provider, autoload, migration, model, test-discovery, Docker or existing database/tenancy configuration change is required. Laravel auto-resolves the concrete stateless service. Root `config/tenant_servers.php` is deployment configuration; Core owns its interpretation. Do not introduce an independent provisioning algorithm or upstream global-plugin installation behavior.

Contract:

- `TenantDatabaseServerResolver::resolve(?string $serverId = null): array` reads `config()` on every call. Omission selects the configured default; explicit unknown, empty or malformed IDs never fall back. IDs are lowercase stable names, not hostnames or Laravel connection names. The initial current-server ID is `primary`; changing an ID does not relocate a tenant. Later Step 31 owns persisted assignments/backfill, and later integration steps consume this resolver.
- The only initial server uses the existing `DB_HOST`, `DB_PORT`, `DB_SSLMODE` and `POSTGRES_PASSWORD` deployment inputs. Optional administrator overrides remain configuration-only and independent of restricted tenant credentials. Leave real `.env` files unchanged unless the deployment deliberately needs those optional overrides. Do not add a second server or change running connection selection in this step.
- Every resolution validates the whole registry, default membership and all definitions before returning one server. Invalid inactive definitions therefore fail closed too. Unknown keys are rejected rather than silently accepting unsupported URL/read/write/options routing. The accepted shape is deliberately one PostgreSQL endpoint, UTF-8, public schema, a supported SSL mode, and separate administrator database/login/password. Single host/IP only; no host lists, sockets, DSN fragments or replica definitions.
- Return `id`, a credential-free tenant `connection` template, and a separate complete `administrator` connection array. Both are internal configuration. The template deliberately has no database/username/password; later consumers must supply each tenant's own stored restricted credentials. Never merge administrator credentials into a tenant model, result DTO, public response, queue payload or log. Never dump the resolver result/configuration; it includes an administrator password.
- The resolver returns validated configuration, not a connection, health result, authorization decision or failover target. It makes no database/network calls, changes no default connection and caches no resolved state. Resolution does not run automatically at application boot yet. Missing administrator credentials fail when resolving, without preventing unrelated tooling from booting.
- Only null/empty URL values are allowed in registry entries and the legacy central/provisioning connections. Reject legacy URL overrides too, because they could make the compatibility endpoint differ from the explicit configuration. Errors use fixed caller-safe messages and no previous exception; sensitive helper arguments are redacted from traces. No input value or credential is interpolated into errors.

Laravel's [configuration cache guidance](https://laravel.com/docs/13.x/configuration#configuration-caching) requires `env()` calls only inside configuration files; its [database URL guidance](https://laravel.com/docs/13.x/database#configuration-using-urls) confirms that URLs can override discrete connection settings. Boost documentation was consulted before choosing this contract. Config-cache files contain secrets: do not print or commit them.

Create the class skeleton using Artisan, then move and replace it below:

```bash
php artisan make:class --help --no-interaction
bash <<'BASH'
set -euo pipefail
test ! -e app/TenantDatabaseServerResolver.php
test ! -e plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseServerResolver.php
test ! -e config/tenant_servers.php
php artisan make:class TenantDatabaseServerResolver --no-interaction
mv app/TenantDatabaseServerResolver.php plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseServerResolver.php
BASH
```

## 2. Create `config/tenant_servers.php`

```php
<?php

return [
    'default' => env('TENANT_DB_DEFAULT_SERVER', 'primary'),

    'servers' => [
        'primary' => [
            'driver' => 'pgsql',
            'url' => null,
            'host' => env('DB_HOST', 'postgres'),
            'port' => env('DB_PORT', '5432'),
            'charset' => 'utf8',
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'disable'),
            'administrator' => [
                'database' => env('TENANT_DB_PRIMARY_ADMIN_DATABASE', 'postgres'),
                'username' => env('TENANT_DB_PRIMARY_ADMIN_USERNAME', 'postgres'),
                'password' => env('TENANT_DB_PRIMARY_ADMIN_PASSWORD', env('POSTGRES_PASSWORD')),
            ],
        ],
    ],
];
```

## 3. Replace `plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseServerResolver.php` completely

```php
<?php

namespace IslamDev\Core\Tenancy\Services;

use InvalidArgumentException;
use SensitiveParameter;

final class TenantDatabaseServerResolver
{
    /**
     * Resolve one configured PostgreSQL server without opening a connection.
     *
     * Input: an optional stable server ID; null selects the configured default.
     * Configuration must contain a valid default, nonempty registry and valid
     * definitions for every server. Unknown IDs never fall back. Empty URL values
     * are required on registry and legacy central/provisioning connections.
     *
     * Output: internal configuration containing a credential-free tenant template
     * and a separate administrator connection, including its secret password.
     * Never serialize/log this result or persist administrator data on a tenant.
     * Does not assign tenants, connect, mutate configuration or cache results.
     *
     * Steps: validate registry/default; reject legacy URL overrides; validate every
     * definition; select explicit/default ID; return only that validated server.
     *
     * @return array{
     *     id: string,
     *     connection: array{driver: string, url: null, host: string, port: int, charset: string, prefix: string, search_path: string, sslmode: string},
     *     administrator: array{driver: string, url: null, host: string, port: int, charset: string, prefix: string, search_path: string, sslmode: string, database: string, username: string, password: string}
     * }
     *
     * @throws InvalidArgumentException With caller-safe text, without configuration values.
     */
    public function resolve(#[SensitiveParameter] ?string $serverId = null): array
    {
        $configuration = config('tenant_servers');

        if (! is_array($configuration)) {
            $this->invalid();
        }

        $this->validateKeys($configuration, ['default', 'servers']);
        $default = $configuration['default'];
        $servers = $configuration['servers'];

        if (! $this->isIdentifier($default) || ! is_array($servers) || $servers === []
            || ! array_key_exists($default, $servers)) {
            $this->invalid();
        }

        foreach (['central', 'provisioning'] as $connection) {
            if (! in_array(config("database.connections.{$connection}.url"), [null, ''], true)) {
                $this->invalid();
            }
        }

        $resolved = [];
        foreach ($servers as $id => $definition) {
            if (! $this->isIdentifier($id)) {
                $this->invalid();
            }
            $resolved[$id] = $this->normalize($id, $definition);
        }

        $selected = $serverId ?? $default;
        if (! $this->isIdentifier($selected) || ! array_key_exists($selected, $resolved)) {
            throw new InvalidArgumentException('Tenant database server is not configured.');
        }

        return $resolved[$selected];
    }

    /**
     * Validate and normalize one definition, keeping administrator credentials separate.
     * The definition is sensitive; invalid values are never included in errors.
     *
     * @return array{id: string, connection: array<string, mixed>, administrator: array<string, mixed>}
     */
    private function normalize(string $id, #[SensitiveParameter] mixed $definition): array
    {
        if (! is_array($definition)) {
            $this->invalid();
        }
        $this->validateKeys($definition, ['driver', 'url', 'host', 'port', 'charset', 'search_path', 'sslmode', 'administrator']);

        if ($definition['driver'] !== 'pgsql' || ! in_array($definition['url'], [null, ''], true)
            || $definition['charset'] !== 'utf8' || $definition['search_path'] !== 'public'
            || ! in_array($definition['sslmode'], ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
            $this->invalid();
        }

        $host = $this->stringValue($definition['host']);
        if (strlen($host) > 253 || (filter_var($host, FILTER_VALIDATE_IP) === false
            && preg_match('/\A[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*\z/', $host) !== 1)) {
            $this->invalid();
        }

        $port = $definition['port'];
        if ((! is_int($port) && (! is_string($port) || preg_match('/\A[0-9]{1,5}\z/', $port) !== 1))
            || (int) $port < 1 || (int) $port > 65535) {
            $this->invalid();
        }

        $administrator = $definition['administrator'];
        if (! is_array($administrator)) {
            $this->invalid();
        }
        $this->validateKeys($administrator, ['database', 'username', 'password']);
        $database = $this->stringValue($administrator['database']);
        if (preg_match('/\A[a-zA-Z_][a-zA-Z0-9_-]{0,62}\z/', $database) !== 1) {
            $this->invalid();
        }
        $username = $this->stringValue($administrator['username']);
        $password = $this->stringValue($administrator['password']);

        $connection = [
            'driver' => 'pgsql',
            'url' => null,
            'host' => $host,
            'port' => (int) $port,
            'charset' => 'utf8',
            'prefix' => '',
            'search_path' => 'public',
            'sslmode' => $definition['sslmode'],
        ];

        return [
            'id' => $id,
            'connection' => $connection,
            'administrator' => array_merge($connection, [
                'database' => $database,
                'username' => $username,
                'password' => $password,
            ]),
        ];
    }

    private function isIdentifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-z][a-z0-9_-]{0,62}\z/', $value) === 1;
    }

    /**
     * Require exactly the supported keys, regardless of their order.
     *
     * @param array<array-key, mixed> $values
     * @param list<string> $keys
     */
    private function validateKeys(#[SensitiveParameter] array $values, array $keys): void
    {
        if (array_diff(array_keys($values), $keys) !== [] || array_diff($keys, array_keys($values)) !== []) {
            $this->invalid();
        }
    }

    private function stringValue(#[SensitiveParameter] mixed $value): string
    {
        if (! is_string($value) || trim($value) === '' || str_contains($value, "\0")) {
            $this->invalid();
        }

        return $value;
    }

    private function invalid(): never
    {
        throw new InvalidArgumentException('Invalid tenant database server configuration.');
    }
}
```

## 4. Replace `.env.example` completely

The optional primary administrator overrides are commented so the existing `POSTGRES_PASSWORD` supplies the compatibility credential. Setting an override to an empty value deliberately fails validation; leave it unset to use the documented fallback. Do not copy sample local passwords into production.

```dotenv
APP_NAME=CrownFalcon
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000
PLATFORM_DOMAIN=localhost

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

# config/app.php: maintenance.driver selects the maintenance backend (file or cache).
APP_MAINTENANCE_DRIVER=file
# With the cache maintenance driver, selects stores.database in config/cache.php.
# APP_MAINTENANCE_STORE=database

# PHP_CLI_SERVER_WORKERS=4

BCRYPT_ROUNDS=12

# Selects channels.stack in config/logging.php.
LOG_CHANNEL=stack
# Comma-separated channel keys from config/logging.php used by channels.stack.
LOG_STACK=single
# Selects the deprecation log channel in config/logging.php; null uses the null channel.
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=debug

# Selects connections.central in config/database.php (the platform PostgreSQL connection).
# Also used for the central tenancy connection and queue batching/failed-job database.
DB_CONNECTION=central
DB_HOST=postgres
DB_PORT=5432
POSTGRES_PASSWORD=local-admin-password
DB_DATABASE=crownfalcon_platform
DB_USERNAME=crownfalcon_app
DB_PASSWORD=local-app-password

DB_URL=
DB_SSLMODE=disable

# config/tenant_servers.php: stable default ID; does not switch runtime connections yet.
TENANT_DB_DEFAULT_SERVER=primary
# The primary server endpoint uses DB_HOST, DB_PORT and DB_SSLMODE above.
# Administrator credentials are separate from tenant runtime logins.
# Unset password override falls back to POSTGRES_PASSWORD; empty overrides are invalid.
# TENANT_DB_PRIMARY_ADMIN_DATABASE=postgres
# TENANT_DB_PRIMARY_ADMIN_USERNAME=postgres
# TENANT_DB_PRIMARY_ADMIN_PASSWORD=

# config/session.php: driver selects the session backend; redis uses the connection/store below.
SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=false
# With the redis session driver, selects redis.sessions in config/database.php.
SESSION_CONNECTION=sessions
# Selects stores.sessions in config/cache.php for the Redis session backend.
SESSION_STORE=sessions

BROADCAST_CONNECTION=log
# Selects disks.local in config/filesystems.php; also the default Filament disk.
FILESYSTEM_DISK=local
# Selects connections.central in config/queue.php (Redis transport, platform queue).
# Its connection key selects redis.queue in config/database.php.
QUEUE_CONNECTION=central

# Selects stores.redis in config/cache.php, which uses redis.cache in config/database.php.
CACHE_STORE=redis
# CACHE_PREFIX=

MEMCACHED_HOST=127.0.0.1

# config/database.php: redis.client selects the Redis client implementation.
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379

# Selects mailers.log in config/mail.php (writes mail to logs).
MAIL_MAILER=log
MAIL_SCHEME=null
MAIL_HOST=127.0.0.1
MAIL_PORT=2525
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS="hello@example.com"
MAIL_FROM_NAME="${APP_NAME}"

AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=
AWS_USE_PATH_STYLE_ENDPOINT=false

VITE_APP_NAME="${APP_NAME}"
```

## 5. Maintain `CODEBASE_MAP.json`

After applying the files, run this update. It preserves other entries and validates unique relative existing-file keys and object values. Compare the affected signatures against the applied source; do not add progress status or credentials to the map.

```bash
python3 <<'PYTHON'
import json
from pathlib import Path, PurePosixPath


def unique_object(items):
    result = {}
    for key, value in items:
        if key in result:
            raise ValueError(f'Duplicate map key: {key}')
        result[key] = value
    return result


path = Path('CODEBASE_MAP.json')
metadata = json.loads(path.read_text(), object_pairs_hook=unique_object)
updates = {
    'config/tenant_servers.php': {
        'summary': 'Defines stable PostgreSQL server IDs, the compatibility default, explicit endpoint settings and separate environment-supplied administrator credentials.'
    },
    '.env.example': {
        'summary': 'Documents application/infrastructure environment inputs, including the tenant-server default ID and optional separate primary administrator overrides.'
    },
    'plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseServerResolver.php': {
        'summary': 'Validates all configured PostgreSQL servers and resolves one explicit/default ID without fallback, connections or credential disclosure in errors.',
        'namespace': 'IslamDev\\Core\\Tenancy\\Services',
        'classes': [{
            'name': 'TenantDatabaseServerResolver', 'kind': 'class', 'final': True,
            'methods': [
                {'name': 'resolve', 'visibility': 'public', 'parameters': [
                    {'name': 'serverId', 'type': '?string', 'optional': True, 'default': 'null'}],
                 'returns': 'array', 'summary': 'Return internal separate tenant-template and administrator connection arrays for a validated server.'},
                {'name': 'normalize', 'visibility': 'private', 'parameters': [
                    {'name': 'id', 'type': 'string'}, {'name': 'definition', 'type': 'mixed'}], 'returns': 'array'},
                {'name': 'isIdentifier', 'visibility': 'private', 'parameters': [
                    {'name': 'value', 'type': 'mixed'}], 'returns': 'bool'},
                {'name': 'validateKeys', 'visibility': 'private', 'parameters': [
                    {'name': 'values', 'type': 'array'}, {'name': 'keys', 'type': 'array'}], 'returns': 'void'},
                {'name': 'stringValue', 'visibility': 'private', 'parameters': [
                    {'name': 'value', 'type': 'mixed'}], 'returns': 'string'},
                {'name': 'invalid', 'visibility': 'private', 'returns': 'never'},
            ],
        }],
    },
}
for file, entry in updates.items():
    metadata[file] = {**metadata.get(file, {}), **entry}
for file, entry in metadata.items():
    relative = PurePosixPath(file)
    if (relative.is_absolute() or '..' in relative.parts or chr(92) in file
            or str(relative) != file or not isinstance(entry, dict) or not Path(file).is_file()):
        raise ValueError(f'Invalid map entry: {file}')
path.write_text(json.dumps(metadata, ensure_ascii=False, indent=2) + chr(10))
print('Three configuration/resolver navigation entries updated; map validated.')
PYTHON
```

## 6. Temporary acceptance check in `playground.php`

Existing tests cover the inherited connection contract and provisioning behavior; they cannot demonstrate this new, not-yet-integrated resolver. Use the following temporary root playground only for immediate acceptance. Step 30 supplies permanent tests. No real second endpoint is contacted.

Back up the exact existing playground in your current shell, then keep that shell open through verification/restoration:

```bash
step29_playground_backup="$(mktemp /tmp/crownfalcon-step29-playground.XXXXXX)"
cp -p playground.php "$step29_playground_backup"
printf 'Playground backup: %s\n' "$step29_playground_backup"
```

Temporarily replace the entire `playground.php` with:

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Services\TenantDatabaseServerResolver;

require __DIR__.'/tests/bootstrap.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$mode = $argv[1] ?? '';
$check(in_array($mode, ['uncached', 'cached'], true), 'Expected explicit cache mode.');
$check(app()->environment('testing'), 'Unsafe application environment.');
$check(DB::getDefaultConnection() === 'central', 'Unsafe default connection.');
$check(config('database.connections.central.host') === 'postgres', 'Unsafe central host.');
$check(config('database.connections.central.database') === 'crownfalcon_test', 'Unsafe central database.');
$check(config('database.connections.provisioning.host') === 'postgres', 'Unsafe administrator host.');
$check(blank(config('database.connections.central.url')), 'Unsafe URL override.');
$check($app->configurationIsCached() === ($mode === 'cached'), 'Unexpected cache state.');
if ($mode === 'cached') {
    $check($app->getCachedConfigPath() === '/work/step29-config.php', 'Unexpected cache location.');
}

$resolver = app(TenantDatabaseServerResolver::class);
$original = config('tenant_servers');
$centralUrl = config('database.connections.central.url');
$provisioningUrl = config('database.connections.provisioning.url');
$connections = DB::getConnections();
$databaseConfiguration = config('database');
$environmentDefault = getenv('TENANT_DB_DEFAULT_SERVER');
$expectFailure = static function (callable $operation) use ($check): void {
    $failure = null;
    try {
        $operation();
    } catch (InvalidArgumentException $exception) {
        $failure = $exception;
    }
    $check($failure instanceof InvalidArgumentException, 'Expected controlled configuration error.');
    $check(in_array($failure->getMessage(), [
        'Invalid tenant database server configuration.',
        'Tenant database server is not configured.',
    ], true), 'Unexpected error text.');
    $check($failure->getPrevious() === null, 'Raw previous error exposed.');
    $check(! str_contains($failure->getMessage(), 'step29-secret'), 'Secret appeared in error text.');
};

try {
    $primary = $resolver->resolve();
    $check($primary['id'] === 'primary', 'Compatibility default changed.');
    $check($primary === $resolver->resolve('primary'), 'Explicit/default resolution differs.');
    $check($primary['connection']['host'] === config('database.connections.provisioning.host'), 'Compatibility endpoint differs.');
    $check($primary['connection']['port'] === (int) config('database.connections.provisioning.port'), 'Compatibility port differs.');
    $check(array_intersect(['database', 'username', 'password'], array_keys($primary['connection'])) === [], 'Administrator values leaked into tenant template.');
    $check(is_string($primary['administrator']['password']) && $primary['administrator']['password'] !== '', 'Administrator credential missing.');

    putenv('TENANT_DB_DEFAULT_SERVER=not-configured-after-boot');
    $check($resolver->resolve()['id'] === 'primary', 'Resolver read env instead of loaded configuration.');
    $expectFailure(fn () => $resolver->resolve('unknown'));
    $expectFailure(fn () => $resolver->resolve(''));

    $secondary = $original['servers']['primary'];
    $secondary['host'] = 'second.example.invalid';
    $secondary['port'] = '5544';
    $secondary['administrator']['username'] = 'separate_admin';
    $secondary['administrator']['password'] = 'step29-secret-administrator';
    $two = $original;
    $two['servers']['secondary'] = $secondary;
    config(['tenant_servers' => $two]);
    $resolved = $resolver->resolve('secondary');
    $check($resolved['id'] === 'secondary' && $resolved['connection']['host'] === 'second.example.invalid', 'Explicit server was not selected.');
    $check($resolved['connection']['port'] === 5544, 'Port was not normalized.');
    $check($resolved['administrator']['username'] === 'separate_admin', 'Administrator separation failed.');
    $two['default'] = 'secondary';
    config(['tenant_servers' => $two]);
    $check($resolver->resolve()['id'] === 'secondary', 'Resolver retained stale state.');

    $invalid = [];
    $bad = $original;
    $bad['default'] = 'missing';
    $invalid[] = $bad;
    $bad = $original;
    $bad['servers']['primary']['administrator']['password'] = '';
    $invalid[] = $bad;
    $bad = $original;
    $bad['servers']['primary']['url'] = 'pgsql://step29-secret@other.invalid/other';
    $invalid[] = $bad;
    $bad = $original;
    $bad['servers']['primary']['read'] = ['host' => 'other.invalid'];
    $invalid[] = $bad;
    $bad = $original;
    $bad['servers']['primary']['host'] = 'postgres;dbname=other';
    $invalid[] = $bad;
    $bad = $original;
    $bad['servers']['primary']['port'] = 70000;
    $invalid[] = $bad;
    $bad = $original;
    $bad['servers']['primary']['sslmode'] = 'invalid';
    $invalid[] = $bad;
    $bad = $original;
    $bad['servers']['primary']['driver'] = 'mysql';
    $invalid[] = $bad;
    $bad = $original;
    unset($bad['servers']['primary']['host']);
    $invalid[] = $bad;
    $bad = $original;
    $bad['servers'] = [];
    $invalid[] = $bad;
    $bad = $two;
    $bad['default'] = 'primary';
    $bad['servers']['secondary']['administrator']['password'] = '';
    $invalid[] = $bad;
    foreach ($invalid as $configuration) {
        config(['tenant_servers' => $configuration]);
        $expectFailure(fn () => $resolver->resolve('primary'));
    }

    config(['tenant_servers' => $original]);
    foreach (['central', 'provisioning'] as $connection) {
        config(["database.connections.{$connection}.url" => 'pgsql://step29-secret@other.invalid/other']);
        $expectFailure(fn () => $resolver->resolve());
        config(["database.connections.{$connection}.url" => $connection === 'central' ? $centralUrl : $provisioningUrl]);
    }
    $check(DB::getConnections() === $connections, 'Resolver opened or changed a database connection.');
    $check(config('database') === $databaseConfiguration, 'Resolver changed database configuration.');
    $check(! tenancy()->initialized && DB::getDefaultConnection() === 'central', 'Resolver changed tenant context.');
} finally {
    config([
        'tenant_servers' => $original,
        'database.connections.central.url' => $centralUrl,
        'database.connections.provisioning.url' => $provisioningUrl,
    ]);
    putenv($environmentDefault === false ? 'TENANT_DB_DEFAULT_SERVER' : 'TENANT_DB_DEFAULT_SERVER='.$environmentDefault);
}

echo "Step 29 {$mode} configuration checks passed; no server connection opened.\n";
```

## 7. Format and inspect

Run the required formatter while preserving the frozen historical fixture bytes:

```bash
bash <<'BASH'
set -euo pipefail
step29_format_backup="$(mktemp -d /tmp/crownfalcon-step29-format.XXXXXX)"
fixture_dir=plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore
cp -p "$fixture_dir/LocalQueueProbe.php" "$step29_format_backup/LocalQueueProbe.php"
cp -p "$fixture_dir/QueueProbeJob.php" "$step29_format_backup/QueueProbeJob.php"
restore_fixtures() {
    result=$?
    trap - EXIT
    cp -p "$step29_format_backup/LocalQueueProbe.php" "$fixture_dir/LocalQueueProbe.php"
    cp -p "$step29_format_backup/QueueProbeJob.php" "$fixture_dir/QueueProbeJob.php"
    rm -- "$step29_format_backup/LocalQueueProbe.php" "$step29_format_backup/QueueProbeJob.php"
    rmdir "$step29_format_backup"
    exit "$result"
}
trap restore_fixtures EXIT
vendor/bin/pint --dirty --format agent
BASH

php -l config/tenant_servers.php
php -l plugins/islamdev/core/src/Tenancy/Services/TenantDatabaseServerResolver.php
php -l playground.php
shasum -a 256 plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/LocalQueueProbe.php plugins/islamdev/core/tests/Fixtures/Queues/BeforeCore/QueueProbeJob.php
git diff --check
```

Expected fixture hashes, respectively: `a51f9d47431bf32007557d7e5e21919845714f3bb3a450dc431ccee5c611173f` and `fd189756199b60f8f7859e982935ee09a8f822da96c0f33635a8df8a53b7a7e7`. Diagnose any mismatch without resetting user changes. Expect both implementation PHP files and the temporary playground to pass syntax checks and no whitespace errors. Review any unrelated Pint changes separately.

## 8. Run isolated checks and restore the playground

Run from the same shell holding the playground backup. Save all implementation files before starting a fresh project; do not reuse a copied-source volume. Tests remain serial. The custom config-cache path stays only in this disposable project's `/work` volume, never the checkout or the default cache location checked by the safety bootstrap. The playground verifies the actual loaded testing targets even in cached mode. Do not display the cache contents or use `config:show tenant_servers`.

```bash
export STEP29_PLAYGROUND_BACKUP="${step29_playground_backup:?}"
bash <<'BASH'
set -euo pipefail
test -f "${STEP29_PLAYGROUND_BACKUP:?}"
step29_project="crownfalcon-step29-$(date +%s)-$$"
compose() {
    docker compose -p "${step29_project:?}" -f docker-compose.testing.yaml "$@"
}
cleanup() {
    result=$?
    trap - EXIT
    cp -p "$STEP29_PLAYGROUND_BACKUP" playground.php || result=1
    if compose ps --status running --services | rg -qx app; then
        compose exec -T --user root app cp /source/playground.php /var/www/html/playground.php || result=1
        compose exec -T --user www-data app rm -f /work/step29-config.php || result=1
    fi
    if [[ $result -eq 0 ]]; then
        compose down --volumes --remove-orphans || result=1
    else
        compose down --remove-orphans || true
        printf 'Retained test project %s. After diagnosis clean only this project:\n' "$step29_project" >&2
        printf 'docker compose -p %s -f docker-compose.testing.yaml down --volumes --remove-orphans\n' "$step29_project" >&2
    fi
    cmp "$STEP29_PLAYGROUND_BACKUP" playground.php || result=1
    if [[ $result -eq 0 ]]; then
        rm -- "$STEP29_PLAYGROUND_BACKUP"
    else
        printf 'Playground backup retained: %s\n' "$STEP29_PLAYGROUND_BACKUP" >&2
    fi
    exit "$result"
}
trap cleanup EXIT
npm ci
npm run build
printf 'Disposable test project %s\n' "$step29_project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
compose run --rm tests php playground.php uncached
compose run --rm -e APP_CONFIG_CACHE=/work/step29-config.php tests php artisan config:cache --no-interaction
compose run --rm -e APP_CONFIG_CACHE=/work/step29-config.php tests php playground.php cached
compose exec -T --user www-data app rm -f /work/step29-config.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Platform/ConfigurationContractTest.php
compose run --rm tests vendor/bin/pest --compact --fail-on-skipped \
    plugins/islamdev/core/tests/Feature/Tenancy/Provisioning \
    plugins/islamdev/core/tests/Feature/Tenancy/TenantMigrationScopeTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php \
    plugins/islamdev/core/tests/Feature/Tenancy/Queues/QueueOwnershipTest.php
BASH
```

Expect both playground modes to exit 0 and print their respective success lines. The synthetic secondary endpoint is deliberately non-routable: no resolver call opens a connection, and the check requires an unchanged connection-manager registry, database configuration and central context. The acceptance matrix checks the configured/default server, normalization, missing/unknown IDs, invalid defaults, missing credentials, URL overrides, unsupported routing keys, unsafe host fragments, invalid port/SSL/driver, missing fields, an empty registry and an invalid inactive definition. It also verifies configuration reads remain stable after an environment variable changes after boot. The cached mode proves the same behavior after Laravel generates and loads cached configuration. Step 30 will supply permanent coverage; these checks do not prove multi-server connectivity or placement.

Expect existing focused/combined regressions to pass with zero skips. Record actual output/totals, rather than treating these commands as evidence. No existing provisioning behavior should change because the resolver is not wired into it in this step.

If interrupted before running the verification block, restore manually with `cp -p "$step29_playground_backup" playground.php` and verify with `cmp "$step29_playground_backup" playground.php`; keep the backup until compared successfully. The trap restores the original playground on success/failure and refreshes the copied source when the app container is running. A failed project's stopped volumes may remain for diagnosis. The custom cache contains credentials: if cache removal could not run, remove only the printed disposable project's volumes after diagnosis rather than sharing its cache. Any source correction requires a fresh disposable project. Do not weaken the test safety guard or run these probes against development data.

After focused checks pass and the playground is restored, run complete serial infrastructure/regression verification:

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

The infrastructure script owns another fresh project, runs `php artisan test --compact --fail-on-skipped`, and cleans its volumes on success. Follow its project-specific cleanup instructions on failure. Do not append `--no-interaction` to test commands. Supply full-suite totals/skips and cleanup confirmation; no runtime passing result is claimed by this guide.

## 9. Review handoff

Supply `git status --short`, the `.env.example`/map diff and both new implementation files in full; ordinary `git diff` omits untracked additions. Include formatter, syntax, whitespace, map validation and frozen-fixture hashes, both playground-mode outputs, focused/combined and full infrastructure results, and cleanup confirmation. Identify deviations or retained diagnostic projects. Confirm original playground restoration and no temporary root class/custom cache remains. Do not share configuration dumps, passwords or cached configuration files.

Stop for review. Do not edit progress pointers or mark Step 29 complete until the actual implementation and checks are accepted. Step 30 adds dedicated resolver/config-cache tests; later steps own server assignment, two-server infrastructure and runtime/provisioning integration.
