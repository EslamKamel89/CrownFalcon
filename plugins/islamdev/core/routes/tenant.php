<?php

declare(strict_types=1);

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

Route::domain('{tenant}.'.config('domains.platform'))
    ->middleware('core.tenant')
    ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
    ->name('tenant.')
    ->group(function (): void {
        Route::get('/', function (string $tenant): Response {
            return response()->view('core::tenancy.home', [
                'label' => $tenant,
                'tenantId' => tenancy()->tenant->getTenantKey(),
            ], 200, ['Cache-Control' => 'no-store']);
        })->name('home');
    });
