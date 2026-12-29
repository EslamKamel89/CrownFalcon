<?php

declare(strict_types=1);

namespace IslamDev\Core\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use IslamDev\Core\CoreMigrationPaths;

/** Restrict application setup to the central database and its Core migrations. */
#[Signature('core:migrate-central {--force} {--graceful}')]
#[Description('Apply the Core central migrations')]
final class MigrateCentral extends Command
{
    /**
     * Run Laravel's migrator with Core's fixed central connection and directory.
     *
     * @return int Exit code from Laravel's migration command.
     */
    public function handle(): int
    {
        return $this->call('migrate', [
            '--database' => 'central',
            '--path' => [CoreMigrationPaths::central()],
            '--realpath' => true,
            '--force' => $this->option('force'),
            '--graceful' => $this->option('graceful'),
        ]);
    }
}
