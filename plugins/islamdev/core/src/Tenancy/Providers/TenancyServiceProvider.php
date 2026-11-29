<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy\Providers;

use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tenancy\Bootstrappers\TenantQueueBootstrapper;
use LogicException;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events\SyncedResourceSaved;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Listeners\UpdateSyncedResource;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

class TenancyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // CreateLocalTenant provisions and checks the database before saving the tenant.
        Event::listen(TenantCreated::class, JobPipeline::make([])
            ->send(fn (TenantCreated $event) => $event->tenant)
            ->shouldBeQueued(false)
            ->toListener());
        Event::listen(SyncedResourceSaved::class, UpdateSyncedResource::class);

        $this->bootQueue();
    }

    protected function bootQueue(): void
    {
        Queue::createPayloadUsing(function (string $connection): array {
            if ($connection === 'tenant' && ! tenancy()->initialized) {
                throw new LogicException('Initialize tenancy before dispatching to the tenant queue.');
            }

            return [];
        });

        Queue::before(function (JobProcessing $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }

            app(LocaleContext::class)->reset();

            if ($event->connectionName === 'tenant' && ! tenancy()->initialized) {
                throw new LogicException('A tenant queue job must have a resolvable tenant.');
            }
        });

        Event::listen(JobAttempted::class, function (JobAttempted $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }

            try {
                TenantQueueBootstrapper::resetTenantContext();
            } finally {
                try {
                    DomainTenantResolver::$currentDomain = null;
                    app('session')->forgetDrivers();
                    app()->forgetInstance('session.store');
                    Session::clearResolvedInstance('session');
                    Auth::forgetGuards();
                } finally {
                    app(LocaleContext::class)->reset();
                }
            }
        });
    }
}
