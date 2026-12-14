# Step 15 — Move central migrations into Core

Status: instructions only; implementation and verification pending.

Prerequisite: Step 14 completed. Scope: [Step 15](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-15--move-central-migrations-into-core). Apply this guide manually under the [shared workflow](../../docs/my%20ai%20assisted%20workflow.md). Do not advance tracking files. Permanent compatibility tests belong to Step 16; moving tenant migration paths belongs to Step 17.

## 1. Scope and verified references

Move the seven root PHP migrations into `plugins/islamdev/core/database/migrations/central/`, preserving their names and contents. Keep the shared User model, existing schemas and migration records, the root tenant placeholder, Stancl configuration, and provisioning path unchanged. Add central migration registration and a small execution-time listener. Update Composer setup commands and the existing infrastructure discovery check. No dependencies change.

Installed versions inspected: Laravel 13.30.1, Spatie Laravel Package Tools 1.93.3, Stancl Tenancy 3.10.1, Spatie Permission 8.3.0, Pest 5.1.3. `.ai/rules/` is absent. Follow the Laravel best-practices and testing-best-practices skills.

References inspected:

- Aureus provider at revision `83c3679eaa1f63aa4f211811a51d6dfb3b19bc8d`: [package migration loading](https://github.com/aureuserp/aureuserp/blob/83c3679eaa1f63aa4f211811a51d6dfb3b19bc8d/plugins/webkul/plugin-manager/src/PackageServiceProvider.php). Its Core packages load package migrations without optional installation gates. Adapt package ownership and loading; do not copy timestamp-changing publication, installed-state queries, company setup, or its custom provider lifecycle.
- [Aureus plugin structure](https://devdocs.aureuserp.com/master/plugins/introduction.html) and [installation behavior](https://devdocs.aureuserp.com/master/installation/installation.html). CrownFalcon retains its existing explicit startup migration/manual-seeding arrangement.
- [Stancl v3 migration paths](https://tenancyforlaravel.com/docs/v3/migrations/) and [commands](https://tenancyforlaravel.com/docs/v3/console-commands/). The documentation's `--paths` wording is inconsistent with the installed [v3.10.1 configuration](https://github.com/archtechx/tenancy/blob/v3.10.1/assets/config.php), which uses `--path` and `--realpath`. Keep the existing tenant settings.
- [Stancl database bootstrapper](https://tenancyforlaravel.com/docs/v3/tenancy-bootstrappers/): initializing tenancy changes the default connection. A registered migration directory does not enforce a database boundary.
- Installed Laravel `ServiceProvider::loadMigrationsFrom`, `Migrator::runMigration`, `Migrator::runUp/runDown`, and migration command path selection were inspected after Boost documentation search. `MigrationStarted` fires before actual `up`/`down` execution and before history insertion/deletion. The listener checks both the migrator's history connection and the migration's schema connection, including migrations that explicitly declare `central`.

Use native `loadMigrationsFrom()` on the concrete Core provider, with only the central directory. This preserves ordinary `migrate`/`migrate:status` discovery without publishing or renaming historical files. Register the listener unconditionally so it also protects programmatic migration calls in an already-booted application after a tenant switch. It performs no database query during provider boot. Explicit tenant paths bypass the global migration path list, preserving the existing provisioning command and Stancl tenant runner.

The listener guards real migration methods. It does not authorize destructive maintenance commands or protect an earlier `db:wipe` in `migrate:fresh`; neither fresh nor refresh is an upgrade strategy. SQL preview with `--pretend` does not dispatch `MigrationStarted` and is not evidence of the guard working.

## 2. Prepare a pre-move upgrade fixture before editing

Use one host shell for the commands in this guide. Start with the current, pre-move source. The main `.env` must already be initialized through normal development setup; do not print or replace it. Preserve unrelated edits.

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
composer show --direct
npm ci
npm run build
step15_project="crownfalcon-step15-$(date +%s)-$$"
step15_backup="$(mktemp -d /tmp/crownfalcon-step15.XXXXXX)"
cp playground.php "$step15_backup/playground.php"
mkdir "$step15_backup/migrations"
cp database/migrations/*.php "$step15_backup/migrations/"
step15_compose() {
    docker compose -p "${step15_project:?Missing Step 15 project}" -f docker-compose.testing.yaml "$@"
}
printf 'Upgrade project: %s\nBackup: %s\n' "$step15_project" "$step15_backup"
step15_compose config --quiet
step15_compose up --build -d --wait --wait-timeout 240
step15_compose exec -T --user www-data app php tests/Support/infrastructure-check.php prepare
step15_compose exec -T --user www-data app php artisan migrate:status --database=central --no-interaction
```

Expected: `prepare` succeeds, all seven historical migration names are applied, and the existing helper records users, tenants, migration history, stored data, and queued jobs for its later verification. Workers stay behind the existing startup gate. Keep these volumes until Section 6 passes. If any command fails, stop implementation, retain the named project for diagnosis, and use Section 8 to restore the playground if it was replaced.

## 3. Move historical files

Run these moves on the host checkout. They preserve local source contents as well as historical identities; do not generate new migrations or alter the central database's `migrations` rows.

```bash
mv database/migrations/0001_01_01_000000_create_users_table.php plugins/islamdev/core/database/migrations/central/0001_01_01_000000_create_users_table.php
mv database/migrations/0001_01_01_000001_create_cache_table.php plugins/islamdev/core/database/migrations/central/0001_01_01_000001_create_cache_table.php
mv database/migrations/0001_01_01_000002_create_jobs_table.php plugins/islamdev/core/database/migrations/central/0001_01_01_000002_create_jobs_table.php
mv database/migrations/2019_09_15_000010_create_tenants_table.php plugins/islamdev/core/database/migrations/central/2019_09_15_000010_create_tenants_table.php
mv database/migrations/2019_09_15_000020_create_domains_table.php plugins/islamdev/core/database/migrations/central/2019_09_15_000020_create_domains_table.php
mv database/migrations/2026_09_07_090946_create_permission_tables.php plugins/islamdev/core/database/migrations/central/2026_09_07_090946_create_permission_tables.php
mv database/migrations/2026_09_14_105556_add_database_credentials_to_tenants_table.php plugins/islamdev/core/database/migrations/central/2026_09_14_105556_add_database_credentials_to_tenants_table.php
```

All seven files are central-owned, including tenant/domain registry tables. Keep the existing `.gitkeep` files. The following are the complete destination contents from the inspected repository; moving the files is sufficient. If your source differs, preserve the source and resolve that difference before proceeding.

**Move unchanged** `database/migrations/0001_01_01_000000_create_users_table.php` → `plugins/islamdev/core/database/migrations/central/0001_01_01_000000_create_users_table.php`:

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

**Move unchanged** `database/migrations/0001_01_01_000001_create_cache_table.php` → `plugins/islamdev/core/database/migrations/central/0001_01_01_000001_create_cache_table.php`:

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

**Move unchanged** `database/migrations/0001_01_01_000002_create_jobs_table.php` → `plugins/islamdev/core/database/migrations/central/0001_01_01_000002_create_jobs_table.php`:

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

**Move unchanged** `database/migrations/2019_09_15_000010_create_tenants_table.php` → `plugins/islamdev/core/database/migrations/central/2019_09_15_000010_create_tenants_table.php`:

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

**Move unchanged** `database/migrations/2019_09_15_000020_create_domains_table.php` → `plugins/islamdev/core/database/migrations/central/2019_09_15_000020_create_domains_table.php`:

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

**Move unchanged** `database/migrations/2026_09_07_090946_create_permission_tables.php` → `plugins/islamdev/core/database/migrations/central/2026_09_07_090946_create_permission_tables.php`:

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

**Move unchanged** `database/migrations/2026_09_14_105556_add_database_credentials_to_tenants_table.php` → `plugins/islamdev/core/database/migrations/central/2026_09_14_105556_add_database_credentials_to_tenants_table.php`:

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

## 4. Register and protect central migrations

With the existing development app container running, inspect the generator options and generate the listener class. These commands generate a class only; do not run migrations against development data as verification.

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class EnsureCentralMigrationConnection --no-interaction
mv app/EnsureCentralMigrationConnection.php plugins/islamdev/core/src/Tenancy/Listeners/EnsureCentralMigrationConnection.php
```

**Replace** `plugins/islamdev/core/src/Tenancy/Listeners/EnsureCentralMigrationConnection.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tenancy\Listeners;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Migrations\Migrator;
use IslamDev\Core\CoreServiceProvider;
use LogicException;
use ReflectionClass;

final class EnsureCentralMigrationConnection {
    public function __construct(
        private DatabaseManager $database,
        private Migrator $migrator,
    ) {}

    public function handle(MigrationStarted $event): void {
        $file = (new ReflectionClass($event->migration))->getFileName();
        $centralPath = realpath(CoreServiceProvider::centralMigrationPath());

        if ($file === false || $centralPath === false || ! str_starts_with($file, $centralPath . DIRECTORY_SEPARATOR)) {
            return;
        }

        $centralConnection = config('tenancy.database.central_connection');
        $repositoryConnection = $this->migrator->getConnection() ?? $this->database->getDefaultConnection();
        $migrationConnection = $event->migration->getConnection() ?? $repositoryConnection;

        if (! is_string($centralConnection) || $centralConnection === ''
            || $repositoryConnection !== $centralConnection
            || $migrationConnection !== $centralConnection) {
            throw new LogicException('Core central migrations require the central connection for both schema execution and migration history.');
        }
    }
}
```

**Replace** `plugins/islamdev/core/src/CoreServiceProvider.php` with these complete contents:

```php
<?php

namespace IslamDev\Core;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Localization\Services\FilamentLocaleDirection;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Tenancy\Listeners\EnsureCentralMigrationConnection;
use Override;
use Spatie\LaravelPackageTools\Package;

class CoreServiceProvider extends PackageServiceProvider {
    public const string NAME = 'core';

    public static function centralMigrationPath(): string {
        return dirname(__DIR__) . '/database/migrations/central';
    }

    public function configurePackage(Package $package): void {
        $package->name(self::NAME)->hasTranslations()->hasViews();
    }

    #[Override]
    public function packageRegistered(): void {
        parent::packageRegistered();

        $this->app->singleton(LocaleContext::class, fn(): LocaleContext => new LocaleContext(
            $this->app,
            $this->app->make(LocaleResolver::class),
            config('app.locale'),
        ));
    }

    #[Override]
    public function bootingPackage(): void {
        parent::bootingPackage();

        $this->loadMigrationsFrom(self::centralMigrationPath());
        Event::listen(MigrationStarted::class, EnsureCentralMigrationConnection::class);

        LocaleConfiguration::validate(
            config('app.supported_locales'),
            config('app.locale'),
            config('app.fallback_locale'),
        );

        $this->app->make(LocaleContext::class);

        Event::listen(LocaleUpdated::class, function (LocaleUpdated $event): void {
            $this->app->make(FilamentLocaleDirection::class)->synchronize($event->locale);
        });

        $this->app->make(FilamentLocaleDirection::class)->synchronize($this->app->getLocale());

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn(): string => view('core::components.presentation-styles')->render(),
        );
    }
}
```

## 5. Update setup and existing infrastructure discovery

Docker startup already runs `php artisan migrate --database=central --no-interaction`; keep `docker/php/entrypoint.sh` unchanged. The registered Core path makes that command discover the moved files. Root test setup already selects `central` and also remains unchanged.

The two existing Composer migration invocations below now explicitly select `central`. All other Composer configuration is retained. This requires no dependency update or lock-file regeneration.

**Replace** `composer.json` with these complete contents:

```json
{
    "$schema": "https://getcomposer.org/schema.json",
    "name": "laravel/laravel",
    "type": "project",
    "description": "The skeleton application for the Laravel framework.",
    "keywords": [
        "laravel",
        "framework"
    ],
    "license": "MIT",
    "require": {
        "php": "^8.3",
        "filament/filament": "^5.0",
        "laravel/framework": "^13.17",
        "laravel/tinker": "^3.0",
        "livewire/livewire": "^4.4",
        "spatie/laravel-package-tools": "^1.93",
        "spatie/laravel-permission": "^8.3",
        "stancl/tenancy": "^3.10",
        "wikimedia/composer-merge-plugin": "^2.1"
    },
    "require-dev": {
        "barryvdh/laravel-ide-helper": "^3.7",
        "fakerphp/faker": "^1.23",
        "laravel/boost": "^2.7",
        "laravel/pail": "^1.2.5",
        "laravel/pao": "^1.0.6",
        "laravel/pint": "^1.27",
        "mockery/mockery": "^1.6",
        "nunomaduro/collision": "^8.6",
        "pestphp/pest": "^5.1",
        "pestphp/pest-plugin-laravel": "^5.0"
    },
    "autoload": {
        "files": [
            "app/helpers.php"
        ],
        "psr-4": {
            "App\\": "app/",
            "Database\\Factories\\": "database/factories/",
            "Database\\Seeders\\": "database/seeders/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "Tests\\": "tests/"
        }
    },
    "scripts": {
        "setup": [
            "composer install",
            "@php -r \"file_exists('.env') || copy('.env.example', '.env');\"",
            "@php artisan key:generate",
            "@php artisan migrate --database=central --force --no-interaction",
            "npm install --ignore-scripts",
            "npm run build"
        ],
        "dev": [
            "Composer\\Config::disableProcessTimeout",
            "@php artisan dev"
        ],
        "test": [
            "@php artisan config:clear --ansi @no_additional_args",
            "@php artisan test"
        ],
        "post-autoload-dump": [
            "Illuminate\\Foundation\\ComposerScripts::postAutoloadDump",
            "@php artisan package:discover --ansi",
            "@php artisan filament:upgrade"
        ],
        "post-update-cmd": [
            "@php artisan vendor:publish --tag=laravel-assets --ansi --force"
        ],
        "post-root-package-install": [
            "@php -r \"file_exists('.env') || copy('.env.example', '.env');\""
        ],
        "post-create-project-cmd": [
            "@php artisan key:generate --ansi",
            "@php -r \"file_exists('database/database.sqlite') || touch('database/database.sqlite');\"",
            "@php artisan migrate --database=central --graceful --ansi --no-interaction"
        ],
        "pre-package-uninstall": [
            "Illuminate\\Foundation\\ComposerScripts::prePackageUninstall"
        ]
    },
    "extra": {
        "laravel": {
            "dont-discover": []
        },
        "merge-plugin": {
            "include": [
                "plugins/*/*/composer.json"
            ],
            "recurse": false,
            "replace": false,
            "ignore-duplicates": false,
            "merge-dev": true,
            "merge-extra": false,
            "merge-scripts": false
        }
    },
    "config": {
        "optimize-autoloader": true,
        "preferred-install": "dist",
        "sort-packages": true,
        "allow-plugins": {
            "pestphp/pest-plugin": true,
            "php-http/discovery": true,
            "wikimedia/composer-merge-plugin": true
        }
    },
    "minimum-stability": "stable",
    "prefer-stable": true
}
```

The existing infrastructure helper must inspect the registered package paths as well as the root path. Its nonempty seven-file assertion prevents an empty root directory from producing a misleading passing check. Existing persistence, worker and failure checks remain intact.

**Replace** `tests/Support/infrastructure-check.php` with these complete contents:

```php
<?php

