<?php

declare(strict_types=1);

namespace IslamDev\Core;

/** Keep the two migration owners separate regardless of the working directory. */
final class CoreMigrationPaths
{
    /**
     * Supply Laravel's default migration discovery and central setup.
     *
     * @return string Absolute path to the central directory.
     */
    public static function central(): string
    {
        return dirname(__DIR__).'/database/migrations/central';
    }

    /**
     * Supply Core's tenant directory for provisioning and pending checks.
     *
     * @return string Absolute path to the tenant directory.
     */
    public static function tenant(): string
    {
        return dirname(__DIR__).'/database/migrations/tenant';
    }
}
