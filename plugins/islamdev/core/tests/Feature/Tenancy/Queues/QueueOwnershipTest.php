<?php

use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Queue as BaseQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Tenancy\Console\Commands\CreateLocalTenant;
use IslamDev\Core\Tenancy\Providers\TenancyServiceProvider;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Stancl\Tenancy\Events\SyncedResourceSaved;
use Stancl\Tenancy\Listeners\UpdateSyncedResource;

it('registers the Core provisioning command once through its package declaration', function (): void {
    $provider = app()->getProvider(CoreServiceProvider::class);
    expect(app()->getProviders(CoreServiceProvider::class))->toHaveCount(1);
    expect(app()->getProviders(TenancyServiceProvider::class))->toHaveCount(1);
    expect(app()->getLoadedProviders())->not->toHaveKey('App\Providers\TenancyServiceProvider');
    $package = (new ReflectionProperty(PackageServiceProvider::class, 'package'))->getValue($provider);
    expect(array_values(array_filter($package->commands, fn (string $class): bool => $class === CreateLocalTenant::class)))
        ->toHaveCount(1);
    $commands = Artisan::all();
    expect($commands['tenants:create-local'])->toBeInstanceOf(CreateLocalTenant::class);
    expect(array_filter($commands, fn ($command): bool => $command instanceof CreateLocalTenant))->toHaveCount(1);
    expect($commands['tenants:create-local']->getDefinition()->getArgument('subdomain')->isRequired())->toBeTrue();
});

it('registers one Core processing cleanup and payload callback per application', function (): void {
    $path = (new ReflectionClass(TenancyServiceProvider::class))->getFileName();
    $owned = static fn ($callback): bool => $callback instanceof Closure
        && (new ReflectionFunction($callback))->getFileName() === $path;
    $listeners = Event::getRawListeners();
    expect(array_filter($listeners[JobProcessing::class] ?? [], $owned))->toHaveCount(1);
    expect(array_filter($listeners[JobAttempted::class] ?? [], $owned))->toHaveCount(1);
    $callbacks = (new ReflectionProperty(BaseQueue::class, 'createPayloadCallbacks'))->getValue();
    expect(array_filter($callbacks, $owned))->toHaveCount(1);
    expect(array_values(array_filter(
        $listeners[SyncedResourceSaved::class] ?? [],
        fn ($listener): bool => $listener === UpdateSyncedResource::class,
    )))->toHaveCount(1);
});
