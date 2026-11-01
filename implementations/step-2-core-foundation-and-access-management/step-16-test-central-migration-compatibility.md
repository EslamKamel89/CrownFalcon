# Step 16 — Test central migration compatibility

Status: instructions only; implementation and verification pending.

Prerequisite: reviewed Step 15 implementation and developer-confirmed passing checks. Scope: [Step 16](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-16--test-central-migration-compatibility). Follow the [shared workflow](../../docs/my%20ai%20assisted%20workflow.md). Apply this guide manually. Do not advance tracking files or implement Step 17.

## 1. Scope, approach, and preparation

Add permanent Core Feature coverage for a fresh central database, an upgrade from the seven frozen pre-Core migrations, and six connection-boundary cases. Use the existing PostgreSQL testing stack, Core test discovery, Symfony Process, safety bootstrap, and Pest. No production code, deployed migration, configuration, dependency, root test discovery, Docker file, or playground changes are required.

Installed versions inspected: Laravel 13.30.1, Stancl Tenancy 3.10.1, Spatie Laravel Package Tools 1.93.3, Spatie Permission 8.3.0, Pest 5.1.3, and Pest Laravel Plugin 5.0.1. `.ai/rules/` is absent. Boost `search-docs` is unavailable in this session; installed Laravel migration-path selection, migration events, `Migrator::usingConnection/resolvePath`, schema introspection, and installed Pest expectations were inspected. References: [Laravel 13 migration connections and events](https://laravel.com/docs/13.x/migrations), [Stancl v3 migration scope](https://tenancyforlaravel.com/docs/v3/migrations/). Continue Step 15's pinned [Aureus package-ownership adaptation](https://github.com/aureuserp/aureuserp/blob/83c3679eaa1f63aa4f211811a51d6dfb3b19bc8d/plugins/webkul/plugin-manager/src/PackageServiceProvider.php); this testing step does not adopt new upstream behavior.

Each case owns two randomly named disposable databases on the isolated testing PostgreSQL instance, owned by its existing restricted application role. Only the parent process creates/drops them. A new PHP child boots the real application and changes only its in-memory `central`/`tenant` connection targets after the unchanged safety bootstrap. The parent still uses `crownfalcon_test`. Parent `finally` cleanup also runs when a child fails or times out.

The upgrade case runs actual frozen historical files first, using an explicit old-layout fixture path, inserts representative records, then runs ordinary central migration discovery through Core twice. It compares complete rows, column lists, and migration IDs/names/batches and requires no migration body to execute after the move. No migration-history rows are fabricated for the upgrade fixture. Separate processes avoid PHP class collisions from the two historical named tenant/domain migrations. The rollback rejection case deliberately adds a credential-migration history entry only to its disposable second database; that synthetic failure setup is separate from the genuine upgrade history.

A test-only tenant sentinel is temporarily installed in the existing root tenant directory. Fresh setup and upgrades must leave it absent from the central schema/history; boundary cases positively execute that same sentinel on the second database. The six rejection cases exercise the real listener and migrator, including `down`, without faking events or invoking the listener directly. The second database uses the connection name `tenant`; these are migration-scope fixtures, not a replacement for real Stancl provisioning tests. Existing provisioning regressions remain required.

For the wrong-schema case, a uniquely named test migration is temporarily placed under Core's central path and explicitly requests `tenant`. The parent removes it on success, failure, or timeout. Run these tests serially, as the existing suite already requires. The tests do not use `migrate:fresh`, `db:wipe`, or `RefreshDatabase` against a shared database. Permission migration cache invalidation uses the child's array store to avoid touching shared Redis permission state.

Run from the host checkout with the existing development app container running. Preserve unrelated work:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
mkdir -p plugins/islamdev/core/tests/Feature/Tenancy
mkdir -p plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations
docker compose -f docker-compose.yaml exec -T app php artisan make:class CentralMigrationProbe --no-interaction
mv app/CentralMigrationProbe.php plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php
docker compose -f docker-compose.yaml exec -T app php artisan make:test --pest CentralMigrationCompatibilityTest --no-interaction
mv tests/Feature/CentralMigrationCompatibilityTest.php plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php
```

Confirm the generated destination names and the script/fixture paths below do not already exist before creating or replacing them. Keep all other tests intact.

## 2. Freeze the pre-Core baseline and test migrations

The following seven fixture files are the unchanged historical migrations reviewed in Step 15. They are test data, not newly deployed migrations. Do not publish them, autoload them directly in the test process, or register this fixture directory as a production migration path. Keep their original filenames, class names, and schema bodies; future schema changes belong in new production migrations rather than edits to this baseline.

**Create** `plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations/0001_01_01_000000_create_users_table.php` with these complete contents:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
```

**Create** `plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations/0001_01_01_000001_create_cache_table.php` with these complete contents:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->bigInteger('expiration')->index();
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->bigInteger('expiration')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cache');
        Schema::dropIfExists('cache_locks');
    }
};
```

**Create** `plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations/0001_01_01_000002_create_jobs_table.php` with these complete contents:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedSmallInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('job_batches', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('connection');
            $table->string('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();

            $table->index(['connection', 'queue', 'failed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('failed_jobs');
    }
};
```

