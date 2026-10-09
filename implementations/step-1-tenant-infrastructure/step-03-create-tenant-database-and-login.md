# Step 3 — Create a Tenant Database and Login

**Plan:** [Step 3](../../docs/features/tenant-infrastructure/implementation.md#step-3--create-a-tenant-with-its-own-database-and-login).

**Status:** Instructions only; apply manually and return the diff and verification results. No application code or runtime changes were applied while generating this file.

**Output:** One command creates a tenant registry entry, restricted PostgreSQL login, database, vector extension, and migration repository. Tenant pages still return 404 until Step 4.

Run host commands from `/Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon`. Paths below are relative to this root. Prerequisites: completed Steps 1–2, running Docker services, existing `.env` credentials, and the unchanged `APP_KEY`. The inspected versions are Laravel 13.30.1 and Stancl Tenancy 3.10.1.

No new service, dependency, asset setup, or dedicated test environment is needed. The administrator connection reads the existing local `POSTGRES_PASSWORD` from the source-mounted `.env`; the app's normal connection remains restricted.

## 1. Add the Administrator Connection

In `config/database.php`, immediately after `'connections' => [` and before `'central' => [`, insert:

```php
        'provisioning' => [
            'driver' => 'pgsql',
            'url' => null,
            'host' => env('DB_HOST', 'postgres'),
            'port' => env('DB_PORT', '5432'),
            'database' => 'postgres',
            'username' => 'postgres',
            'password' => env('POSTGRES_PASSWORD'),
            'charset' => 'utf8',
            'prefix' => '',
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'disable'),
        ],

```

Verify this connection before adding provisioning logic:

```shell
docker compose exec app php artisan config:clear --no-interaction
docker compose exec -T app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (['central', 'provisioning'] as $name) {
    $row = Illuminate\Support\Facades\DB::connection($name)->selectOne('select current_user, current_database()');
    echo "$name: {$row->current_user} / {$row->current_database}\n";
}
PHP
```

Expect your restricted platform role/database for `central`, and `postgres / postgres` for `provisioning`. If authentication fails, correct the existing credential; changing `.env` does not rotate a password already stored in PostgreSQL. Do not reset the data volume.

## 2. Add Tenant Metadata and Model

Generate the files:

```shell
docker compose exec app php artisan make:model Tenant --no-interaction
docker compose exec app php artisan make:migration add_database_credentials_to_tenants_table --table=tenants --no-interaction
mkdir -p database/migrations/tenant
touch database/migrations/tenant/.gitkeep
```

Replace the new migration whose filename ends in `_add_database_credentials_to_tenants_table.php` with these complete contents. Keep its generated timestamp and filename:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table): void {
            $table->string('tenancy_db_name', 63)->nullable()->unique();
            $table->text('tenancy_db_username')->nullable();
            $table->text('tenancy_db_password')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->table('tenants', function (Blueprint $table): void {
            $table->dropUnique(['tenancy_db_name']);
            $table->dropColumn(['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password']);
        });
    }
};
```

Existing registry rows remain intact; rows without credentials will fail provisioning health checks rather than falling back to central credentials. Rolling back this migration removes stored connection metadata, so do not roll it back while retaining provisioned tenants.

Replace `app/Models/Tenant.php` completely:

```php
<?php

namespace App\Models;

use LogicException;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\DatabaseConfig;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase {
        database as protected databaseConfiguration;
    }
    use HasDomains;

    protected $hidden = ['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password', 'data'];

    public static function getCustomColumns(): array
    {
        return ['id', 'created_at', 'updated_at', 'tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'];
    }

    protected function casts(): array
    {
        return [
            'tenancy_db_username' => 'encrypted',
            'tenancy_db_password' => 'encrypted',
        ];
    }

    public function database(): DatabaseConfig
    {
        foreach (['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password'] as $key) {
            if (! is_string($this->getAttribute($key)) || $this->getAttribute($key) === '') {
                throw new LogicException('Tenant database credentials are missing.');
            }
        }

        return $this->databaseConfiguration();
    }
}
```

The `tenancy_db_*` names are Stancl's supported internal connection fields. Explicit custom columns keep them out of its JSON data column; encrypted casts supply plaintext only when constructing the connection.

In `config/tenancy.php`, replace this import:

```php
use Stancl\Tenancy\Database\Models\Tenant;
```

with:

```php
use App\Models\Tenant;
```

Replace the entire `'bootstrappers' => [...]` entry with:

```php
    'bootstrappers' => [
        Stancl\Tenancy\Bootstrappers\DatabaseTenancyBootstrapper::class,
    ],
