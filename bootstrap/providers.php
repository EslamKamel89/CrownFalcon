<?php

use App\Providers\Filament\AdminPanelProvider;
use App\Providers\TenancyServiceProvider;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Providers\LivewireServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

return [
    CoreServiceProvider::class,
    LivewireServiceProvider::class,
    AdminPanelProvider::class,
    TenancyServiceProvider::class,
    PermissionServiceProvider::class,
];
