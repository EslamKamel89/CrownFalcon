<?php

namespace IslamDev\Core\Tenancy\Commands\Concerns;

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use LogicException;
use Stancl\Tenancy\Contracts\Tenant;

trait RunsTenantMigrations
{
    /**
     * Run the requested database action for each selected tenant. Stop when an
     * action reports failure, while attempting to restore the caller's tenant
     * and database connection after each action.
     *
     * Inputs:
     * - operation: an action that receives eligible migration directories and
     *   returns an exit code. The directories contain files; they are not files.
     * - startingEvent and completedEvent: event class names that accept a tenant.
     *   Announce the first before the action and the second after a zero result.
     *
     * External conditions:
     * - Command options select tenants. For example, {"tenants":["acme"]} selects
     *   acme; an empty selection targets all registered tenants.
     * - Configuration supplies defaults for supported options not explicitly given.
     * - Missing tenants, invalid directories or unavailable databases cause errors.
     *   The caller's current tenant and connection determine what is restored.
     *
     * Output:
     * Returns 0 when every action reports success, including when no tenants exist.
     * Returns the first nonzero action result, such as 1, without trying later tenants.
     * Unsupported path/schema overrides, a non-tenant database override, or a missing
     * selected tenant stop execution with LogicException. Errors from directory
     * checks, tenant setup, actions, event listeners or cleanup can also escape.
     * A zero result reports the action's status; it does not prove data changed.
     *
     * Side effects:
     * Temporarily switches tenant/database state, prints tenant IDs and announces
     * events. The supplied action may change database contents. Command options are
     * restored on exit. Changes already completed are not undone after later failure;
     * restoration itself can fail if tenant setup or cleanup raises an error.
     *
     * Simplified steps:
     * 1. Remember the caller's tenant, database connection and command options.
     * 2. IF a forbidden override was supplied, STOP with an error.
     * 3. Apply supported configuration defaults that were not explicitly supplied.
     * 4. Select the requested tenants, or all tenants if the selection is empty.
     * 5. FOR EACH selection, find its tenant; IF missing, STOP with an error.
     * 6. Switch to that tenant, obtain its eligible directories and announce the start.
     * 7. Run the action. IF its result is nonzero, return it; OTHERWISE announce completion.
     * 8. After each attempted tenant action, even after an error, attempt to restore
     *    the caller's tenant and connection. IF all actions succeed, return 0.
     * 9. Before leaving, even after an error, restore the original command options.
     *
     * @param  callable(list<string>): int  $operation  Action receiving directories and returning an exit code.
     * @param  class-string  $startingEvent  Event class announced before each action.
     * @param  class-string  $completedEvent  Event class announced after each zero result.
     * @return int Zero on reported success, or the first nonzero action result.
     *
     * @throws LogicException If an override is unsupported or a selected tenant is missing.
     */
    private function runTenantMigrations(callable $operation, string $startingEvent, string $completedEvent): int
    {
        $options = $this->options();
        $originalTenant = tenancy()->initialized ? tenancy()->tenant : null;
        $originalConnection = DB::getDefaultConnection();

        try {
            if (! empty($options['path']) || ! empty($options['schema-path'])) {
                throw new LogicException('Tenant migration paths are owned by the eligible path resolver; path and schema overrides are not supported.');
            }

            if (! empty($options['database']) && $options['database'] !== 'tenant') {
                throw new LogicException('Tenant migration commands require the tenant connection.');
            }

            foreach (config('tenancy.migration_parameters', []) as $parameter => $value) {
                $name = ltrim($parameter, '-');

                if (in_array($name, ['path', 'realpath', 'database', 'schema-path'], true)) {
                    continue;
                }

                if ($this->getDefinition()->hasOption($name) && ! $this->input->hasParameterOption($parameter)) {
                    $this->input->setOption($name, $value);
                }
            }

            $selected = $this->option('tenants');
            $tenants = $selected ?: tenancy()->query()->cursor();

            foreach ($tenants as $selection) {
                $tenant = $selection instanceof Tenant ? $selection : tenancy()->find($selection);

                if (! $tenant instanceof Tenant) {
                    throw new LogicException('A selected tenant could not be found.');
                }

                try {
                    tenancy()->initialize($tenant);
                    $paths = $this->laravel->make(TenantMigrationPaths::class)->resolve($tenant);
                    $this->line('Tenant: '.$tenant->getTenantKey());
                    event(new $startingEvent($tenant));
                    $status = $operation($paths);

                    if ($status !== self::SUCCESS) {
                        return $status;
                    }

                    event(new $completedEvent($tenant));
                } finally {
                    try {
                        tenancy()->end();
                        DB::purge('tenant');

                        if ($originalTenant !== null) {
                            tenancy()->initialize($originalTenant);
                        }
                    } finally {
                        DB::setDefaultConnection($originalConnection);
                    }
                }
            }

            return self::SUCCESS;
        } finally {
            foreach ($options as $name => $value) {
                $this->input->setOption($name, $value);
            }
        }
    }
}
