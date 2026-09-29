<?php

namespace Tests\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Stancl\Tenancy\Database\Models\Domain;

class TenantFixtures
{
    /** @var array<string, array{database: string, role: string}> */
    private array $owned = [];

    public function create(): Tenant
    {
        $label = 'test-'.bin2hex(random_bytes(6));
        $exit = Artisan::call('tenants:create-local', ['subdomain' => $label]);
        $domain = Domain::where('domain', $label)->first();
        $tenant = $domain?->tenant;

        if ($tenant instanceof Tenant) {
            $this->owned[(string) $tenant->getTenantKey()] = [
                'database' => $tenant->tenancy_db_name,
                'role' => $tenant->tenancy_db_username,
            ];
        }

        if ($exit !== 0 || ! $tenant instanceof Tenant) {
            throw new RuntimeException(
                'Test tenant creation failed: '.Artisan::output()
            );
        }

        return $tenant;
    }

    public function cleanup(): void
    {
        require base_path('tests/bootstrap.php');
        tenancy()->end();
        DB::purge('tenant');
        DB::purge('provisioning_tenant');
        $admin = DB::connection('provisioning');
        $central = DB::connection('central');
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
            $central->table('domains')->where('tenant_id', $id)->delete();
            $central->table('tenants')->where('id', $id)->delete();
            unset($this->owned[$id]);
        }
    }
}
