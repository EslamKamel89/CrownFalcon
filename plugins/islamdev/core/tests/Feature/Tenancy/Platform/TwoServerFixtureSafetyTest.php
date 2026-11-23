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
