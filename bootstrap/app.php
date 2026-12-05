<?php

use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use IslamDev\Core\Tenancy\Http\Middleware\ScopeTenantLivewireSessions;
use Stancl\Tenancy\Middleware\ScopeSessions;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            if (app()->environment('testing')) {
                require __DIR__.'/../routes/testing.php';
            }
        }
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(HandleTenantRequests::class);
        $middleware->web(append: [SetLocale::class]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, SetLocale::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeSessions::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeTenantLivewireSessions::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
