<?php

use Illuminate\Support\Facades\Route;
use IslamDev\Core\Tests\Fixtures\RoutingPackage\src\RoutingFixtureController;

Route::domain(config('domains.platform'))
    ->middleware('core.platform')
    ->name('routing-fixture.platform.')
    ->group(function (): void {
        Route::get('/__step20/context', RoutingFixtureController::class)->name('context');
    });

Route::domain('{tenant}.'.config('domains.platform'))
    ->middleware('core.tenant')
    ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
    ->name('routing-fixture.tenant.')
    ->group(function (): void {
        Route::get('/__step20/context', RoutingFixtureController::class)->name('context');
    });
