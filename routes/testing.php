<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use IslamDev\Core\Tests\Helpers\LivewireContextProbe;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\ScopeSessions;

if (app()->environment('testing')) {
    Livewire::component('testing.context-probe', LivewireContextProbe::class);
    $livewireProbe = function (): JsonResponse {
        return response()->json([
            'html' => Livewire::mount('testing.context-probe'),
            'csrf_token' => csrf_token(),
        ]);
    };

    $localePage = function (Request $request): Response {
        app('translator')->addNamespace(
            'core-presentation-fixture',
            base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'),
        );
        view()->addNamespace(
            'core-presentation-fixture',
            base_path('plugins/islamdev/core/tests/Fixtures/Localization'),
        );
        $errors = [];
        $validated = [];
        $status = 200;

        if ($request->isMethod('POST')) {
            $validator = Validator::make(
                $request->only(['name', 'email', 'amount', 'date']),
                [
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'email'],
                    'amount' => ['required', 'decimal:2'],
                    'date' => ['required', 'date_format:Y-m-d'],
                ],
                [
                    'required' => __('core::validation.required'),
                    'email' => __('core::validation.email'),
                ],
                __('core::validation.attributes'),
            );
            if ($validator->fails()) {
                $errors = $validator->errors()->messages();
                $status = 422;
            } else {
                $validated = $validator->validated();
            }
        }

        $formValues = [];
        foreach (['name' => '', 'email' => '', 'amount' => '1234.50', 'date' => '2026-10-25'] as $key => $default) {
            $value = $request->input($key, $default);
            $formValues[$key] = is_string($value) ? $value : '';
        }
        $sampleName = $request->query('sampleName', 'CrownFalcon العربية');
        $connection = DB::getDefaultConnection();

        return response()->view(
            'core-presentation-fixture::locale-page',
            [
                'resolvedLocale' => app()->getLocale(),
                'sessionLocale' => $request->session()->get('locale'),
                'sessionId' => $request->session()->getId(),
                'sessionOwner' => $request->session()->get('_tenant_id'),
                'scopeTenantId' => tenancy()->initialized ? tenant()->getTenantKey() : null,
                'scopeDatabase' => config("database.connections.{$connection}.database"),
                'authenticatedUserId' => $request->user()?->getAuthIdentifier(),
                'sampleAmount' => 1234.5,
                'sampleDate' => new DateTimeImmutable('2026-10-25T15:30:00+02:00'),
                'sampleName' => is_string($sampleName) ? $sampleName : '',
                'formValues' => $formValues,
                'validationErrors' => $errors,
                'validatedInput' => $validated,
            ],
            $status,
        );
    };

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->match(['GET', 'POST'], '/test/locale', $localePage)
        ->name('test.platform.locale');

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->get('/test/livewire', $livewireProbe)
        ->name('test.platform.livewire');

    Route::domain('{tenant}.'.config('domains.platform'))
        ->middleware([
            'web',
            ScopeSessions::class,
        ])
        ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
        ->prefix('test')
        ->name('test.')
        ->group(function () use ($livewireProbe, $localePage): void {
            Route::match(['GET', 'POST'], '/locale', $localePage)->name('locale');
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