use App\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\CoreServiceProvider;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\Support\NginxProbe;
use Tests\Support\ProvisioningProbe;
use Tests\Support\QueueProbe;
use Tests\Support\TenantFixtures;

require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$phase = $argv[1] ?? '';
$statePath = '/work/step12.json';

function step12Within(?Tenant $tenant, callable $callback): mixed
{
    tenancy()->end();
    try {
        if ($tenant !== null) {
            tenancy()->initialize($tenant);
        }

        return $callback();
    } finally {
        tenancy()->end();
    }
}

function step12Paused(): void
{
    QueueProbe::waitUntil(
        fn (): bool => is_file('/work/worker-central-paused') && is_file('/work/worker-tenant-paused'),
        'Both Compose workers must be paused.',
    );
    Assert::assertFileDoesNotExist('/work/step11-workers-enabled');
}

if ($phase === 'failure') {
    Assert::assertFalse(@fsockopen('127.0.0.1', 9000, timeout: 2));
    $process = new Process(['app-entrypoint', 'php-fpm'], base_path(), [
        'DB_PASSWORD' => 'step12-intentionally-invalid-password',
    ], timeout: 120);
    $process->run();
    Assert::assertFalse($process->isSuccessful(), 'Invalid credentials must stop app startup.');
    Assert::assertStringContainsString('SQLSTATE', $process->getOutput().$process->getErrorOutput());
    Assert::assertFalse(@fsockopen('127.0.0.1', 9000, timeout: 2), 'PHP-FPM must not serve after initialization fails.');
    echo "PASS: initialization failure prevents PHP-FPM readiness\n";
    exit(0);
}