```

Keep the existing central connection, PostgreSQL manager, and `migration_parameters` unchanged. Cache/filesystem and queue bootstrappers return in their later milestones.

In `app/Providers/TenancyServiceProvider.php`, replace the complete `Events\TenantCreated::class => [...]` entry, including its `JobPipeline`, with:

```php
            Events\TenantCreated::class => [],
```

Replace the complete `Events\TenantDeleted::class => [...]` entry with:

```php
            Events\TenantDeleted::class => [],
```

Remove the now-unused `use Stancl\Tenancy\Jobs;` import. Preserve the other listeners and methods, including `JobPipeline` handling in `bootEvents()`. Saving or deleting a registry model must no longer create or drop a database automatically.

Apply the central migration and check it immediately:

```shell
docker compose exec app php artisan config:clear --no-interaction
docker compose exec app php artisan migrate --database=central --no-interaction
docker compose exec app php artisan migrate:status --database=central --no-interaction
```

The new central migration must show as run. `database/migrations/tenant/.gitkeep` is an empty file: no business schema belongs in tenants yet. Running the tenant-only migration path will create its `migrations` repository and report no pending migrations. Do not copy the platform migrations into that directory.

## 3. Add the Provisioning Command

```shell
docker compose exec app php artisan make:command CreateLocalTenant --no-interaction
```

Replace `app/Console/Commands/CreateLocalTenant.php` completely:

```php
<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;
use Throwable;

class CreateLocalTenant extends Command
{
    protected $signature = 'tenants:create-local {subdomain}';

    protected $description = 'Prepare a local tenant database and restricted login';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Tenant creation is allowed only in local/testing environments.');