**Create** `plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations/2019_09_15_000010_create_tenants_table.php` with these complete contents:

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTenantsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();

            // your custom columns may go here

            $table->timestamps();
            $table->json('data')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
}
```

**Create** `plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations/2019_09_15_000020_create_domains_table.php` with these complete contents:

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDomainsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('domains', function (Blueprint $table) {
            $table->increments('id');
            $table->string('domain', 255)->unique();
            $table->string('tenant_id');

            $table->timestamps();
            $table->foreign('tenant_id')->references('id')->on('tenants')->onUpdate('cascade')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('domains');
    }
}
```

**Create** `plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations/2026_09_07_090946_create_permission_tables.php` with these complete contents:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $teams = config('permission.teams');
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $pivotRole = $columnNames['role_pivot_key'] ?? 'role_id';
        $pivotPermission = $columnNames['permission_pivot_key'] ?? 'permission_id';

        throw_if(empty($tableNames), 'Error: config/permission.php not loaded. Run [php artisan config:clear] and try again.');
        throw_if($teams && empty($columnNames['team_foreign_key'] ?? null), 'Error: team_foreign_key on config/permission.php not loaded. Run [php artisan config:clear] and try again.');

        /**
         * See `docs/prerequisites.md` for suggested lengths on 'name' and 'guard_name' if "1071 Specified key was too long" errors are encountered.
         */
        Schema::create($tableNames['permissions'], static function (Blueprint $table) {
            $table->id(); // permission id
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();

            $table->unique(['name', 'guard_name']);
        });

        /**
         * See `docs/prerequisites.md` for suggested lengths on 'name' and 'guard_name' if "1071 Specified key was too long" errors are encountered.
         */
        Schema::create($tableNames['roles'], static function (Blueprint $table) use ($teams, $columnNames) {
            $table->id(); // role id
            if ($teams || config('permission.testing')) { // permission.testing is a fix for sqlite testing
                $table->unsignedBigInteger($columnNames['team_foreign_key'])->nullable();
                $table->index($columnNames['team_foreign_key'], 'roles_team_foreign_key_index');
            }
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            if ($teams || config('permission.testing')) {
                $table->unique([$columnNames['team_foreign_key'], 'name', 'guard_name']);
            } else {
                $table->unique(['name', 'guard_name']);
            }
        });

        Schema::create($tableNames['model_has_permissions'], static function (Blueprint $table) use ($tableNames, $columnNames, $pivotPermission, $teams) {
            $table->unsignedBigInteger($pivotPermission);

            $table->string('model_type');
            $table->unsignedBigInteger($columnNames['model_morph_key']);
            $table->index([$columnNames['model_morph_key'], 'model_type'], 'model_has_permissions_model_id_model_type_index');

            $table->foreign($pivotPermission)
                ->references('id') // permission id
                ->on($tableNames['permissions'])
                ->cascadeOnDelete();
            if ($teams) {
                $table->unsignedBigInteger($columnNames['team_foreign_key']);
                $table->index($columnNames['team_foreign_key'], 'model_has_permissions_team_foreign_key_index');

                $table->primary([$columnNames['team_foreign_key'], $pivotPermission, $columnNames['model_morph_key'], 'model_type'],
                    'model_has_permissions_permission_model_type_primary');
            } else {
                $table->primary([$pivotPermission, $columnNames['model_morph_key'], 'model_type'],
                    'model_has_permissions_permission_model_type_primary');
            }
        });

        Schema::create($tableNames['model_has_roles'], static function (Blueprint $table) use ($tableNames, $columnNames, $pivotRole, $teams) {
            $table->unsignedBigInteger($pivotRole);

            $table->string('model_type');
            $table->unsignedBigInteger($columnNames['model_morph_key']);
            $table->index([$columnNames['model_morph_key'], 'model_type'], 'model_has_roles_model_id_model_type_index');

            $table->foreign($pivotRole)
                ->references('id') // role id
                ->on($tableNames['roles'])
                ->cascadeOnDelete();
            if ($teams) {
                $table->unsignedBigInteger($columnNames['team_foreign_key']);
                $table->index($columnNames['team_foreign_key'], 'model_has_roles_team_foreign_key_index');

                $table->primary([$columnNames['team_foreign_key'], $pivotRole, $columnNames['model_morph_key'], 'model_type'],
                    'model_has_roles_role_model_type_primary');
            } else {
                $table->primary([$pivotRole, $columnNames['model_morph_key'], 'model_type'],
                    'model_has_roles_role_model_type_primary');
            }
        });

        Schema::create($tableNames['role_has_permissions'], static function (Blueprint $table) use ($tableNames, $pivotRole, $pivotPermission) {
            $table->unsignedBigInteger($pivotPermission);
            $table->unsignedBigInteger($pivotRole);

            $table->foreign($pivotPermission)
                ->references('id') // permission id
                ->on($tableNames['permissions'])
                ->cascadeOnDelete();

            $table->foreign($pivotRole)
                ->references('id') // role id
                ->on($tableNames['roles'])
                ->cascadeOnDelete();

            $table->primary([$pivotPermission, $pivotRole], 'role_has_permissions_permission_id_role_id_primary');
        });

        app('cache')
            ->store(config('permission.cache.store') != 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tableNames = config('permission.table_names');

        throw_if(empty($tableNames), 'Error: config/permission.php not found and defaults could not be merged. Please publish the package configuration before proceeding, or drop the tables manually.');

        Schema::dropIfExists($tableNames['role_has_permissions']);
        Schema::dropIfExists($tableNames['model_has_roles']);
        Schema::dropIfExists($tableNames['model_has_permissions']);
        Schema::dropIfExists($tableNames['roles']);
        Schema::dropIfExists($tableNames['permissions']);
    }
};
```

**Create** `plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations/2026_09_14_105556_add_database_credentials_to_tenants_table.php` with these complete contents:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'central';
    /**
     * Run the migrations.
     */
    public function up(): void {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('tenancy_db_name', 63)->nullable()->unique();
            $table->text('tenancy_db_username')->nullable();
            $table->text('tenancy_db_password')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique(['tenancy_db_name']);
            $table->dropColumn(['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password']);
        });
    }
};
```