if ($phase === 'prepare') {
    Assert::assertFileDoesNotExist($statePath, 'Use a fresh disposable project.');
    step12Paused();
    $migrator = app('migrator');
    Assert::assertContains(CoreServiceProvider::centralMigrationPath(), $migrator->paths());
    $files = $migrator->getMigrationFiles([
        ...$migrator->paths(),
        database_path('migrations'),
    ]);
    Assert::assertCount(7, $files, 'Expected the seven historical central migrations.');
    $ran = $migrator->getRepository()->getRan();
    Assert::assertNotEmpty($ran);
    Assert::assertSame([], array_values(array_diff(array_keys($files), $ran)), 'Startup left pending central migrations.');
    Assert::assertSame(0, DB::table('users')->count(), 'Startup must not seed users.');
    Assert::assertSame(0, Artisan::call('db:seed', ['--no-interaction' => true]));
    Assert::assertSame(1, DB::table('users')->where('email', 'admin@gmail.com')->count());
    echo "PASS: automatic central migrations and manual seeding\n";

    $fixtures = new TenantFixtures;
    $tenants = [$fixtures->create(), $fixtures->create()];
    $probe = new QueueProbe($tenants, defaultQueues: true);
    $run = $probe->run;
    $registry = ProvisioningProbe::snapshot();
    foreach ([null, ...$tenants] as $tenant) {
        $marker = $tenant?->id ?? 'central';
        ProvisioningProbe::connect($tenant)->prepare('INSERT INTO "'.$run.'" (id, marker) VALUES (0, ?)')->execute([$marker]);
        step12Within($tenant, function () use ($run, $marker): void {
            Redis::connection('sessions')->set($run, $marker);
        });
        if ($tenant !== null) {
            Assert::assertSame(0, Artisan::call('tenants:create-local', [
                'subdomain' => $tenant->domains()->value('domain'), '--no-interaction' => true,
            ]));
        }
        Assert::assertSame($marker, ProvisioningProbe::connect($tenant)->query('SELECT marker FROM "'.$run.'" WHERE id = 0')->fetchColumn());
        $probe->dispatch($tenant, $tenant === null ? 'central' : 'tenant', 1);
    }
    Assert::assertSame($registry, ProvisioningProbe::snapshot(), 'Healthy repeat creation changed registry or resources.');
    $state = ['run' => $run, 'tenants' => array_map(fn (Tenant $tenant): string => $tenant->id, $tenants), 'registry' => $registry, 'migrations' => $ran];
    Assert::assertNotFalse(file_put_contents($statePath, json_encode($state, JSON_THROW_ON_ERROR)));
    Assert::assertSame(1, Queue::connection('central')->size('platform'));
    Assert::assertSame(2, Queue::connection('tenant')->size('tenants'));
    echo "PASS: two tenants, repeat creation, database/Redis/private-file markers and pending jobs prepared\n";
    exit(0);
}

