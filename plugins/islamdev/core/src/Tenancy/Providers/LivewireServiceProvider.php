<?php

namespace IslamDev\Core\Tenancy\Providers;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\ServiceProvider;
use IslamDev\Core\Tenancy\Http\Middleware\ScopeTenantLivewireSessions;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\ComponentContext;

class LivewireServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::setUpdateRoute(function (array $handle, string $path): Route {
            return Router::post($path, $handle)
                ->middleware(['web', ScopeTenantLivewireSessions::class])
                ->name('tenant-aware.livewire.update');
        });

        Livewire::setScriptRoute(function (array $handle, string $path): Route {
            return Router::get($path, $handle)
                ->name('tenant-aware.livewire.script');
        });

        Livewire::listen('dehydrate', function (Component $component, ComponentContext $context): void {
            $context->addMemo('tenancy_tenant_id', tenancy()->initialized
                ? (string) tenancy()->tenant->getTenantKey()
                : null);
        });

        Livewire::listen('snapshot-verified', function (array $snapshot): void {
            $tenantId = tenancy()->initialized ? (string) tenancy()->tenant->getTenantKey() : null;

            abort_unless(
                array_key_exists('tenancy_tenant_id', $snapshot['memo'])
                && $snapshot['memo']['tenancy_tenant_id'] === $tenantId,
                403,
            );
        });
    }
}
