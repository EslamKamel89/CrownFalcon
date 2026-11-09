<?php

namespace IslamDev\Core\Tenancy\Listeners;

use Stancl\Tenancy\Events\BootstrappingTenancy;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Stancl\Tenancy\Events\TenancyEnded;
use Stancl\Tenancy\Events\TenancyInitialized;
use Throwable;

class BootstrapTenancySafely
{
    public function bootstrap(TenancyInitialized $event): void
    {
        $completed = [];

        try {
            event(new BootstrappingTenancy($event->tenancy));

            foreach ($event->tenancy->getBootstrappers() as $bootstrapper) {
                $bootstrapper->bootstrap($event->tenancy->tenant);
                $completed[] = $bootstrapper::class;
            }

            event(new TenancyBootstrapped($event->tenancy));
        } catch (Throwable $exception) {
            $event->tenancy->getBootstrappersUsing = static fn (): array => $completed;

            throw $exception;
        }
    }

    public function reset(TenancyEnded $event): void
    {
        $event->tenancy->getBootstrappersUsing = null;
    }
}
