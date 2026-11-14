<?php

use App\Providers\Filament\AdminPanelProvider;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Providers\LivewireServiceProvider;
use IslamDev\Core\Tenancy\Providers\TenancyServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

return [
    CoreServiceProvider::class,
    LivewireServiceProvider::class,
    AdminPanelProvider::class,
    TenancyServiceProvider::class,
    PermissionServiceProvider::class,
];