**Create or replace the generated file** `plugins/islamdev/core/tests/Fixtures/Migrations/tenant-sentinel.php` with these complete contents:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('core16_tenant_only', function (Blueprint $table): void {
            $table->id();
            $table->string('marker');
        });
        DB::table('core16_tenant_only')->insert(['marker' => 'tenant-preserved']);
    }

    public function down(): void {
        Schema::dropIfExists('core16_tenant_only');
    }
};
```

**Create or replace the generated file** `plugins/islamdev/core/tests/Fixtures/Migrations/wrong-schema.php` with these complete contents:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'tenant';

    public function up(): void {
        Schema::create('core16_wrong_schema', function (Blueprint $table): void {
            $table->id();
        });
    }

    public function down(): void {
        Schema::dropIfExists('core16_wrong_schema');
    }
};
```

## 3. Add the parent-owned disposable database probe

**Create or replace the generated file** `plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\CoreServiceProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class CentralMigrationProbe {
    public const array MIGRATIONS = [
        '0001_01_01_000000_create_users_table',
        '0001_01_01_000001_create_cache_table',
        '0001_01_01_000002_create_jobs_table',
        '2019_09_15_000010_create_tenants_table',
        '2019_09_15_000020_create_domains_table',
        '2026_09_07_090946_create_permission_tables',
        '2026_09_14_105556_add_database_credentials_to_tenants_table',
    ];

    private string $token;
    private string $directory;
    private string $sentinelPath;
    private string $wrongSchemaPath;
    private bool $ownsSentinel = false;
    private bool $ownsDirectory = false;

    /** @var list<string> */
    private array $ownedDatabases = [];

    public function __construct() {
        require base_path('tests/bootstrap.php');

        if (config('database.connections.provisioning.host') !== 'postgres'
            || config('database.connections.provisioning.database') !== 'postgres'
            || config('database.connections.provisioning.username') !== 'postgres'
            || config('database.connections.central.database') !== 'crownfalcon_test'
            || config('database.connections.central.username') !== 'crownfalcon_test_app') {
            throw new RuntimeException('Migration probes require the isolated PostgreSQL test configuration.');
        }

        $this->token = bin2hex(random_bytes(12));
        $this->directory = '/work/core-migrations16-' . $this->token;
        $this->sentinelPath = database_path('migrations/tenant/2099_01_01_000016_core16_' . $this->token . '.php');
        $this->wrongSchemaPath = CoreServiceProvider::centralMigrationPath() . '/2099_01_01_000017_core16_' . $this->token . '.php';

        if (file_exists($this->sentinelPath) || file_exists($this->wrongSchemaPath)) {
            throw new RuntimeException('Refusing to adopt an existing migration fixture.');
        }

        try {
            if (! mkdir($this->directory, 0700)) {
                throw new RuntimeException('Could not create the migration probe workspace.');
            }
            $this->ownsDirectory = true;

            $this->ownsSentinel = true;
            if (! copy(base_path('plugins/islamdev/core/tests/Fixtures/Migrations/tenant-sentinel.php'), $this->sentinelPath)) {
                throw new RuntimeException('Could not install the tenant-only migration sentinel.');
            }

            foreach (['cf_core16_' . $this->token, 'cf_core16_' . $this->token . '_tenant'] as $database) {
                if (DB::connection('provisioning')->table('pg_database')->where('datname', $database)->exists()) {
                    throw new RuntimeException('Refusing to adopt an existing probe database.');
                }

                DB::connection('provisioning')->unprepared('CREATE DATABASE "' . $database . '" OWNER "crownfalcon_test_app"');
                $this->ownedDatabases[] = $database;
            }
        } catch (Throwable $exception) {
            $this->cleanup();
            throw $exception;
        }
    }

    /** @return array{mode: string, passed: bool} */
    public function run(string $mode): array {
        $process = new Process(
            [PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/central-migration-boot.php'), $mode, $this->token],
            base_path(),
            [
                'APP_CONFIG_CACHE' => $this->directory . '/config.php',
                'APP_SERVICES_CACHE' => $this->directory . '/services.php',
                'APP_PACKAGES_CACHE' => $this->directory . '/packages.php',
                'APP_ROUTES_CACHE' => $this->directory . '/routes.php',
                'APP_EVENTS_CACHE' => $this->directory . '/events.php',
            ],
        );
        $process->setTimeout(90);
        $process->mustRun();

        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($result) || array_keys($result) !== ['mode', 'passed']
            || ! is_string($result['mode']) || ! is_bool($result['passed'])) {
            throw new RuntimeException('Invalid migration probe result.');
        }

        return $result;
    }

    public function cleanup(): void {
        $failure = null;

        foreach ($this->ownedDatabases as $index => $database) {
            try {
                if (! preg_match('/\Acf_core16_[a-f0-9]{24}(?:_tenant)?\z/', $database)) {
                    throw new RuntimeException('Refusing unsafe database cleanup.');
                }

                DB::connection('provisioning')->unprepared('DROP DATABASE "' . $database . '" WITH (FORCE)');
                unset($this->ownedDatabases[$index]);

                if (DB::connection('provisioning')->table('pg_database')->where('datname', $database)->exists()) {
                    throw new RuntimeException('Probe database survived cleanup.');
                }
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }

        foreach ([$this->wrongSchemaPath, ...($this->ownsSentinel ? [$this->sentinelPath] : [])] as $path) {
            if (is_file($path) && ! unlink($path)) {
                $failure ??= new RuntimeException('Could not remove an owned migration fixture.');
            }
        }
        $this->ownsSentinel = false;

        if ($this->ownsDirectory) {
            if (! (new Filesystem)->deleteDirectory($this->directory)) {
                $failure ??= new RuntimeException('Could not remove the migration probe workspace.');
            } else {
                $this->ownsDirectory = false;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }
}
```

