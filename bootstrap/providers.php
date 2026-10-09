<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\TenancyServiceProvider;
use IslamDev\Core\CoreServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

return [
    CoreServiceProvider::class,
    AppServiceProvider::class,
    AdminPanelProvider::class,
    TenancyServiceProvider::class,
    PermissionServiceProvider::class,
];
