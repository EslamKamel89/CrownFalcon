<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy\Bootstrappers;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use LogicException;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;
use Throwable;

final class TenantQueueBootstrapper extends QueueTenancyBootstrapper {
    public static function __constructStatic(Application $app): void {
        Event::listen(
            JobProcessing::class,
            static function (JobProcessing $event): void {
                if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                    return;
                }

                self::resetTenantContext();

                $tenantId = $event->job->payload()['tenant_id'] ?? null;

                if ($event->connectionName === 'central' && $tenantId !== null) {
                    throw new LogicException('A central queue job cannot carry a tenant identifier.');
                }

                if ($event->connectionName === 'tenant' && ! $tenantId) {
                    throw new LogicException('A tenant queue job must have a resolvable tenant.');
                }
            }
        );

        parent::__constructStatic($app);
    }

    protected static function initializeTenancyForQueue(mixed $tenantId): void {
        try {
            parent::initializeTenancyForQueue($tenantId);
        } catch (Throwable $exception) {
            self::resetTenantContext();

            throw $exception;
        }
    }

    public static function resetTenantContext(): void {
        $tenancy = tenancy();

        try {
            if ($tenancy->initialized) {
                $tenancy->end();
            }

            $tenancy->tenant = null;
            $tenancy->getBootstrappersUsing = null;
        } finally {
            app(TenantDatabaseBootstrapper::class)->revert();
        }
    }
}
