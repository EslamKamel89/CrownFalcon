<?php

namespace IslamDev\Core\Tests\Helpers;

use Closure;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use PHPUnit\Framework\Assert;
use RuntimeException;
use Tests\Support\ProvisioningProbe;
use Tests\Support\TenantFixtures;
use Throwable;

final class TenantMigrationScopeProbe
{
    public readonly TenantMigrationTestPaths $resolver;

    private string $token;

    private string $workspace;

    private TenantFixtures $fixtures;

    private TenantMigrationPaths $originalResolver;

    private mixed $originalCentralConnection;

    private bool $ownsWorkspace = false;

    private bool $ownsCentralDatabase = false;

    /** @var list<string> */
    private array $ownedFiles = [];

    /** @var array<string, string> */
    private array $labels = [];

    public function __construct()
    {
        require base_path('tests/bootstrap.php');

        if (config('database.connections.central.database') !== 'crownfalcon_test'
            || config('database.connections.central.username') !== 'crownfalcon_test_app'
            || config('database.connections.provisioning.host') !== 'postgres'
            || config('database.connections.provisioning.database') !== 'postgres'
            || config('database.connections.provisioning.username') !== 'postgres'
            || DB::getDefaultConnection() !== 'central' || tenancy()->initialized) {
            throw new RuntimeException('Tenant migration probes require the isolated central testing context.');
        }

        $this->token = bin2hex(random_bytes(6));
        $this->workspace = '/work/core-migrations18-'.$this->token;
        $this->fixtures = new TenantFixtures;
        $this->originalResolver = app(TenantMigrationPaths::class);
        $this->originalCentralConnection = config('database.connections.core18_central');
        $this->resolver = new TenantMigrationTestPaths(app(Filesystem::class));

        if (file_exists($this->workspace)) {
            throw new RuntimeException('Refusing to adopt an existing migration workspace.');
        }

        try {
            if (! mkdir($this->workspace, 0700)) {
                throw new RuntimeException('Could not create the migration workspace.');
            }
            $this->ownsWorkspace = true;

            foreach (['eligible', 'ineligible', 'duplicate', 'legacy', 'central'] as $area) {
                if (! mkdir($this->path($area), 0700)) {
                    throw new RuntimeException('Could not create a test migration directory.');
                }
            }

            app()->instance(TenantMigrationPaths::class, $this->resolver);
        } catch (Throwable $exception) {
            $this->cleanup();
            throw $exception;
        }
    }

    public function path(string $area): string
    {
        if ($area === 'core') {
            return CoreServiceProvider::tenantMigrationPath();
        }

        if (! in_array($area, ['eligible', 'ineligible', 'duplicate', 'legacy', 'central'], true)) {
            throw new RuntimeException('Unknown migration fixture area.');
        }

        return $this->workspace.'/'.$area;
    }

    public function table(string $name): string
    {
        $this->validateName($name);

        return 'core18_'.$this->token.'_'.$name;
    }

    public function identity(string $name): string
    {
        $this->validateName($name);

        return '2099_01_01_180000_core18_'.$this->token.'_'.$name;
    }

    public function migration(string $area, string $name, bool $fails = false): string
    {
        $path = $this->path($area).'/'.$this->identity($name).'.php';
        $template = <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE TABLE ' . __TABLE__ . ' (marker text NOT NULL)');
        DB::table(__TABLE__)->insert(['marker' => 'preserve-me']);

        if (__FAILS__) {
            throw new RuntimeException('Controlled Step 18 migration failure.');
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS ' . __TABLE__);
    }
};
PHP;
        $code = str_replace(
            ['__TABLE__', '__FAILS__'],
            [var_export($this->table($name), true), $fails ? 'true' : 'false'],
            $template,
        );
        $handle = fopen($path, 'x');

        if ($handle === false) {
            throw new RuntimeException('Refusing to replace an existing migration fixture.');
        }

        $this->ownedFiles[] = $path;
        try {
            if (fwrite($handle, $code) !== strlen($code)) {
                throw new RuntimeException('Could not write the complete migration fixture.');
            }
        } finally {
            fclose($handle);
        }

