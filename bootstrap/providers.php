<?php

use App\Providers\Filament\AdminPanelProvider;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Security\Providers\SecurityServiceProvider;
use IslamDev\Core\Tenancy\Providers\LivewireServiceProvider;
use IslamDev\Core\Tenancy\Providers\TenancyServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

return [
    CoreServiceProvider::class,
    SecurityServiceProvider::class,
    LivewireServiceProvider::class,
    AdminPanelProvider::class,
    TenancyServiceProvider::class,
    PermissionServiceProvider::class,
];
