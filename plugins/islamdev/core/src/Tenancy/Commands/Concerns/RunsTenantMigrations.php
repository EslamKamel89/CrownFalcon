<?php

namespace IslamDev\Core\Tenancy\Commands\Concerns;

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantMigrationPaths;
use LogicException;
use Throwable;

trait RunsTenantMigrations
{
    /**
     * Run one migration operation per explicitly selected tenant and restore the caller.
     *
     * @param  callable(list<string>): int  $operation
     * @param  class-string  $startingEvent
     * @param  class-string  $completedEvent
     */
    private function runTenantMigrations(callable $operation, string $startingEvent, string $completedEvent): int
    {
        $options = $this->options();
        $selected = $options['tenants'] ?? [];
        if (! is_array($selected) || $selected === []) {
            $this->error('Supply at least one tenant ID with --tenants.');

            return self::INVALID;
        }

        foreach ($selected as $id) {
            if (! is_string($id) || trim($id) === '') {
                $this->error('Each --tenants value must be a tenant ID.');

                return self::INVALID;
            }
        }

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

                if (in_array($name, ['tenants', 'path', 'realpath', 'database', 'schema-path'], true)) {
                    continue;
                }

                if ($this->getDefinition()->hasOption($name) && ! $this->input->hasParameterOption($parameter)) {
                    $this->input->setOption($name, $value);
                }
            }

            foreach ($selected as $id) {
                $tenant = tenancy()->find($id);

                if (! $tenant instanceof Tenant) {
                    throw new LogicException('A selected tenant could not be found.');
                }

                try {
                    if (tenancy()->initialized && tenancy()->tenant->getTenantKey() === $tenant->getTenantKey()) {
                        tenancy()->end();
                    }

                    tenancy()->initialize($tenant);
                    $paths = $this->laravel->make(TenantMigrationPaths::class)->resolve($tenant);
                    DB::connection('tenant')->getPdo();

                    $this->line('Tenant: '.$tenant->getTenantKey());
                    event(new $startingEvent($tenant));
                    $status = $operation($paths);

                    if ($status !== self::SUCCESS) {
                        return $status;
                    }

                    event(new $completedEvent($tenant));
                } finally {
                    tenancy()->end();

                    if ($originalTenant !== null) {
                        try {
                            tenancy()->initialize($originalTenant);
                        } catch (Throwable $exception) {
                            tenancy()->end();

                            throw $exception;
                        }
                    }

                    DB::setDefaultConnection($originalConnection);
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
