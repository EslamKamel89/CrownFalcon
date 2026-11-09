<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class CentralMigrationProbe
{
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

    public function __construct()
    {
        require base_path('tests/bootstrap.php');

        if (config('database.connections.provisioning.host') !== 'postgres'
            || config('database.connections.provisioning.database') !== 'postgres'
            || config('database.connections.provisioning.username') !== 'postgres'
            || config('database.connections.central.database') !== 'crownfalcon_test'
            || config('database.connections.central.username') !== 'crownfalcon_test_app') {
            throw new RuntimeException('Migration probes require the isolated PostgreSQL test configuration.');
        }

        $this->token = bin2hex(random_bytes(12));
        $this->directory = '/work/core-migrations16-'.$this->token;
        $this->sentinelPath = app(TenantMigrationPaths::class)->resolve(new Tenant)[0].'/2099_01_01_000016_core16_'.$this->token.'.php';
        $this->wrongSchemaPath = CoreServiceProvider::centralMigrationPath().'/2099_01_01_000017_core16_'.$this->token.'.php';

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

            foreach (['cf_core16_'.$this->token, 'cf_core16_'.$this->token.'_tenant'] as $database) {
                if (DB::connection('provisioning')->table('pg_database')->where('datname', $database)->exists()) {
                    throw new RuntimeException('Refusing to adopt an existing probe database.');
                }

                DB::connection('provisioning')->unprepared('CREATE DATABASE "'.$database.'" OWNER "crownfalcon_test_app"');
                $this->ownedDatabases[] = $database;
            }
        } catch (Throwable $exception) {
            $this->cleanup();
            throw $exception;
        }
    }

    /** @return array{mode: string, passed: bool} */
    public function run(string $mode): array
    {
        $process = new Process(
            [PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/central-migration-boot.php'), $mode, $this->token],
            base_path(),
            [
                'APP_CONFIG_CACHE' => $this->directory.'/config.php',
                'APP_SERVICES_CACHE' => $this->directory.'/services.php',
                'APP_PACKAGES_CACHE' => $this->directory.'/packages.php',
                'APP_ROUTES_CACHE' => $this->directory.'/routes.php',
                'APP_EVENTS_CACHE' => $this->directory.'/events.php',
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

    public function cleanup(): void
    {
        $failure = null;

        foreach ($this->ownedDatabases as $index => $database) {
            try {
                if (! preg_match('/\Acf_core16_[a-f0-9]{24}(?:_tenant)?\z/', $database)) {
                    throw new RuntimeException('Refusing unsafe database cleanup.');
                }

                DB::connection('provisioning')->unprepared('DROP DATABASE "'.$database.'" WITH (FORCE)');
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
