<?php

namespace IslamDev\Core\Tenancy\Commands;

use Illuminate\Database\Console\Migrations\RollbackCommand;
use IslamDev\Core\Tenancy\Commands\Concerns\RunsTenantMigrations;
use Stancl\Tenancy\Commands\Rollback;
use Stancl\Tenancy\Events\DatabaseRolledBack;
use Stancl\Tenancy\Events\RollingBackDatabase;

class RollbackTenantMigrations extends Rollback
{
    use RunsTenantMigrations;

    protected $description = 'Roll back migrations for explicitly selected tenants';

    /**
     * Reverse migrations using the selected tenants' complete eligible directory set.
     *
     * Input: no method arguments; explicit tenant IDs, batch/step and other options come from
     * the command. Available migration files and recorded history determine what can run.
     * Output: Laravel's exit status; validation or rollback exceptions may propagate.
     *
     * May execute down methods, remove tenant history entries and emit rollback events.
     * The shared runner restores caller context and command options. A zero status alone
     * does not prove all reversals occurred if Laravel reports missing migration files.
     *
     * @return int Zero on framework success, or a nonzero operation status.
     */
    public function handle(): int
    {
        return $this->runTenantMigrations(
            function (array $paths): int {
                $this->input->setOption('database', 'tenant');
                $this->input->setOption('path', $paths);
                $this->input->setOption('realpath', true);

                return RollbackCommand::handle();
            },
            RollingBackDatabase::class,
            DatabaseRolledBack::class,
        );
    }
}
