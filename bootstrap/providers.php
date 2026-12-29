<?php

use App\Providers\AppServiceProvider;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Providers\Filament\AdminPanelProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    AdminPanelProvider::class,
];