if ($phase !== 'verify') {
    throw new RuntimeException('Use prepare, verify, or failure.');
}

step12Paused();
$state = json_decode(file_get_contents($statePath), true, flags: JSON_THROW_ON_ERROR);
$run = $state['run'];
Assert::assertMatchesRegularExpression('/\Astep11_[a-f0-9]{12}\z/', $run);
$tenants = array_map(fn (string $id): Tenant => Tenant::findOrFail($id), $state['tenants']);
Assert::assertSame($state['registry'], ProvisioningProbe::snapshot());
Assert::assertSame($state['migrations'], app('migrator')->getRepository()->getRan());
Assert::assertSame(1, DB::table('users')->where('email', 'admin@gmail.com')->count());
NginxProbe::ready();
foreach ([null, ...$tenants] as $tenant) {
    $marker = $tenant?->id ?? 'central';
    Assert::assertSame($marker, ProvisioningProbe::connect($tenant)->query('SELECT marker FROM "'.$run.'" WHERE id = 0')->fetchColumn());
    step12Within($tenant, function () use ($run, $marker): void {
        Assert::assertSame($marker, Cache::get($run));
        Assert::assertSame($marker, Redis::connection('sessions')->get($run));
        Assert::assertSame($marker, Storage::disk('local')->get($run.'/seed.txt'));
    });
    $host = ($tenant === null ? '' : $tenant->domains()->value('domain').'.').config('domains.platform');
    $response = NginxProbe::request($host, $tenant === null ? '/up' : '/test/context');
    Assert::assertSame(200, $response->status(), $host);
    if ($tenant !== null) {
        Assert::assertSame($tenant->id, $response->json('tenant_id'));
        Assert::assertSame($tenant->tenancy_db_name, $response->json('database'));
    }
}
Assert::assertSame(1, Queue::connection('central')->size('platform'));
Assert::assertSame(2, Queue::connection('tenant')->size('tenants'));
echo "PASS: PostgreSQL, Redis, private files and pending jobs survived container recreation\n";

