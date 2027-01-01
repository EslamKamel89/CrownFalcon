<?php

declare(strict_types=1);

namespace IslamDev\Core\Providers;

use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\DatabaseManager;
use IslamDev\Core\Http\Middleware\EnsurePlatformHost;
use IslamDev\Core\Tenancy\TenantConnections;
use IslamDev\Core\Tenancy\TenantProvisioner;
use IslamDev\Core\Tenancy\TenantRegistry;
use IslamDev\Core\Tenancy\TenantServers;

/** Define Core service dependencies in one place. */
final class CoreBindings
{
    /**
     * Bind platform host middleware and tenancy services without opening databases at boot.
     *
     * @param  Application  $application  Host container receiving the Core bindings.
     * @return void Registers factories that resolve dependencies on demand.
     */
    public static function register(Application $application): void
    {
        $application->bind(EnsurePlatformHost::class, static function (Application $app): EnsurePlatformHost {
            return new EnsurePlatformHost($app->make('config'));
        });

        $application->bind(TenantServers::class, static function (Application $app): TenantServers {
            return new TenantServers($app->make('config')->get('tenant_servers', []));
        });

        $application->bind(TenantProvisioner::class, static function (Application $app): TenantProvisioner {
            return new TenantProvisioner($app->make(TenantServers::class));
        });

        $application->bind(TenantRegistry::class, static function (Application $app): TenantRegistry {
            return new TenantRegistry(
                $app->make(DatabaseManager::class)->connection('central'),
                $app->make(TenantServers::class),
                $app->make(StringEncrypter::class),
            );
        });

        $application->bind(TenantConnections::class, static function (Application $app): TenantConnections {
            return new TenantConnections(
                $app->make(DatabaseManager::class)->connection('central'),
                $app->make(TenantServers::class),
                $app->make(StringEncrypter::class),
            );
        });
    }
}