            return self::FAILURE;
        }

        $label = (string) $this->argument('subdomain');
        if (! preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $label)
            || in_array($label, ['www', 'admin', 'api', 'mail', 'assets', 'vite'], true)) {
            $this->error('Use a non-reserved subdomain label, 1–63 lowercase letters, digits, or internal hyphens.');

            return self::FAILURE;
        }

        if (tenancy()->initialized || DB::getDefaultConnection() !== 'central') {
            $this->error('Run this command from central context.');

            return self::FAILURE;
        }

        $lock = null;
        $locked = false;
        $admin = null;
        $database = null;
        $role = null;
        $databaseCreated = false;
        $roleCreated = false;
        $registered = false;
        $phase = 'configuration';

        try {
            if (blank(config('database.connections.provisioning.password'))
                || filled(config('database.connections.central.url'))) {
                throw new RuntimeException('Administrator password required; central DB_URL must be empty.');
            }

            $lock = DB::connection('central')->getPdo();
            $statement = $lock->prepare('SELECT pg_advisory_lock(73401, hashtext(?))');
            $statement->execute([$label]);
            $locked = true;
            $admin = DB::connection('provisioning')->getPdo();

            $phase = 'existing tenant health check';
            $domain = Domain::query()->where('domain', $label)->first();
            if ($domain !== null) {
                $tenant = $domain->tenant;
                if (! $tenant instanceof Tenant) {
                    throw new RuntimeException('Missing tenant registry entry.');
                }
                $this->checkHealth($tenant, $admin);
                $this->info("Tenant {$label} already exists and is healthy; no data changed.");

                return self::SUCCESS;
            }

            $tenant = new Tenant;
            $tenant->id = (string) Str::uuid();
            $suffix = str_replace('-', '', $tenant->id);
            $database = 'cf_t_'.$suffix;
            $role = 'cf_u_'.$suffix;
            $password = bin2hex(random_bytes(32));
            $tenant->tenancy_db_name = $database;
            $tenant->tenancy_db_username = $role;
            $tenant->tenancy_db_password = $password;

            $phase = 'role creation';
            $admin->exec('CREATE ROLE '.$this->identifier($role)
                .' LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD '
                .$admin->quote($password));
            $roleCreated = true;

            $phase = 'database creation';
            $admin->exec('CREATE DATABASE '.$this->identifier($database)
                .' OWNER '.$this->identifier($role)." TEMPLATE template0 ENCODING 'UTF8'");
            $databaseCreated = true;
            $admin->exec('REVOKE ALL ON DATABASE '.$this->identifier($database).' FROM PUBLIC');

            $phase = 'vector setup';
            config(['database.connections.provisioning_tenant' => array_replace(
                config('database.connections.provisioning'), ['database' => $database],
            )]);
            DB::purge('provisioning_tenant');
            $setup = DB::connection('provisioning_tenant');
            $setup->statement('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
            $setup->statement('CREATE EXTENSION IF NOT EXISTS vector');
            DB::purge('provisioning_tenant');

            $phase = 'tenant migrations';
            try {
                tenancy()->initialize($tenant);
                $exit = $this->callSilent('migrate', [
                    '--database' => 'tenant',
                    '--path' => [database_path('migrations/tenant')],
                    '--realpath' => true,
                    '--force' => true,
                    '--no-interaction' => true,
                ]);
                if ($exit !== self::SUCCESS) {
                    throw new RuntimeException('Tenant migration failed.');
                }
            } finally {
                $this->restoreCentral();
            }

            $phase = 'tenant health check';
            $this->checkHealth($tenant, $admin);

            $phase = 'registry write';
            DB::connection('central')->transaction(function () use ($tenant, $label): void {
                $tenant->save();
                $tenant->createDomain($label);
            });
            $registered = true;
            $this->info("Created {$label}: {$database}. Browser access remains disabled until Step 4.");

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error("Tenant creation failed during {$phase}; existing tenants were not rebuilt.");
            $this->restoreCentral();
            DB::purge('provisioning_tenant');

            if (! $registered && $admin instanceof PDO) {
                try {
                    if ($databaseCreated) {
                        $admin->exec('DROP DATABASE '.$this->identifier($database));
                    }
                    if ($roleCreated) {
                        $admin->exec('DROP ROLE '.$this->identifier($role));
                    }
                } catch (Throwable) {
                    $this->error("Cleanup incomplete. Inspect database {$database} and role {$role}; do not retry by deleting unrelated resources.");
                }
            }

            return self::FAILURE;
        } finally {
            $this->restoreCentral();
            DB::purge('provisioning_tenant');
            DB::purge('provisioning');
            if ($locked && $lock instanceof PDO) {
                $statement = $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))');
                $statement->execute([$label]);
            }
        }
    }

    private function checkHealth(Tenant $tenant, PDO $admin): void
    {
        if (! Str::isUuid($tenant->id)) {
            throw new RuntimeException('Invalid tenant identifier.');
        }
        $suffix = str_replace('-', '', $tenant->id);
        $configuration = $tenant->database()->connection();
        if ($configuration['database'] !== 'cf_t_'.$suffix || $configuration['username'] !== 'cf_u_'.$suffix) {
            throw new RuntimeException('Inconsistent tenant credentials.');
        }

        $statement = $admin->prepare(<<<'SQL'
            SELECT count(*) FROM pg_database d JOIN pg_roles r ON r.oid = d.datdba
            WHERE d.datname = ? AND r.rolname = ? AND r.rolcanlogin
              AND NOT (r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls)
              AND NOT EXISTS (SELECT 1 FROM aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) acl WHERE acl.grantee = 0)
              AND NOT EXISTS (SELECT 1 FROM pg_auth_members m WHERE m.member = r.oid)
            SQL);
        $statement->execute([$configuration['database'], $configuration['username']]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException('Tenant ownership or permissions are inconsistent.');
        }

        try {
            tenancy()->initialize($tenant);
            $row = DB::connection('tenant')->selectOne("SELECT current_user, '[1,2,3]'::vector <-> '[1,2,3]'::vector AS distance");
            if ($row->current_user !== $configuration['username'] || (float) $row->distance !== 0.0) {
                throw new RuntimeException('Tenant connection health check failed.');
            }
            $ran = DB::connection('tenant')->table('migrations')->pluck('migration')->all();
            $files = app('migrator')->getMigrationFiles([database_path('migrations/tenant')]);
            if (array_diff(array_keys($files), $ran) !== []) {
                throw new RuntimeException('Tenant has pending migrations.');
            }
        } finally {
            $this->restoreCentral();
        }
    }

    private function restoreCentral(): void
    {
        try {
            tenancy()->end();
        } finally {
            DB::purge('tenant');
            DB::setDefaultConnection('central');
        }
    }

    private function identifier(string $value): string
    {
        if (! preg_match('/\Acf_[tu]_[a-f0-9]{32}\z/', $value)) {
            throw new RuntimeException('Unexpected database identifier.');
        }

        return '"'.$value.'"';
    }
}
```

The session-level PostgreSQL lock serializes this command for each label without Redis or a transaction around database creation. Only the final registry write uses a transaction. The command deliberately reports the failing phase instead of printing database exceptions containing credentials.

## 4. Create and Inspect Two Tenants

```shell
docker compose exec app vendor/bin/pint --dirty --format agent
docker compose exec app php artisan tenants:create-local acme --no-interaction
docker compose exec app php artisan tenants:create-local beta --no-interaction
docker compose exec app php artisan tenants:create-local acme --no-interaction
```

Expect two creation messages and then “already exists and is healthy”. If a label already belongs to an inconsistent tenant, stop and inspect it; do not delete it to make the check pass.

Run this check in the app container. It verifies encrypted storage, actual cross-database login rejection, least-privilege role flags, the vector query, migration scope, and preservation of a temporary record on repeated creation:

```shell
docker compose exec -T app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Database\Models\Domain;