        return $path;
    }

    public function moveIntoCore(string $path): string
    {
        if (! in_array($path, $this->ownedFiles, true) || dirname($path) !== $this->path('legacy')) {
            throw new RuntimeException('Only an owned legacy migration may be moved.');
        }

        $destination = $this->path('core').'/'.basename($path);
        if (file_exists($destination)) {
            throw new RuntimeException('Refusing to replace a Core migration.');
        }
        $before = file_get_contents($path);
        if (! rename($path, $destination)) {
            throw new RuntimeException('Could not move the historical migration fixture.');
        }
        $this->ownedFiles[] = $destination;
        Assert::assertSame($before, file_get_contents($destination));

        return $destination;
    }

    public function remove(string $path): void
    {
        if (! in_array($path, $this->ownedFiles, true) || ! is_file($path) || ! unlink($path)) {
            throw new RuntimeException('Could not remove an owned migration fixture.');
        }
    }

    public function create(bool $extra = false): Tenant
    {
        $candidate = ProvisioningProbe::reserve($this->fixtures);
        $label = ProvisioningProbe::label();
        $this->labels[(string) $candidate->id] = $label;

        if ($extra) {
            $this->resolver->additionalByTenant[(string) $candidate->id] = [$this->path('eligible')];
        }

        Assert::assertFalse($candidate->exists);
        Assert::assertSame(0, ProvisioningProbe::attempt($label, $candidate), Artisan::output());

        return Tenant::query()->findOrFail($candidate->id);
    }

    public function label(Tenant $tenant): string
    {
        return $this->labels[(string) $tenant->id];
    }

    /** @param array<string, mixed> $options */
    public function command(string $command, Tenant $tenant, array $options = []): int
    {
        $defaults = $command === 'tenants:migrate-fresh' ? [] : ['--force' => true];

        return Artisan::call($command, [
            '--tenants' => [$tenant->id],
            '--no-interaction' => true,
            ...$defaults,
            ...$options,
        ]);
    }

    public function within(Tenant $tenant, Closure $callback): mixed
    {
        $originalTenant = tenancy()->initialized ? tenancy()->tenant : null;
        $originalConnection = DB::getDefaultConnection();

        try {
            tenancy()->initialize($tenant);

            return $callback();
        } finally {
            try {
                tenancy()->end();
                DB::purge('tenant');
                if ($originalTenant !== null) {
                    tenancy()->initialize($originalTenant);
                }
            } finally {
                DB::setDefaultConnection($originalConnection);
            }
        }
    }

    /** @return array{tables: list<string>, rows: array<string, list<array<string, mixed>>>} */
    public function snapshot(Tenant $tenant): array
    {
        return $this->within($tenant, fn (): array => $this->snapshotConnection('tenant'));
    }

    /** @return array{tables: list<string>, rows: array<string, list<array<string, mixed>>>} */
    public function snapshotConnection(string $connection): array
    {
        $tables = Schema::connection($connection)->getTableListing('public', false);
        sort($tables);
        $rows = [];

        foreach ($tables as $table) {
            $rows[$table] = DB::connection($connection)->table($table)->get()
                ->map(fn (object $row): array => (array) $row)
                ->sortBy(fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR))
                ->values()->all();
        }

        return ['tables' => $tables, 'rows' => $rows];
    }

    public function hasTable(Tenant $tenant, string $name): bool
    {
        return $this->within($tenant, fn (): bool => Schema::connection('tenant')->hasTable($this->table($name)));
    }

    /** @return list<array<string, mixed>> */
    public function history(Tenant $tenant): array
    {
        return $this->within($tenant, fn (): array => DB::connection('tenant')->table('migrations')
            ->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all());
    }

    public function centralConnection(): string
    {
        if (! $this->ownsCentralDatabase) {
            $database = 'cf_core18_'.$this->token;
            if (DB::connection('provisioning')->table('pg_database')->where('datname', $database)->exists()) {
                throw new RuntimeException('Refusing to adopt an existing central probe database.');
            }
            DB::connection('provisioning')->unprepared('CREATE DATABASE "'.$database.'" OWNER "crownfalcon_test_app"');
            $this->ownsCentralDatabase = true;
            config(['database.connections.core18_central' => array_replace(
                config('database.connections.central'),
                ['database' => $database],
            )]);
            DB::purge('core18_central');
        }

        return 'core18_central';
    }

    public function cleanup(): void
    {
        $failure = null;
        app()->instance(TenantMigrationPaths::class, $this->originalResolver);

        try {
            $this->fixtures->cleanup();
        } catch (Throwable $exception) {
            $failure = $exception;
        }

        try {
            DB::purge('core18_central');
            if ($this->ownsCentralDatabase) {
                DB::connection('provisioning')->unprepared('DROP DATABASE "cf_core18_'.$this->token.'" WITH (FORCE)');
                $this->ownsCentralDatabase = false;
            }
        } catch (Throwable $exception) {
            $failure ??= $exception;
        } finally {
            config(['database.connections.core18_central' => $this->originalCentralConnection]);
        }

        foreach ($this->ownedFiles as $path) {
            if (is_file($path) && ! unlink($path)) {
                $failure ??= new RuntimeException('Could not remove an owned tenant migration fixture.');
            }
        }
        $this->ownedFiles = [];

        if ($this->ownsWorkspace) {
            if (! (new Filesystem)->deleteDirectory($this->workspace)) {
                $failure ??= new RuntimeException('Could not remove the migration workspace.');
            } else {
                $this->ownsWorkspace = false;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    private function validateName(string $name): void
    {
        if (! preg_match('/\A[a-z][a-z0-9_]{0,15}\z/', $name)) {
            throw new RuntimeException('Invalid migration fixture name.');
        }
    }
}
