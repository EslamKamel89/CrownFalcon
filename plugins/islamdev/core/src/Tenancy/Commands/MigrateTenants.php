<?php

namespace IslamDev\Core\Tenancy\Commands;

use Illuminate\Database\Console\Migrations\MigrateCommand;
use IslamDev\Core\Tenancy\Commands\Concerns\RunsTenantMigrations;
use Stancl\Tenancy\Commands\Migrate;
use Stancl\Tenancy\Events\DatabaseMigrated;
use Stancl\Tenancy\Events\MigratingDatabase;

class MigrateTenants extends Migrate
{
    use RunsTenantMigrations;

    protected $description = 'Run migrations for explicitly selected tenants';

    /**
     * Apply pending migrations from every directory eligible for the selected tenants.
     *
     * Input: no method arguments; explicit tenant IDs and migration options come from the command.
     * Existing migration history, configuration and filesystem contents affect the result.
     * Output: a command exit code; ordinary migration exceptions propagate. A zero code
     * follows Laravel option semantics, so pretend or graceful mode does not prove that
     * schema changes completed.
     *
     * May change tenant schemas/history and emit migration events. The shared runner
     * restores caller context and command options; already-applied migrations are skipped.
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

                return MigrateCommand::handle();
            },
            MigratingDatabase::class,
            DatabaseMigrated::class,
        );
    }
}
