<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use PDO;
use PHPUnit\Framework\Assert;
use Ramsey\Uuid\Uuid;
use RuntimeException;

final class ProvisioningProbe
{
    public static function label(): string
    {
        return 'probe-'.bin2hex(random_bytes(6));
    }

    /** @return array{tenants: string, domains: string, databases: array, roles: array} */
    public static function snapshot(): array
    {
        return [
            'tenants' => hash('sha256', DB::connection('central')->table('tenants')->orderBy('id')->get()->toJson()),
            'domains' => hash('sha256', DB::connection('central')->table('domains')->orderBy('id')->get()->toJson()),
            'databases' => DB::connection('provisioning')->table('pg_database')->orderBy('datname')->pluck('datname')->all(),
            'roles' => DB::connection('provisioning')->table('pg_roles')->orderBy('rolname')->pluck('rolname')->all(),
        ];
    }

    public static function connect(?Tenant $tenant = null, ?string $database = null): PDO
    {
        $c = $tenant?->database()->connection() ?? config('database.connections.central');

        return new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname=".($database ?? $c['database']).";sslmode={$c['sslmode']};connect_timeout=5",
            $c['username'],
            $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    public static function assertCentralAndUnlocked(string $label): void
    {
        Assert::assertFalse(tenancy()->initialized);
        Assert::assertSame('central', DB::getDefaultConnection());
        $pdo = self::connect();
        $query = $pdo->prepare('SELECT CASE WHEN pg_try_advisory_lock(73401, hashtext(?)) THEN 1 ELSE 0 END');
        $query->execute([$label]);
        $locked = (int) $query->fetchColumn() === 1;
        try {
            Assert::assertTrue($locked, 'Provisioning left its advisory lock held by another connection.');
        } finally {
            if ($locked) {
                $pdo->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
            }
        }
    }

    public static function reserve(TenantFixtures $fixtures): Tenant
    {
        $tenant = new Tenant;
        $tenant->server_id = 'primary';
        $tenant->id = (string) Str::uuid();
        $suffix = str_replace('-', '', $tenant->id);
        $tenant->tenancy_db_name = 'cf_t_'.$suffix;
        $tenant->tenancy_db_username = 'cf_u_'.$suffix;
        $tenant->tenancy_db_password = bin2hex(random_bytes(32));
        $fixtures->remember($tenant);

        return $tenant;
    }

    public static function attempt(string $label, ?Tenant $candidate = null): int
    {
        if ($candidate !== null) {
            Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        }
        try {
            return Artisan::call('tenants:create-local', ['subdomain' => $label, '--no-interaction' => true]);
        } finally {
            if ($candidate !== null) {
                Str::createUuidsNormally();
            }
        }
    }

    public static function migration(): string
    {
        require base_path('tests/bootstrap.php');
        $directory = app(TenantMigrationPaths::class)->resolve(new Tenant)[0];
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create test migration directory.');
        }
        $path = $directory.'/2099_01_01_000000_step8_'.bin2hex(random_bytes(6)).'.php';
        $code = <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        config(['step8.migration_entered' => true]);
        DB::statement('CREATE TABLE step8_probe (id integer PRIMARY KEY, value text NOT NULL)');
        DB::table('step8_probe')->insert(['id' => 1, 'value' => 'preserve-me']);
        if (config('step8.fail_migration', false)) {
            throw new RuntimeException('Intentional Step 8 migration failure');
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS step8_probe');
    }
};
PHP;
        if (file_put_contents($path, $code) === false) {
            throw new RuntimeException('Cannot write test migration.');
        }

        return $path;
    }
}
