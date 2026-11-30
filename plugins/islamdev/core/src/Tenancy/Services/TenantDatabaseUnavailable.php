<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy\Services;

use RuntimeException;

final class TenantDatabaseUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The assigned tenant database is unavailable.');
    }
}
