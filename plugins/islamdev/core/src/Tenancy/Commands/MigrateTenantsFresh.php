<?php

namespace IslamDev\Core\Tenancy\Commands;

use Illuminate\Console\Command;
use IslamDev\Core\Tenancy\Commands\Concerns\RunsTenantMigrations;
use Stancl\Tenancy\Events\DatabaseMigrated;
use Stancl\Tenancy\Events\MigratingDatabase;

class MigrateTenantsFresh extends Command
{
    use RunsTenantMigrations;

    protected $signature = 'tenants:migrate-fresh {--tenants=*} {--drop-views} {--step}';

    protected $description = 'Drop all tables and re-run eligible migrations for explicitly selected tenants';

    /**
     * Wipe each selected tenant database and rebuild it from eligible migrations.
     *
     * Input: no method arguments; tenant IDs, drop-views and step options come from
     * this command. Supply at least one tenant ID with --tenants.
     * Output: zero on success, or the first nonzero wipe/migration status;
     * validation, connection and migration exceptions may propagate.
     *
     * Validates directory eligibility before wiping. Deletes all tables in each selected
     * tenant database, optionally deletes views, then recreates eligible schema/history.
     * A failure after the wipe does not restore deleted data. The shared runner attempts
     * to restore caller context and always restores command options on exit.
     *
     * @return int Zero on success, or the failing operation's nonzero status.
     */
    public function handle(): int
    {
        return $this->runTenantMigrations(
            function (array $paths): int {
                $status = $this->call('db:wipe', [
                    '--database' => 'tenant',
                    '--drop-views' => $this->option('drop-views'),
                    '--force' => true,
                ]);

                if ($status !== self::SUCCESS) {
                    return $status;
                }

                return $this->call('migrate', [
                    '--database' => 'tenant',
                    '--path' => $paths,
                    '--realpath' => true,
                    '--step' => $this->option('step'),
                    '--force' => true,
                ]);
            },
            MigratingDatabase::class,
            DatabaseMigrated::class,
        );
    }
}
