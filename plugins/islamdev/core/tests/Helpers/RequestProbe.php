<?php

namespace IslamDev\Core\Tests\Helpers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Tests\Support\ProvisioningProbe;

final class RequestProbe
{
    public static function url(string $path = '/', ?Tenant $tenant = null): string
    {
        $host = config('domains.platform');
        if ($tenant !== null) {
            $host = $tenant->domains()->value('domain').'.'.$host;
        }

        return 'http://'.$host.$path;
    }

    public static function assertCentral(): void
    {
        Assert::assertFalse(tenancy()->initialized);
        Assert::assertSame('central', DB::getDefaultConnection());
        Assert::assertSame('central', (new User)->getConnection()->getName());
        Assert::assertNull(DomainTenantResolver::$currentDomain);
    }

    public static function routes(string $table): void
    {
        $handler = function () use ($table) {
            config(['step9.controller_entered' => true]);

            return response()->json([
                'tenant' => tenancy()->initialized ? tenancy()->tenant->getTenantKey() : null,
                'database' => DB::selectOne('SELECT current_database() AS name')->name,
                'marker' => DB::table($table)->value('marker'),
                'user_connection' => (new User)->getConnection()->getName(),
                'registry_connection' => (new Tenant)->getConnection()->getName(),
                'registry_ids' => Tenant::query()->orderBy('id')->pluck('id')->all(),
                'domain_connection' => (new Domain)->getConnection()->getName(),
            ]);
        };
        Route::domain(config('domains.platform'))->get('/__step9/context', $handler);
        Route::domain('{tenant}.'.config('domains.platform'))->get('/__step9/context', $handler);
        Route::domain('{tenant}.'.config('domains.platform'))->get('/__step9/throw', function () {
            throw new \RuntimeException('Intentional Step 9 controller failure');
        });
    }

    public static function table(): string
    {
        return 'step9_'.bin2hex(random_bytes(6));
    }

    public static function seed(string $table, string $marker, ?Tenant $tenant = null): void
    {
        Assert::assertMatchesRegularExpression('/\Astep9_[a-f0-9]{12}\z/', $table);
        $pdo = ProvisioningProbe::connect($tenant);
        $pdo->exec('CREATE TABLE "'.$table.'" (marker text NOT NULL)');
        $pdo->prepare('INSERT INTO "'.$table.'" (marker) VALUES (?)')->execute([$marker]);
    }

    public static function dropCentralTable(string $table): void
    {
        Assert::assertMatchesRegularExpression('/\Astep9_[a-f0-9]{12}\z/', $table);
        DB::connection('central')->statement('DROP TABLE IF EXISTS "'.$table.'"');
    }
}
