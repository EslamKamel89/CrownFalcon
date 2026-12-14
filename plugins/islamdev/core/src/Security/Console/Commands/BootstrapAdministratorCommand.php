<?php

namespace IslamDev\Core\Security\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use IslamDev\Core\Security\Authorization\BootstrapAdministrator;
use Throwable;

#[Signature('core:bootstrap-administrator {target} {user} {--confirm-grant}')]
#[Description('Grant the local Core administrator role to an existing account')]
final class BootstrapAdministratorCommand extends Command
{
    public function handle(BootstrapAdministrator $bootstrap): int
    {
        if (! app()->runningInConsole() || ! $this->option('confirm-grant')) {
            $this->error('A trusted console operator must pass --confirm-grant.');

            return self::FAILURE;
        }

        try {
            $bootstrap->run((string) $this->argument('target'), (string) $this->argument('user'));
        } catch (Throwable) {
            $this->error('Setup failed. Verify the scope, database, local account and reserved role before retrying.');

            return self::FAILURE;
        }

        $this->info('Local Core administrator confirmed.');

        return self::SUCCESS;
    }
}
