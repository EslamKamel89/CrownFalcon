<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;

class TenantFixtures
{
    /** @var array<string, array{database: string, role: string}> */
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
        $this->owned[(string) $tenant->getTenantKey()] = [
            'database' => $tenant->tenancy_db_name,
            'role' => $tenant->tenancy_db_username,
        ];
    }

    public function cleanup(): void
    {
        require base_path('tests/bootstrap.php');
        tenancy()->end();
        DB::purge('tenant');
        DB::purge('provisioning_tenant');
        $admin = DB::connection('provisioning');
        foreach ($this->owned as $id => $resource) {
            $database = $resource['database'];
            $role = $resource['role'];
            if (
                ! preg_match('/\Acf_t_[a-f0-9]{32}\z/', $database)
                || ! preg_match('/\Acf_u_[a-f0-9]{32}\z/', $role)
            ) {
                throw new RuntimeException('Refusing to clean up unexpected fixture identifiers.');
            }
            $admin->unprepared('DROP DATABASE IF EXISTS "'.$database.'" WITH (FORCE)');
            $admin->unprepared('DROP ROLE IF EXISTS "'.$role.'"');
            DB::connection('central')->table('domains')->where('tenant_id', $id)->delete();
            DB::connection('central')->table('tenants')->where('id', $id)->delete();
            unset($this->owned[$id]);
        }
    }
}