## 4. Add the permanent subprocess fixture

This is a committed test-suite helper, not a temporary diagnostic script. It executes only when called by the Feature test through the isolated testing stack.

**Create or replace the generated file** `plugins/islamdev/core/tests/Helpers/central-migration-boot.php` with these complete contents:

```php
<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tests\Helpers\CentralMigrationProbe;
use PHPUnit\Framework\Assert;

require dirname(__DIR__) . '/bootstrap.php';

$mode = $argv[1] ?? '';
$token = $argv[2] ?? '';
$guardModes = ['guard-default', 'guard-explicit', 'guard-path', 'guard-credential', 'guard-rollback', 'guard-schema'];

if (! in_array($mode, ['fresh', 'upgrade', ...$guardModes], true)
    || ! preg_match('/\A[a-f0-9]{24}\z/', $token)
    || realpath('/work/core-migrations16-' . $token) !== '/work/core-migrations16-' . $token) {
    throw new RuntimeException('Invalid migration probe invocation.');
}

$app = require dirname(__DIR__, 5) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Assert::assertSame('crownfalcon_test', config('database.connections.central.database'));
Assert::assertSame('postgres', config('database.connections.central.host'));
Assert::assertSame('central', config('tenancy.database.central_connection'));
Assert::assertSame('central', DB::getDefaultConnection());

$centralDatabase = 'cf_core16_' . $token;
$tenantDatabase = $centralDatabase . '_tenant';

foreach ([$centralDatabase, $tenantDatabase] as $database) {
    $owner = DB::connection('provisioning')->selectOne(
        'SELECT pg_get_userbyid(datdba) AS owner FROM pg_database WHERE datname = ?',
        [$database],
    );
    Assert::assertSame('crownfalcon_test_app', $owner?->owner);
}

$central = config('database.connections.central');
config([
    'database.connections.central.database' => $centralDatabase,
    'database.connections.tenant' => [...$central, 'database' => $tenantDatabase],
    'permission.cache.store' => 'array',
]);
DB::purge('central');
DB::purge('tenant');

Assert::assertSame($centralDatabase, DB::connection('central')->selectOne('SELECT current_database() AS name')->name);
Assert::assertSame($tenantDatabase, DB::connection('tenant')->selectOne('SELECT current_database() AS name')->name);
Assert::assertSame([], Schema::connection('central')->getTableListing('public', false));
Assert::assertSame([], Schema::connection('tenant')->getTableListing('public', false));

$started = [];
Event::listen(MigrationStarted::class, function (MigrationStarted $event) use (&$started): void {
    $started[] = [
        'name' => $event->name,
        'method' => $event->method,
        'file' => (new ReflectionClass($event->migration))->getFileName(),
    ];
});

/** @param array<string, mixed> $options */
function core16Migrate(array $options = []): void {
    Assert::assertSame(0, Artisan::call('migrate', [
        '--database' => 'central',
        '--force' => true,
        '--no-interaction' => true,
        ...$options,
    ]), Artisan::output());
}

/** @return array{tables: list<string>, columns: array<string, list<string>>, rows: array<string, list<array<string, mixed>>>} */
function core16Snapshot(string $connection): array {
    $tables = Schema::connection($connection)->getTableListing('public', false);
    sort($tables);
    $columns = [];
    $rows = [];

    foreach ($tables as $table) {
        $columns[$table] = Schema::connection($connection)->getColumnListing($table);
        $rows[$table] = DB::connection($connection)->table($table)->get()
            ->map(fn(object $row): array => (array) $row)
            ->sortBy(fn(array $row): string => json_encode($row, JSON_THROW_ON_ERROR))
            ->values()->all();
    }

    return ['tables' => $tables, 'columns' => $columns, 'rows' => $rows];
}

function core16SeedHistory(): void {
    $user = User::factory()->create(['name' => 'Pre-Core user', 'email' => 'before-core@example.test']);
    $time = '2026-10-27 12:00:00';
    DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'old-reset-token', 'created_at' => $time]);
    DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $user->id, 'payload' => 'old-session-data', 'last_activity' => 1793102400]);
    DB::table('cache')->insert(['key' => 'old-cache', 'value' => 'old-value', 'expiration' => 2000000000]);
    DB::table('cache_locks')->insert(['key' => 'old-lock', 'owner' => 'old-owner', 'expiration' => 2000000000]);
    DB::table('jobs')->insert(['queue' => 'old-queue', 'payload' => '{"historical":true}', 'attempts' => 0, 'available_at' => 1793102400, 'created_at' => 1793102400]);
    DB::table('job_batches')->insert(['id' => 'old-batch', 'name' => 'Old batch', 'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'created_at' => 1793102400]);
    DB::table('failed_jobs')->insert(['uuid' => '00000000-0000-4000-8000-000000000016', 'connection' => 'central', 'queue' => 'old-queue', 'payload' => '{}', 'exception' => 'Historical fixture', 'failed_at' => $time]);
    DB::table('tenants')->insert([
        'id' => 'pre-core-tenant', 'data' => '{"label":"preserve"}',
        'created_at' => $time, 'updated_at' => $time,
        'tenancy_db_name' => 'historic_database', 'tenancy_db_username' => 'historic_role',
        'tenancy_db_password' => 'opaque-historical-fixture-value',
    ]);
    DB::table('domains')->insert(['domain' => 'pre-core-domain', 'tenant_id' => 'pre-core-tenant', 'created_at' => $time, 'updated_at' => $time]);
    DB::table('permissions')->insert(['id' => 16, 'name' => 'historical.permission', 'guard_name' => 'web']);
    DB::table('roles')->insert(['id' => 16, 'name' => 'Historical role', 'guard_name' => 'web']);
    DB::table('model_has_permissions')->insert(['permission_id' => 16, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
    DB::table('model_has_roles')->insert(['role_id' => 16, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
    DB::table('role_has_permissions')->insert(['permission_id' => 16, 'role_id' => 16]);
}

$historicalPath = base_path('plugins/islamdev/core/tests/Fixtures/Migrations/BeforeCore/database/migrations');
$options = $mode === 'upgrade' ? ['--path' => [$historicalPath], '--realpath' => true] : [];
core16Migrate($options);

Assert::assertSame(CentralMigrationProbe::MIGRATIONS, DB::connection('central')->table('migrations')->orderBy('migration')->pluck('migration')->all());
Assert::assertSame(CentralMigrationProbe::MIGRATIONS, array_column($started, 'name'));
$expectedPath = realpath($mode === 'upgrade' ? $historicalPath : CoreServiceProvider::centralMigrationPath());
foreach ($started as $event) {
    Assert::assertSame('up', $event['method']);
    Assert::assertSame($expectedPath, dirname($event['file']));
}

$tables = [
    'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks',
    'jobs', 'job_batches', 'failed_jobs', 'tenants', 'domains', 'permissions',
    'roles', 'model_has_permissions', 'model_has_roles', 'role_has_permissions', 'migrations',
];
sort($tables);
Assert::assertSame($tables, core16Snapshot('central')['tables']);
Assert::assertTrue(Schema::connection('central')->hasColumns('tenants', ['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password']));
Assert::assertSame(0, DB::connection('central')->table('users')->count());

if ($mode === 'fresh') {
    $before = core16Snapshot('central');
    $started = [];
    core16Migrate();
    Assert::assertSame([], $started, 'Repeat migration executed a migration body.');
    Assert::assertSame($before, core16Snapshot('central'));
} else {
    core16SeedHistory();
    $before = core16Snapshot('central');

    if ($mode === 'upgrade') {
        $started = [];
        core16Migrate();
        Assert::assertSame([], $started, 'The Core path reran a historical migration.');
        Assert::assertSame($before, core16Snapshot('central'));
        core16Migrate();
        Assert::assertSame([], $started);
        Assert::assertSame($before, core16Snapshot('central'));
        Assert::assertSame('before-core@example.test', DB::connection('central')->table('users')->value('email'));
    } else {
        $sentinelPath = database_path('migrations/tenant/2099_01_01_000016_core16_' . $token . '.php');
        $sentinelName = basename($sentinelPath, '.php');
        Assert::assertTrue(is_file($sentinelPath));
        core16Migrate(['--database' => 'tenant', '--path' => [$sentinelPath], '--realpath' => true]);
        Assert::assertSame('tenant-preserved', DB::connection('tenant')->table('core16_tenant_only')->value('marker'));
        Assert::assertFalse(Schema::connection('central')->hasTable('core16_tenant_only'));
        Assert::assertSame($before, core16Snapshot('central'));

        $credential = '2026_09_14_105556_add_database_credentials_to_tenants_table';
        $command = 'migrate';
        $attempt = ['--database' => 'tenant'];

        switch ($mode) {
            case 'guard-default':
                $attempt = [];
                break;
            case 'guard-path':
                $attempt['--path'] = [CoreServiceProvider::centralMigrationPath()];
                $attempt['--realpath'] = true;
                break;
            case 'guard-credential':
                $attempt['--path'] = [CoreServiceProvider::centralMigrationPath() . '/' . $credential . '.php'];
                $attempt['--realpath'] = true;
                break;
            case 'guard-rollback':
                DB::connection('tenant')->table('migrations')->insert(['migration' => $credential, 'batch' => 2]);
                $command = 'migrate:rollback';
                $attempt['--path'] = [CoreServiceProvider::centralMigrationPath() . '/' . $credential . '.php'];
                $attempt['--realpath'] = true;
                break;
            case 'guard-schema':
                $wrongPath = CoreServiceProvider::centralMigrationPath() . '/2099_01_01_000017_core16_' . $token . '.php';
                if (! copy(base_path('plugins/islamdev/core/tests/Fixtures/Migrations/wrong-schema.php'), $wrongPath)) {
                    throw new RuntimeException('Could not install the wrong-schema migration fixture.');
                }
                $attempt = ['--database' => 'central', '--path' => [$wrongPath], '--realpath' => true];
                break;
        }

        $tenantBefore = core16Snapshot('tenant');
        DB::setDefaultConnection('tenant');
        $rejected = false;

        try {
            Artisan::call($command, [...$attempt, '--force' => true, '--no-interaction' => true]);
        } catch (LogicException $exception) {
            Assert::assertSame(
                'Core central migrations require the central connection for both schema execution and migration history.',
                $exception->getMessage(),
            );
            $rejected = true;
        }

        Assert::assertTrue($rejected, 'Unsafe migration command was not rejected.');
        Assert::assertSame('tenant', DB::getDefaultConnection());
        Assert::assertSame($before, core16Snapshot('central'));
        Assert::assertSame($tenantBefore, core16Snapshot('tenant'));
        DB::setDefaultConnection('central');
        core16Migrate(['--database' => 'tenant', '--path' => [$sentinelPath], '--realpath' => true]);
        Assert::assertSame($tenantBefore, core16Snapshot('tenant'));
        Assert::assertSame('central', DB::getDefaultConnection());
        Assert::assertTrue(DB::connection('tenant')->table('migrations')->where('migration', $sentinelName)->exists());
    }
}

Assert::assertFalse(Schema::connection('central')->hasTable('core16_tenant_only'));
Assert::assertSame(0, DB::connection('central')->table('migrations')->where('migration', 'like', '%core16_%')->count());
DB::purge('tenant');
DB::purge('central');
echo json_encode(['mode' => $mode, 'passed' => true], JSON_THROW_ON_ERROR) . PHP_EOL;
```

