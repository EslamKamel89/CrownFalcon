<?php

namespace IslamDev\Core\Tenancy\Services;

final readonly class TenantProvisioningResult
{
    /**
     * Describe a healthy tenant without exposing its login password or model data.
     * The created flag is false when a healthy existing registration was reused.
     */
    public function __construct(
        public string $tenantId,
        public string $database,
        public bool $created,
    ) {}
}
