# Step 41 — Switch server context safely in reused workers

Implement the [approved Step 41 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-41--switch-server-context-safely-in-reused-workers) after Step 40. Use the existing Redis queue connections, central tenant registry and Step 37 runtime database resolver. Step 42 owns permanent cross-server worker coverage.

The installed versions are Laravel 13.30.1 and Stancl Tenancy 3.10.1. Stancl registers its processing listener during provider registration and can fail before Core's boot-time guard runs. Register a Core preflight before that listener and let Stancl load the tenant by its stored `tenant_id` on every attempt. Keep Stancl's payload generator and retry, success and terminal-failure listeners. Laravel's `JobAttempted` runs from the worker's `finally` block, including when a processing listener throws. The existing central database configuration continues to own failed-job and batch storage. [Laravel queues](https://laravel.com/framework/docs/13.x/queues)

Apply the following three files together before starting workers with the new code. Keep the Core and legacy job class names and their serialized properties.

## Create `plugins/islamdev/core/src/Tenancy/Bootstrappers/TenantQueueBootstrapper.php`

~~~php
<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy\Bootstrappers;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Queue\Events\JobProcessing;
use LogicException;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;
use Throwable;

final class TenantQueueBootstrapper extends QueueTenancyBootstrapper
{
    public static function __constructStatic(Application $app): void
    {
        $app->make(Dispatcher::class)->listen(JobProcessing::class, static function (JobProcessing $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }

            self::resetTenantContext();

            $tenantId = $event->job->payload()['tenant_id'] ?? null;

            if ($event->connectionName === 'central' && $tenantId !== null) {
                throw new LogicException('A central queue job cannot carry a tenant identifier.');
            }

            if ($event->connectionName === 'tenant' && ! $tenantId) {
                throw new LogicException('A tenant queue job must have a resolvable tenant.');
            }
        });

        parent::__constructStatic($app);
    }

    protected static function initializeTenancyForQueue(mixed $tenantId): void
    {
        try {
            parent::initializeTenancyForQueue($tenantId);
        } catch (Throwable $exception) {
            self::resetTenantContext();

            throw $exception;
        }
    }

    public static function resetTenantContext(): void
    {
        $tenancy = tenancy();

        try {
            if ($tenancy->initialized) {
                $tenancy->end();
            }

            $tenancy->tenant = null;
            $tenancy->getBootstrappersUsing = null;
        } finally {
            app(TenantDatabaseBootstrapper::class)->revert();
        }
    }
}
~~~

## Replace completely `config/tenancy.php`

~~~php
<?php

declare(strict_types=1);

use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Bootstrappers\TenantDatabaseBootstrapper;
use IslamDev\Core\Tenancy\Bootstrappers\TenantQueueBootstrapper;
use IslamDev\Core\Tenancy\Models\Tenant;
use Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\FilesystemTenancyBootstrapper;
use Stancl\Tenancy\Bootstrappers\RedisTenancyBootstrapper;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\TenantDatabaseManagers\MySQLDatabaseManager;
use Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLDatabaseManager;
use Stancl\Tenancy\TenantDatabaseManagers\SQLiteDatabaseManager;
use Stancl\Tenancy\UUIDGenerator;

