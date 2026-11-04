<?php

namespace IslamDev\Core\Tenancy\Services;

use Illuminate\Filesystem\Filesystem;
use IslamDev\Core\CoreServiceProvider;
use LogicException;
use Stancl\Tenancy\Contracts\Tenant;

class TenantMigrationPaths
{
    /**
     * Provide the filesystem reader used to inspect migration filenames.
     *
     * Input: a filesystem service. No tenant or database connection is needed.
     * Output: no return value. This only stores the service; it changes no files.
     *
     * @param  Filesystem  $files  The service used to find migration files in eligible directories.
     */
    public function __construct(private Filesystem $files) {}

    /**
     * Return the validated migration directories allowed for this tenant operation.
     *
     * Input: a tenant object, which may not have been saved yet. Configuration,
     * the eligibility implementation and current filesystem contents affect the result.
     * Output: absolute directory paths, not migration files. Core is first;
     * repeated paths pointing to the same directory appear only once.
     *
     * Reads directories and migration filenames to check for conflicting names.
     * Does not run migrations, query tenant state or remember a previous result.
     *
     * @param  Tenant  $tenant  The tenant whose migration directories are being requested.
     * @return list<string> Existing, readable, eligible directories with Core first.
     *
     * @throws LogicException If paths are invalid, Core is missing, central directories
     *                        are included, or different directories contain the same migration name.
     */
    final public function resolve(Tenant $tenant): array
    {
        $directories = $this->eligiblePaths($tenant);
        $paths = [];
        $identities = [];
        $core = realpath(CoreServiceProvider::tenantMigrationPath());
        $central = realpath(CoreServiceProvider::centralMigrationPath());
        $root = realpath(database_path('migrations'));

        if ($core === false || $central === false || $directories === []) {
            throw new LogicException('Tenant migration directories are not configured correctly.');
        }

        foreach ($directories as $directory) {
            if (! is_string($directory) || ! str_starts_with($directory, DIRECTORY_SEPARATOR)) {
                throw new LogicException('Tenant migration paths must be absolute directories.');
            }

            $path = realpath($directory);

            if ($path === false || ! is_dir($path) || ! is_readable($path)) {
                throw new LogicException('Tenant migration directory does not exist or is unreadable.');
            }

            if ($path === $root || $path === $central || str_starts_with($path, $central.DIRECTORY_SEPARATOR)) {
                throw new LogicException('Central migration directories are not eligible for tenant operations.');
            }

            if (in_array($path, $paths, true)) {
                continue;
            }

            $paths[] = $path;

            foreach ($this->files->glob($path.'/*_*.php') as $file) {
                $identity = basename($file, '.php');

                if (isset($identities[$identity])) {
                    throw new LogicException('Duplicate eligible tenant migration identity: '.$identity);
                }

                $identities[$identity] = $file;
            }
        }

        if (! in_array($core, $paths, true)) {
            throw new LogicException('Core must remain eligible for every tenant migration operation.');
        }

        return [$core, ...array_values(array_filter($paths, fn (string $path): bool => $path !== $core))];
    }

    /**
     * Provide the candidate migration directories for the supplied tenant.
     *
     * Input: a tenant object. This default implementation does not inspect it;
     * it reads the configured Core baseline. Future implementations may use it
     * to select additional directories for that specific tenant.
     * Output: the configured directory list before normalization and validation.
     * This method reads configuration only and has no side effects.
     *
     * @param  Tenant  $tenant  The tenant for which directory eligibility may be extended.
     * @return list<string> Candidate directory paths, not migration filenames.
     *
     * @throws LogicException If the configured baseline is not a list.
     */
    protected function eligiblePaths(Tenant $tenant): array
    {
        $paths = config('tenancy.migration_parameters.--path');
        if (! is_array($paths) || ! array_is_list($paths)) {
            throw new LogicException('Configure the Core tenant migration path baseline as a list.');
        }

        return $paths;
    }
}
