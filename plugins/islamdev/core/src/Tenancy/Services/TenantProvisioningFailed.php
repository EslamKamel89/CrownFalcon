<?php

namespace IslamDev\Core\Tenancy\Services;

use RuntimeException;

class TenantProvisioningFailed extends RuntimeException
{
    /**
     * Describe a rejected or failed attempt using safe caller-facing information.
     * Cleanup warnings identify only resources owned by this attempt. Raw database
     * exceptions are deliberately not attached because they can contain secrets.
     */
    public function __construct(
        public readonly string $phase,
        string $message,
        public readonly ?string $cleanupWarning = null,
    ) {
        parent::__construct($message);
    }
}