return [
    'tenant_model' => Tenant::class,
    'id_generator' => UUIDGenerator::class,

    'domain_model' => Domain::class,

    /**
     * The list of domains hosting your central app.
     *
     * Only relevant if you're using the domain or subdomain identification middleware.
     */
    'central_domains' => [
        env('PLATFORM_DOMAIN', 'localhost'),
    ],

    /**
     * Tenancy bootstrappers are executed when tenancy is initialized.
     * Their responsibility is making Laravel features tenant-aware.
     *
     * To configure their behavior, see the config keys below.
     */
    'bootstrappers' => [
        TenantDatabaseBootstrapper::class,
        CacheTenancyBootstrapper::class,
        FilesystemTenancyBootstrapper::class,
        TenantQueueBootstrapper::class,
        RedisTenancyBootstrapper::class, // Note: phpredis is needed
    ],

    /**
     * Database tenancy config. Used by TenantDatabaseBootstrapper.
     */
    'database' => [
        'central_connection' => env('DB_CONNECTION', 'central'),

        /**
         * Connection used as a "template" for the dynamically created tenant database connection.
         * Note: don't name your template connection tenant. That name is reserved by package.
         */
        'template_tenant_connection' => null,

        /**
         * Tenant database names are created like this:
         * prefix + tenant_id + suffix.
         */
        'prefix' => 'tenant',
        'suffix' => '',

        /**
         * TenantDatabaseManagers are classes that handle the creation & deletion of tenant databases.
         */
        'managers' => [
            'sqlite' => SQLiteDatabaseManager::class,
            'mysql' => MySQLDatabaseManager::class,
            'mariadb' => MySQLDatabaseManager::class,
            'pgsql' => PostgreSQLDatabaseManager::class,

        /**
         * Use this database manager for MySQL to have a DB user created for each tenant database.
         * You can customize the grants given to these users by changing the $grants property.
         */
            // 'mysql' => Stancl\Tenancy\TenantDatabaseManagers\PermissionControlledMySQLDatabaseManager::class,

        /**
         * Disable the pgsql manager above, and enable the one below if you
         * want to separate tenant DBs by schemas rather than databases.
         */
            // 'pgsql' => Stancl\Tenancy\TenantDatabaseManagers\PostgreSQLSchemaManager::class, // Separate by schema instead of database
        ],
    ],

    /**
     * Cache tenancy config. Used by CacheTenancyBootstrapper.
     *
     * This works for all Cache facade calls, cache() helper
     * calls and direct calls to injected cache stores.
     *
     * Each key in cache will have a tag applied on it. This tag is used to
     * scope the cache both when writing to it and when reading from it.
     *
     * You can clear cache selectively by specifying the tag.
     */
    'cache' => [
        'tag_base' => 'tenant', // This tag_base, followed by the tenant_id, will form a tag that will be applied on each cache call.
    ],

    /**
     * Filesystem tenancy config. Used by FilesystemTenancyBootstrapper.
     * https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/#filesystem-tenancy-boostrapper.
     */
    'filesystem' => [
        /**
         * Each disk listed in the 'disks' array will be suffixed by the suffix_base, followed by the tenant_id.
         */
        'suffix_base' => 'tenant',
        'disks' => [
            'local',
            // 'public',
            // 's3',
        ],

        /**
         * Use this for local disks.
         *
         * See https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/#filesystem-tenancy-boostrapper
         */
        'root_override' => [
            // Disks whose roots should be overridden after storage_path() is suffixed.
            'local' => '%storage_path%/app/private/',
            // 'public' => '%storage_path%/app/public/',
        ],

        /**
         * Should storage_path() be suffixed.
         *
         * Note: Disabling this will likely break local disk tenancy. Only disable this if you're using an external file storage service like S3.
         *
         * For the vast majority of applications, this feature should be enabled. But in some
         * edge cases, it can cause issues (like using Passport with Vapor - see #196), so
         * you may want to disable this if you are experiencing these edge case issues.
         */
        'suffix_storage_path' => true,

        /**
         * By default, asset() calls are made multi-tenant too. You can use global_asset() and mix()
         * for global, non-tenant-specific assets. However, you might have some issues when using
         * packages that use asset() calls inside the tenant app. To avoid such issues, you can
         * disable asset() helper tenancy and explicitly use tenant_asset() calls in places
         * where you want to use tenant-specific assets (product images, avatars, etc).
         */
        'asset_helper_tenancy' => false,
    ],

    /**
     * Redis tenancy config. Used by RedisTenancyBootstrapper.
     *
     * Note: You need phpredis to use Redis tenancy.
     *
     * Note: You don't need to use this if you're using Redis only for cache.
     * Redis tenancy is only relevant if you're making direct Redis calls,
     * either using the Redis facade or by injecting it as a dependency.
     */
    'redis' => [
        'prefix_base' => 'crownfalcon:tenant:', // Each key in Redis will be prepended by this prefix_base, followed by the tenant id.
        'prefixed_connections' => [ // Redis connections whose keys are prefixed, to separate one tenant's keys from another.
            // 'default',
            'sessions',
        ],
    ],

    /**
     * Features are classes that provide additional functionality
     * not needed for tenancy to be bootstrapped. They are run
     * regardless of whether tenancy has been initialized.
     *
     * See the documentation page for each class to
     * understand which ones you want to enable.
     */
    'features' => [
        // Stancl\Tenancy\Features\UserImpersonation::class,
        // Stancl\Tenancy\Features\TelescopeTags::class,
        // Stancl\Tenancy\Features\UniversalRoutes::class,
        // Stancl\Tenancy\Features\TenantConfig::class, // https://tenancyforlaravel.com/docs/v3/features/tenant-config
        // Stancl\Tenancy\Features\CrossDomainRedirect::class, // https://tenancyforlaravel.com/docs/v3/features/cross-domain-redirect
        // Stancl\Tenancy\Features\ViteBundler::class,
    ],

    /**
     * Should tenancy routes be registered.
     *
     * Tenancy routes include tenant asset routes. By default, this route is
     * enabled. But it may be useful to disable them if you use external
     * storage (e.g. S3 / Dropbox) or have a custom asset controller.
     */
    'routes' => false,

    /**
     * Parameters used by the tenants:migrate command.
     */
    'migration_parameters' => [
        '--force' => true, // This needs to be true to run migrations in production.
        '--path' => [CoreServiceProvider::tenantMigrationPath()],
        '--realpath' => true,
    ],

    /**
     * Parameters used by the tenants:seed command.
     */
    'seeder_parameters' => [
        '--class' => 'DatabaseSeeder', // root seeder class
        // '--force' => true, // This needs to be true to seed tenant databases in production
    ],
];
~~~