## 5. Add the Feature tests

The existing Core Feature base and root Pest discovery already cover this path; leave them unchanged. Assertions inside the child fail its process and surface through `Process::mustRun()`. The parent only accepts the success JSON after those assertions pass and always cleans up its owned resources.

**Create or replace the generated file** `plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Feature\Tenancy;

use IslamDev\Core\Tests\Helpers\CentralMigrationProbe;

it('creates a fresh central schema through Core without executing tenant migrations', function () {
    $probe = new CentralMigrationProbe;

    try {
        expect($probe->run('fresh'))->toBe(['mode' => 'fresh', 'passed' => true]);
    } finally {
        $probe->cleanup();
    }
});

it('preserves historical migration records and existing data when the migration path moves into Core', function () {
    $probe = new CentralMigrationProbe;

    try {
        expect($probe->run('upgrade'))->toBe(['mode' => 'upgrade', 'passed' => true]);
    } finally {
        $probe->cleanup();
    }
});

it('rejects central schema or history execution across database scope boundaries', function (string $mode) {
    $probe = new CentralMigrationProbe;

    try {
        expect($probe->run($mode))->toBe(['mode' => $mode, 'passed' => true]);
    } finally {
        $probe->cleanup();
    }
})->with([
    'tenant default after application boot' => 'guard-default',
    'explicit tenant connection with globally registered paths' => 'guard-explicit',
    'explicit central directory with a tenant history connection' => 'guard-path',
    'central credential migration with a tenant history connection' => 'guard-credential',
    'central rollback with a tenant history connection' => 'guard-rollback',
    'central history with a tenant schema connection' => 'guard-schema',
]);
```

