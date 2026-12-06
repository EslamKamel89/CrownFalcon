<?php

use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\FilamentUiServiceProvider;
use App\Providers\Filament\TenantPanelProvider;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Security\Providers\SecurityServiceProvider;
use IslamDev\Core\Tenancy\Providers\LivewireServiceProvider;
use IslamDev\Core\Tenancy\Providers\TenancyServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

return [
    CoreServiceProvider::class,
    SecurityServiceProvider::class,
    LivewireServiceProvider::class,
    FilamentUiServiceProvider::class,
    AdminPanelProvider::class,
    TenantPanelProvider::class,
    TenancyServiceProvider::class,
    PermissionServiceProvider::class,
];