## Replace completely `plugins/islamdev/core/src/Tenancy/Providers/TenancyServiceProvider.php`

~~~php
<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy\Providers;

use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tenancy\Bootstrappers\TenantQueueBootstrapper;
use LogicException;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events\SyncedResourceSaved;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Listeners\UpdateSyncedResource;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

class TenancyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // CreateLocalTenant provisions and checks the database before saving the tenant.
        Event::listen(TenantCreated::class, JobPipeline::make([])
            ->send(fn (TenantCreated $event) => $event->tenant)
            ->shouldBeQueued(false)
            ->toListener());
        Event::listen(SyncedResourceSaved::class, UpdateSyncedResource::class);

        $this->bootQueue();
    }

    protected function bootQueue(): void
    {
        Queue::createPayloadUsing(function (string $connection): array {
            if ($connection === 'tenant' && ! tenancy()->initialized) {
                throw new LogicException('Initialize tenancy before dispatching to the tenant queue.');
            }

            return [];
        });

        Queue::before(function (JobProcessing $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }

            app(LocaleContext::class)->reset();

            if ($event->connectionName === 'tenant' && ! tenancy()->initialized) {
                throw new LogicException('A tenant queue job must have a resolvable tenant.');
            }
        });

        Event::listen(JobAttempted::class, function (JobAttempted $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }

            try {
                TenantQueueBootstrapper::resetTenantContext();
            } finally {
                try {
                    DomainTenantResolver::$currentDomain = null;
                    app('session')->forgetDrivers();
                    app()->forgetInstance('session.store');
                    Session::clearResolvedInstance('session');
                    Auth::forgetGuards();
                } finally {
                    app(LocaleContext::class)->reset();
                }
            }
        });
    }
}
~~~

The preflight ends any previous context before Stancl reads the registry. This also prevents Stancl's same-tenant shortcut from reusing an old registry model. The initializer clears partially established tenancy before Laravel handles the exception. The final attempt hook purges the dynamic connection and both connection variants even when the database bootstrapper did not complete. Central jobs with a conflicting tenant identifier fail before initialization. Normal central dispatch already omits that identifier.

## Update `CODEBASE_MAP.json`

Add this file entry to the top-level object.

~~~json
{
  "plugins/islamdev/core/src/Tenancy/Bootstrappers/TenantQueueBootstrapper.php": {
    "summary": "Starts named queue attempts from central context, delegates fresh tenant initialization to Stancl, and clears partial tenancy and cached tenant connections.",
    "namespace": "IslamDev\\Core\\Tenancy\\Bootstrappers",
    "classes": [
      {
        "name": "TenantQueueBootstrapper",
        "kind": "class",
        "final": true,
        "extends": "QueueTenancyBootstrapper",
        "methods": [
          {
            "name": "__constructStatic",
            "visibility": "public",
            "static": true,
            "parameters": [{"name": "app", "type": "Application"}],
            "returns": "void"
          },
          {
            "name": "initializeTenancyForQueue",
            "visibility": "protected",
            "static": true,
            "parameters": [{"name": "tenantId", "type": "mixed"}],
            "returns": "void"
          },
          {
            "name": "resetTenantContext",
            "visibility": "public",
            "static": true,
            "returns": "void"
          }
        ]
      }
    ]
  }
}
~~~

Set the existing `config/tenancy.php` summary to “Core tenant model, placement-aware database and queue bootstrappers, Stancl isolation settings, and tenant migration parameters.” Set the existing `plugins/islamdev/core/src/Tenancy/Providers/TenancyServiceProvider.php` summary to “Registers tenancy events and named queue payload checks, locale reset, and end-of-attempt context cleanup.” Keep their existing declaration metadata and unrelated entries.

