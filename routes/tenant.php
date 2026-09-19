<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\ScopeSessions;

// use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
// use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

Route::domain('{tenant}.'.config('domains.platform'))
    ->middleware([
        'web',
        ScopeSessions::class,
        // InitializeTenancyByDomain::class,
        // PreventAccessFromCentralDomains::class,
    ])
    ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
    ->name('tenant.')
    ->group(function (): void {
        Route::get('/', function (string $tenant) {
            return response()->view('tenant.home', [
                'label' => $tenant,
                'tenantId' => tenancy()->tenant->getTenantKey(),
            ], 200, ['Cache-Control' => 'no-store']);
        })->name('home');
    });
