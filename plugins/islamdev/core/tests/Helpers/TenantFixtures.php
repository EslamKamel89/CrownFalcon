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