## 6. Format and run focused verification

After saving all files, format PHP in the checkout. Do not run migration probes through the development application:

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
git diff --check
```

Create a new disposable testing project after the files are saved and formatted, so its copied source starts clean:

```bash
npm ci
npm run build
step16_project="crownfalcon-step16-$(date +%s)-$$"
step16_compose() {
    docker compose -p "${step16_project:?Missing Step 16 project}" -f docker-compose.testing.yaml "$@"
}
printf 'Step 16 testing project: %s\n' "$step16_project"
step16_compose config --quiet
step16_compose up --build -d --wait --wait-timeout 240
step16_compose run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php --fail-on-skipped
```

Expected: eight cases pass, with no skips: fresh setup; historical upgrade; tenant-default, explicit-tenant, explicit-path, credential-history, rollback-history, and wrong-schema rejections. Success requires actual schema/history/data assertions in each subprocess, not just exit-code assertions. Subprocess assertions do not contribute individually to Pest's parent assertion count; do not infer coverage from that count.

Rerun this focused command after any change to the new tests/helpers/fixtures. Before rerunning after editing host files, refresh only the new files without restarting worker fixtures:

```bash
step16_compose cp plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php app:/var/www/html/plugins/islamdev/core/tests/Helpers/CentralMigrationProbe.php
step16_compose cp plugins/islamdev/core/tests/Helpers/central-migration-boot.php app:/var/www/html/plugins/islamdev/core/tests/Helpers/central-migration-boot.php
step16_compose cp plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php app:/var/www/html/plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php
step16_compose cp plugins/islamdev/core/tests/Fixtures/Migrations/. app:/var/www/html/plugins/islamdev/core/tests/Fixtures/Migrations/
step16_compose run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/Tenancy/CentralMigrationCompatibilityTest.php --fail-on-skipped
```

Once the focused file passes, run existing package-loading and real tenant-provisioning regressions serially:

```bash
step16_compose run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading tests/Feature/TenantInfrastructure/Platform tests/Feature/TenantInfrastructure/Provisioning --fail-on-skipped
```

Expected: all tests pass without skips. Existing tests still prove real tenant creation, tenant-only migrations, repeated provisioning, failure cleanup, central context restoration, and Core boot without database access. A failure in Step 15 behavior stays on the current pair; do not weaken assertions or change production files as part of this testing guide.

After focused checks pass, run the complete suite as the final regression check:

```bash
step16_compose run --rm tests php artisan test --compact --fail-on-skipped
```

Expected: the full serial suite passes without skips. The new test fixtures must also clean up when the new file runs within the complete suite. No browser check is needed for this database-only step.

## 7. Cleanup and review handoff

Normal success or caught PHP failures/timeouts trigger parent cleanup: only its generated databases, the unique root tenant sentinel, the unique wrong-schema Core fixture, and its private `/work` directory are removed. If the entire test container is forcibly killed, retain the disposable project's volumes for diagnosis; removing this project's volumes after diagnosis also removes interrupted-run resources. Never delete databases or roles from another project.

After successful focused and complete-suite checks:

```bash
step16_compose down --volumes --remove-orphans
git diff --check
git status --short
git diff --stat
```

On failure, stop this project's containers without deleting evidence:

```bash
step16_compose down --remove-orphans
```

After diagnosing the failed disposable project, clean only its volumes:

```bash
step16_compose down --volumes --remove-orphans
```

Expected checkout diff: one new Core Feature test, two permanent Core test helpers, seven frozen historical migration fixtures, and two test-only migration templates. New untracked files must be included in the supplied review diff. No production migrations, source, setup/configuration, dependencies, existing tests, playground, or tracking documents change.

Send the test diff, focused eight-case output, existing regression results, full-suite output, and any failure/cleanup observations. Stop for review. Steps 15–16 become a completed pair only after that review and passing required evidence; Step 17 remains unstarted.