~~~bash
python3 - <<'PYTHON'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for key, value in pairs:
        assert key not in result, key
        result[key] = value
    return result

entries = json.loads(Path("CODEBASE_MAP.json").read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for key, metadata in entries.items():
    path = PurePosixPath(key)
    assert key == path.as_posix() and not path.is_absolute(), key
    assert ".." not in path.parts and chr(92) not in key, key
    assert Path(key).is_file() and isinstance(metadata, dict), key
PYTHON
~~~

## Format and prepare verification

From the repository root, use PHP 8.4, installed Composer dependencies, Node, Docker Compose and the normal local environment file.

~~~bash
vendor/bin/pint --dirty --format agent
php -l config/tenancy.php
php -l plugins/islamdev/core/src/Tenancy/Bootstrappers/TenantQueueBootstrapper.php
php -l plugins/islamdev/core/src/Tenancy/Providers/TenancyServiceProvider.php
npm ci && npm run build
~~~

## Verify one reused worker against both PostgreSQL servers

Back up the current playground before replacing it. Run the backup and the subsequent verification block from the same shell at the repository root.

~~~bash
export step41_playground_backup="$(mktemp -t crownfalcon-step41-playground.XXXXXXXX)"
cp -p playground.php "${step41_playground_backup:?}"
cmp playground.php "$step41_playground_backup"
printf 'Playground backup %s\n' "$step41_playground_backup"
~~~

### Temporarily replace `playground.php` completely

The probe uses one Laravel worker instance and real Redis jobs. It calls the worker's single-job loop against the connection for each job, so both named connections are exercised in the same PHP process. Each attempt deliberately opens the tenant read and write variants before the existing probe job executes.

~~~php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\QueueProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Database\Models\Domain;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function provisionStep41Tenant(TenantFixtures $fixtures, string $server): Tenant
{
    $label = ProvisioningProbe::label();
    Assert::assertFalse(Domain::query()->where('domain', $label)->exists());
    $status = Artisan::call('tenants:create-local', [
        'subdomain' => $label,
        '--server' => $server,
        '--no-interaction' => true,
    ]);
    $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
    if ($tenant instanceof Tenant) {
        $fixtures->remember($tenant);
    }

    Assert::assertSame(0, $status);
    Assert::assertInstanceOf(Tenant::class, $tenant);
    Assert::assertSame($server, $tenant->serverId());

    return $tenant;
}

$fixtures = new TenantFixtures;
$probe = null;

try {
    $primary = provisionStep41Tenant($fixtures, 'primary');
    $secondary = provisionStep41Tenant($fixtures, 'secondary');
    $probe = new QueueProbe([$primary, $secondary]);
    $sequence = [
        [$primary, 'tenant', 1],
        [$secondary, 'tenant', 2],
        [$secondary, 'central', 3],
        [$primary, 'tenant', 4],
        [$secondary, 'tenant', 5],
        [$primary, 'central', 6],
    ];

    foreach ($sequence as [$tenant, $connection, $record]) {
        $probe->dispatch($tenant, $connection, $record);
    }

    $starts = [];
    $attempts = [];
    Event::listen(JobProcessing::class, function (JobProcessing $event) use (&$starts): void {
        if ($event->connectionName === 'tenant') {
            DB::connection('tenant::read')->selectOne('SELECT 1');
            DB::connection('tenant::write')->selectOne('SELECT 1');
        }

        $identity = DB::selectOne('SELECT current_database() AS database_name, current_user AS username');
        $starts[] = [
            'database' => $identity->database_name,
            'username' => $identity->username,
        ];
    });
    Event::listen(JobAttempted::class, function (JobAttempted $event) use (&$attempts): void {
        $attempts[] = [
            'pid' => getmypid(),
            'succeeded' => $event->exception === null,
            'restored' => ! tenancy()->initialized
                && tenancy()->tenant === null
                && tenancy()->getBootstrappersUsing === null
                && DB::getDefaultConnection() === 'central'
                && config('database.connections.tenant') === null
                && array_intersect(['tenant', 'tenant::read', 'tenant::write'], array_keys(DB::getConnections())) === [],
        ];
    });

    $worker = app('queue.worker');
    $options = new WorkerOptions(sleep: 0, maxTries: 1);

    foreach ($sequence as $index => [$tenant, $connection, $record]) {
        $worker->runNextJob($connection, $probe->queues[$connection], $options);
        Assert::assertCount($index + 1, $attempts);
        Assert::assertTrue($attempts[$index]['succeeded']);
        Assert::assertTrue($attempts[$index]['restored']);

        $expectedTenant = $connection === 'tenant' ? $tenant : null;
        Assert::assertSame([
            'database' => $expectedTenant?->tenancy_db_name ?? config('database.connections.central.database'),
            'username' => $expectedTenant?->tenancy_db_username ?? config('database.connections.central.username'),
        ], $starts[$index]);

        printf("%d %s pid=%d restored\n", $record, $expectedTenant?->serverId() ?? 'central', $attempts[$index]['pid']);
    }

    $workerIdentities = [];
    foreach ([[$primary, [1, 4]], [$secondary, [2, 5]], [null, [3, 6]]] as [$tenant, $expectedRecords]) {
        $rows = $probe->rows($tenant);
        Assert::assertSame($expectedRecords, array_map('intval', array_column($rows, 'id')));
        foreach ($rows as $row) {
            Assert::assertSame($tenant?->id ?? 'central', $row['marker']);
            Assert::assertSame(1, (int) $row['attempts']);
            $workerIdentities[] = $row['worker'];
        }
    }

    Assert::assertCount(1, array_unique($workerIdentities));
    Assert::assertCount(1, array_unique(array_column($attempts, 'pid')));
    Assert::assertCount(0, $probe->failed());

    foreach ($probe->queues as $connection => $queue) {
        Assert::assertSame(0, Queue::connection($connection)->size($queue));
    }

    echo "PASS: one worker switched database servers and restored central context after six attempts\n";
} finally {
    try {
        $probe?->cleanup();
    } finally {
        $fixtures->cleanup();
    }
}
~~~

### Run the focused checks and playground

The first command exercises ownership, queue isolation, retries, initialization failures, worker restart and historical serialized commands. The second covers locale lifecycle. Both must pass with zero skips. The playground must exit zero and print `primary → secondary → central → primary → secondary → central` as six observations with the same PID and a restored context after each attempt, followed by the PASS message.

The shell restores the playground and removes only this project's containers, networks and volumes on success or failure. If the shell is forcibly terminated, restore from the printed backup path using `cp -p "$step41_playground_backup" playground.php`, then run `docker compose -p "<printed disposable project>" -f docker-compose.testing.yaml down --volumes --remove-orphans` with the exact project printed by the block. A fresh project copies the restored source for the final regression.

~~~bash
bash <<'BASH'
set -euo pipefail
: "${step41_playground_backup:?Set the playground backup before running verification}"
test -f "$step41_playground_backup"
project="crownfalcon-step41-$(date +%s)-$$"
test_path=plugins/islamdev/core/tests/Feature

compose() {
    docker compose -p "${project:?}" -f docker-compose.testing.yaml "$@"
}

restore_playground() {
    cp -p "$step41_playground_backup" playground.php &&
        cmp playground.php "$step41_playground_backup" &&
        rm "$step41_playground_backup"
}

cleanup() {
    result=$?
    trap - EXIT
    restore_playground || result=1
    compose down --volumes --remove-orphans || result=1
    exit "$result"
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
printf 'Disposable project %s\n' "$project"
compose config --quiet
compose up --build -d --wait --wait-timeout 240 app nginx worker-central worker-tenant

compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/Tenancy/Queues" < /dev/null
compose run --rm -T tests vendor/bin/pest --compact --fail-on-skipped \
    "$test_path/Localization/LocaleLifecycleTest.php" < /dev/null
compose run --rm -T tests php playground.php < /dev/null

compose down --volumes --remove-orphans
test -z "$(docker ps -aq --filter "label=com.docker.compose.project=$project")"
test -z "$(docker volume ls -q --filter "label=com.docker.compose.project=$project")"
test -z "$(docker network ls -q --filter "label=com.docker.compose.project=$project")"
restore_playground
trap - EXIT INT TERM
printf 'PASS: playground restored and disposable project removed\n'
BASH
~~~

Run the infrastructure lifecycle and full serial regression in a fresh disposable project. Expect zero skips and the infrastructure completion message. If it retains a failed project, use the cleanup command it prints for that project.

~~~bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
~~~

## Review handoff

Provide the three production file changes, map updates, formatting and lint output, focused and full regression counts, six worker observations and cleanup confirmation. After deploying the verified changes, restart both long-lived worker services so they load the updated bootstrapper. Keep Step 41 current until its diff and acceptance evidence are reviewed.
