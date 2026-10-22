<?php

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Tests\Support\LivewireContextProbe;

if (app()->environment('testing')) {
    Livewire::component('testing.context-probe', LivewireContextProbe::class);
    $livewireProbe = function (): JsonResponse {
        return response()->json([
            'html' => Livewire::mount('testing.context-probe'),
            'csrf_token' => csrf_token(),
        ]);
    };

    $localePage = function (Request $request): View {
        return view()->file(
            base_path('plugins/islamdev/core/tests/Fixtures/Localization/locale-page.blade.php'),
            [
                'resolvedLocale' => app()->getLocale(),
                'sessionLocale' => $request->session()->get('locale'),
                'sessionId' => $request->session()->getId(),
                'sessionOwner' => $request->session()->get('_tenant_id'),
            ],
        );
    };

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->get('/test/locale', $localePage)
        ->name('test.platform.locale');

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->get('/test/livewire', $livewireProbe)
        ->name('test.platform.livewire');

    Route::domain('{tenant}.' . config('domains.platform'))
        ->middleware([
            'web',
            ScopeSessions::class,
        ])
        ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
        ->prefix('test')
        ->name('test.')
        ->group(function () use ($livewireProbe, $localePage): void {
            Route::get('/locale', $localePage)->name('locale');
            Route::get('/livewire', $livewireProbe)->name('livewire');
            Route::get('/ping', function () {
                return 'pong';
            })->name('ping');
            Route::get('/context', function () {
                return response()->json([
                    'tenant_id' => tenancy()->tenant->getTenantKey(),
                    'database' => DB::connection('tenant')
                        ->selectOne('SELECT current_database() AS name')->name,

                ]);
            })->name('context');
        });
}