try {
    touch('/work/step11-workers-enabled');
    QueueProbe::waitUntil(function () use ($run, $tenants): bool {
        foreach ([null, ...$tenants] as $tenant) {
            if ((int) ProvisioningProbe::connect($tenant)->query('SELECT count(*) FROM "'.$run.'" WHERE id = 1')->fetchColumn() !== 1) {
                return false;
            }
        }

        return true;
    }, 'Recreated workers did not process all persisted jobs.');
    foreach ([null, ...$tenants] as $tenant) {
        $row = ProvisioningProbe::connect($tenant)->query('SELECT * FROM "'.$run.'" WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        Assert::assertSame($tenant?->id ?? 'central', $row['marker']);
        Assert::assertSame($tenant?->tenancy_db_name ?? config('database.connections.central.database'), $row['database_name']);
        Assert::assertSame(1, (int) $row['attempts']);
    }
    QueueProbe::waitUntil(fn (): bool => Queue::connection('central')->size('platform') === 0 && Queue::connection('tenant')->size('tenants') === 0, 'Queues did not drain.');
    Assert::assertSame(0, DB::table('failed_jobs')->where('payload', 'like', '%'.$run.'%')->count());
    echo "PASS: recreated Compose workers processed persisted platform and tenant jobs in their own contexts\n";
} finally {
    if (is_file('/work/step11-workers-enabled')) {
        unlink('/work/step11-workers-enabled');
    }
    Cache::forever('illuminate:queue:restart', 'step12-stop-'.bin2hex(random_bytes(6)));
    step12Paused();
}
```

Format new/modified PHP and validate Composer. Preserve the moved historical bytes afterward so formatter changes do not obscure this ownership-only move.

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
cp "${step15_backup:?Missing backup}"/migrations/*.php plugins/islamdev/core/database/migrations/central/
docker compose -f docker-compose.yaml exec -T app composer validate --no-check-publish
(
    set -e
    for step15_file in "$step15_backup"/migrations/*.php; do
        cmp "$step15_file" "plugins/islamdev/core/database/migrations/central/${step15_file##*/}"
    done
)
git diff --check
```

Expected: formatting and Composer validation succeed; every `cmp` is silent; the seven root PHP files are gone, their destination bytes match the backup, and the tenant placeholder remains. Stop on any `cmp` difference. Review formatter changes and retain only edits within this step's scope.

## 6. Verify the upgrade with preserved volumes

Stop the disposable project's containers, preserving all volumes. Remove only the stale copies of the seven old root files from its copied-source volume. This is necessary because the existing test entrypoint overlays source instead of deleting removed checkout files.

```bash
step15_compose down --remove-orphans
step15_compose run --rm --no-deps app rm -f \
    database/migrations/0001_01_01_000000_create_users_table.php \
    database/migrations/0001_01_01_000001_create_cache_table.php \
    database/migrations/0001_01_01_000002_create_jobs_table.php \
    database/migrations/2019_09_15_000010_create_tenants_table.php \
    database/migrations/2019_09_15_000020_create_domains_table.php \
    database/migrations/2026_09_07_090946_create_permission_tables.php \
    database/migrations/2026_09_14_105556_add_database_credentials_to_tenants_table.php
step15_compose up --build -d --wait --wait-timeout 240
step15_compose exec -T --user www-data app php artisan migrate:status --database=central --no-interaction
step15_compose exec -T --user www-data app php artisan migrate --database=central --no-interaction
step15_compose exec -T --user www-data app php tests/Support/infrastructure-check.php verify
```

Expected: all seven old migrations remain applied, the second migrate reports nothing to migrate, and `verify` reports preserved registry/resources, migration history, central user, tenant/central data, Redis/private-file markers, queued jobs, and successful processing by recreated workers. The upgrade must not reset or reseed the database. Keep the output for review.

## 7. Immediate scope check and existing regression checks

The existing tests cover successful central setup, repeat migration and tenant provisioning. They do not yet prove rejection of accidentally running Core central migrations through the tenant connection. Use this temporary playground for that new boundary; permanent tests remain Step 16.

The original playground was backed up in Section 2. **Temporarily replace** `playground.php` with these complete contents:

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use PHPUnit\Framework\Assert;
use Tests\Support\TenantFixtures;

require __DIR__ . '/tests/bootstrap.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$fixtures = new TenantFixtures;

try {
    $tenant = $fixtures->create();
    $centralHistory = DB::connection('central')->table('migrations')->orderBy('id')->get()->toJson();
    tenancy()->initialize($tenant);
    $tenantHistory = DB::connection('tenant')->table('migrations')->orderBy('id')->get()->toJson();
    $tenantTables = Schema::connection('tenant')->getTableListing();

    $attempts = [
        ['--database' => 'tenant'],
        [],
        [
            '--database' => 'tenant',
            '--path' => [CoreServiceProvider::centralMigrationPath()],
            '--realpath' => true,
        ],
        [
            '--database' => 'tenant',
            '--path' => [CoreServiceProvider::centralMigrationPath() . '/2026_09_14_105556_add_database_credentials_to_tenants_table.php'],
            '--realpath' => true,
        ],
    ];

    foreach ($attempts as $options) {
        $rejected = false;

        try {
            Artisan::call('migrate', [
                ...$options,
                '--force' => true,
                '--no-interaction' => true,
            ]);
        } catch (LogicException $exception) {
            Assert::assertSame(
                'Core central migrations require the central connection for both schema execution and migration history.',
                $exception->getMessage(),
            );
            $rejected = true;
        }

        Assert::assertTrue($rejected, 'An unsafe central migration attempt was not rejected.');
        Assert::assertSame($tenantTables, Schema::connection('tenant')->getTableListing());
        Assert::assertSame($tenantHistory, DB::connection('tenant')->table('migrations')->orderBy('id')->get()->toJson());
        Assert::assertSame($centralHistory, DB::connection('central')->table('migrations')->orderBy('id')->get()->toJson());
        Assert::assertFalse(Schema::connection('tenant')->hasTable('users'));
        Assert::assertFalse(Schema::connection('tenant')->hasTable('tenants'));
        Assert::assertFalse(Schema::connection('tenant')->hasTable('roles'));
        Assert::assertSame('tenant', DB::getDefaultConnection());
    }

    tenancy()->end();
    Assert::assertSame(0, Artisan::call('tenants:migrate', [
        '--tenants' => [$tenant->getTenantKey()],
        '--no-interaction' => true,
    ]), Artisan::output());
    Assert::assertSame('central', DB::getDefaultConnection());
    Assert::assertSame($centralHistory, DB::connection('central')->table('migrations')->orderBy('id')->get()->toJson());
    echo "PASS: four unsafe migration attempts rejected without schema/history changes; scoped tenant maintenance and central restoration preserved\n";
} finally {
    $fixtures->cleanup();
}
```

Copy only the saved playground into the disposable testing project; its bootstrap refuses development execution. Do not recreate the app here, because that would interfere with the already-completed worker verification.

```bash
step15_compose cp playground.php app:/var/www/html/playground.php
step15_compose exec -T --user www-data app php playground.php
```

Expected: exit 0 and the `PASS: four unsafe migration attempts rejected...` line. The temporary tenant is cleaned up on both success and failure. The cases cover an explicit tenant connection, the tenant default after application boot, an explicit central directory, and the historical credential migration with its explicit central connection. Schema and history must remain unchanged on both sides after rejection.

Restore the exact previous playground immediately, including after a failed check:

```bash
cp "${step15_backup:?Missing backup}/playground.php" playground.php
step15_compose cp playground.php app:/var/www/html/playground.php
cmp "$step15_backup/playground.php" playground.php
```

Run the focused existing suites serially. These use the upgraded disposable project and its refreshed source:

```bash
step15_compose run --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Platform tests/Feature/TenantInfrastructure/Provisioning --fail-on-skipped
step15_compose run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/PackageLoading plugins/islamdev/core/tests/Feature/Bootstrap --fail-on-skipped
```

Expected: all focused tests pass without skips, including tenant provisioning/migration failure and repeat-run behavior, mandatory Core loading without database access, cached bootstrap, and central/tenant context changes.

After those pass, run the complete existing fresh-setup and persistence check. It creates its own separate disposable project and runs the complete suite with `php artisan test --compact --fail-on-skipped`:

```bash
bash tests/Support/check-infrastructure.sh
```

Expected: fresh startup finds the seven Core migrations, startup failures prevent readiness, preserved-volume checks pass, and the complete suite passes without skips. The script deletes its own volumes after success and prints retained-project recovery instructions after failure. This is the full-suite request for this step; do not run an additional redundant full suite unless a later change or failure warrants it.

## 8. Cleanup and handoff

Restore the playground even if verification failed. Refresh its testing copy before any further checks. Retain a failed project's volumes and the backup until diagnosed; do not clean up a different Compose project.

```bash
cp "${step15_backup:?Missing backup}/playground.php" playground.php
if step15_compose ps --status running --services | rg -qx app; then
    step15_compose cp playground.php app:/var/www/html/playground.php
fi
cmp "$step15_backup/playground.php" playground.php
git diff --check
git status --short
git diff --stat
```

Only after every check passes, delete the upgrade fixture's disposable project and the backup:

```bash
step15_compose down --volumes --remove-orphans
rm -r "${step15_backup:?Missing backup}"
```

Expected production diff: seven exact file moves, the new central-connection listener, the concrete Core provider changes, two Composer setup command changes, and the existing infrastructure helper's discovery correction. No lock-file, tenant-path, schema, tracking-document, or playground change should be included. Review new/untracked files as well as `git diff`; Git detects moves after their additions are included in the review.

Send the implementation diff, migration status/no-op output, old-to-new persistence verification output, playground result, focused test results, and complete fresh-setup/full-suite result. This guide records instructions, not successful execution. Wait for review before generating Step 16.