function check(bool $condition, string $message): void {
    if (! $condition) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
}
function connectTenant(App\Models\Tenant $tenant, string $database): PDO {
    $c = $tenant->database()->connection();
    return new PDO("pgsql:host={$c['host']};port={$c['port']};dbname={$database};sslmode={$c['sslmode']}",
        $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
$a = Domain::where('domain', 'acme')->firstOrFail()->tenant;
$b = Domain::where('domain', 'beta')->firstOrFail()->tenant;
foreach ([$a, $b] as $tenant) {
    $pdo = connectTenant($tenant, $tenant->tenancy_db_name);
    check((float) $pdo->query("SELECT '[1,2,3]'::vector <-> '[1,2,3]'::vector")->fetchColumn() === 0.0, 'vector query');
    check($pdo->query("SELECT count(*) FROM pg_roles WHERE rolname = current_user AND rolcanlogin AND NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls)")->fetchColumn() == 1, 'restricted login');
    check($pdo->query('SELECT count(*) FROM migrations')->fetchColumn() == 0, 'empty tenant migration path executed');
    check($pdo->query("SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_name IN ('users', 'sessions', 'cache', 'jobs', 'tenants', 'domains')")->fetchColumn() == 0, 'platform tables absent');
    $raw = DB::connection('central')->table('tenants')->where('id', $tenant->id)->first();
    check($raw->tenancy_db_password !== $tenant->tenancy_db_password && $raw->tenancy_db_username !== $tenant->tenancy_db_username, 'credentials encrypted at rest');
    check(! array_key_exists('tenancy_db_password', $tenant->toArray()), 'credentials hidden');
}
foreach ([[$a, $b->tenancy_db_name], [$b, $a->tenancy_db_name], [$a, config('database.connections.central.database')], [$b, config('database.connections.central.database')]] as [$tenant, $database]) {
    try {
        connectTenant($tenant, $database);
        throw new RuntimeException('Cross-database connection unexpectedly succeeded');
    } catch (PDOException $exception) {
        check((string) $exception->getCode() === '42501', 'cross-database CONNECT denied');
    }
}
$pdo = connectTenant($a, $a->tenancy_db_name);
$pdo->exec('CREATE TABLE step3_verification (value text NOT NULL)');
try {
    $pdo->exec("INSERT INTO step3_verification VALUES ('preserved')");
    check(Artisan::call('tenants:create-local', ['subdomain' => 'acme', '--no-interaction' => true]) === 0, 'repeat creation succeeds');
    check($pdo->query('SELECT value FROM step3_verification')->fetchColumn() === 'preserved', 'repeat creation preserves data');
    check(DB::getDefaultConnection() === 'central' && ! tenancy()->initialized, 'central context restored');
} finally {
    $pdo->exec('DROP TABLE step3_verification');
}
PHP
```

The temporary table must not already exist; this check does not overwrite existing tables. `acme` and `beta` remain available for later development.

## 5. Verify Failure Handling

This check injects a migration failure only inside its own PHP process, checks cleanup, then temporarily makes `acme`'s stored password inconsistent and restores it. It also checks invalid labels and production refusal without changing `.env` or restarting the app:

```shell
docker compose exec -T app php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Database\Models\Domain;

function check(bool $condition, string $message): void {
    if (! $condition) { throw new RuntimeException($message); }
    echo "PASS: $message\n";
}
function snapshot(): array {
    return [
        DB::connection('provisioning')->select('SELECT datname FROM pg_database ORDER BY datname'),
        DB::connection('provisioning')->select('SELECT rolname FROM pg_roles ORDER BY rolname'),
        DB::connection('central')->table('tenants')->orderBy('id')->pluck('id')->all(),
        DB::connection('central')->table('domains')->orderBy('id')->pluck('domain')->all(),
    ];
}
$before = snapshot();
foreach (['admin', 'UPPER', 'a.b', '-bad', 'bad-', str_repeat('a', 64)] as $label) {
    check(Artisan::call('tenants:create-local', ['subdomain' => $label]) === 1, 'invalid label refused');
}
$injectFailure = true;
DB::listen(function (QueryExecuted $event) use (&$injectFailure): void {
    if ($injectFailure && $event->connectionName === 'tenant' && str_contains(strtolower($event->sql), 'create table')) {
        $injectFailure = false;
        throw new RuntimeException('Intentional Step 3 migration failure');
    }
});
$label = 'step3-failure-'.bin2hex(random_bytes(4));
check(Artisan::call('tenants:create-local', ['subdomain' => $label]) === 1, 'migration failure reported');
check(! $injectFailure, 'failure occurred inside tenant migration execution');
check(snapshot() == $before, 'failed attempt cleaned up only its new resources');
check(DB::getDefaultConnection() === 'central' && ! tenancy()->initialized, 'central context restored after failure');

$tenant = Domain::where('domain', 'acme')->firstOrFail()->tenant;
$rawPassword = DB::connection('central')->table('tenants')->where('id', $tenant->id)->value('tenancy_db_password');
try {
    $tenant->tenancy_db_password = bin2hex(random_bytes(32));
    $tenant->save();
    check(Artisan::call('tenants:create-local', ['subdomain' => 'acme']) === 1, 'inconsistent existing tenant refused');
    check(snapshot() == $before, 'existing resources preserved');
} finally {
    DB::connection('central')->table('tenants')->where('id', $tenant->id)->update(['tenancy_db_password' => $rawPassword]);
}
check(Artisan::call('tenants:create-local', ['subdomain' => 'acme']) === 0, 'restored tenant remains healthy');
$previousEnvironment = $app['env'];
try {
    $app->instance('env', 'production');
    check(Artisan::call('tenants:create-local', ['subdomain' => 'step3-production']) === 1, 'production refused');
} finally {
    $app->instance('env', $previousEnvironment);
}
check(snapshot() == $before, 'verification left registry and database resources intact');
PHP
```

Run this on your local development instance while nobody else is provisioning tenants. Keep the process running until it restores the password. An interrupted process or lost database connection is not a successful cleanup check; inspect the reported resources before retrying.

Verify concurrent requests from the host:

```shell
docker compose exec -T app php artisan tenants:create-local step3-concurrent --no-interaction &
step3_first_pid=$!
docker compose exec -T app php artisan tenants:create-local step3-concurrent --no-interaction &
step3_second_pid=$!
wait "$step3_first_pid"
wait "$step3_second_pid"
docker compose exec app php artisan tenants:create-local step3-concurrent --no-interaction
```

Both processes must succeed: one creates the tenant, the other reports it already exists. The final call must report healthy. The unique domain constraint prevents duplicate registration; this verification tenant is retained for local development.

## 6. Browser Regression and Handoff

Open the platform at `http://localhost:8000/admin/login` and sign in with the existing administrator. Open `http://acme.localhost:8000` and `http://beta.localhost:8000`: both must still return the Step 2 controlled 404. Keep `EnsurePlatformHost`, Nginx, routes, and shared assets unchanged.

Restart without deleting volumes, then rerun both tenant commands; both must report healthy:

```shell
docker compose stop
docker compose up -d
docker compose exec app php artisan tenants:create-local acme --no-interaction
docker compose exec app php artisan tenants:create-local beta --no-interaction
```

Wait for app initialization before running Artisan. Never run `migrate:fresh`, reseed the fixed-email administrator, or delete the PostgreSQL volume for this step.

Send the code diff and results from each checkpoint, including Pint, both verification blocks, concurrent creation, browser checks, and restart. Do not include `.env`, decrypted credentials, or credential-bearing exception output. If the command fails, report its phase; do not grant the normal application role administrator privileges.

This completes only local command-driven provisioning after review. New tenant migrations will require a deliberate migration operation later; “already exists” checks health and does not silently upgrade an existing tenant. Abrupt process termination can leave unregistered resources; the command never scans for or deletes such resources automatically.

References: [PostgreSQL database creation](https://www.postgresql.org/docs/18/sql-createdatabase.html), [PostgreSQL advisory locks](https://www.postgresql.org/docs/18/functions-admin.html#FUNCTIONS-ADVISORY-LOCKS). Stancl connection metadata and context behavior were checked against the installed 3.10.1 source.
