<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy;

use SensitiveParameterValue;

/** Physical resources only. The caller must register the restricted password separately. */
final readonly class ProvisionedTenant
{
    /**
     * @param  string  $id  Canonical UUID used for both PostgreSQL names.
     * @param  string  $label  Normalized DNS label.
     * @param  string  $serverId  Explicit placement.
     * @param  SensitiveParameterValue  $password  Non-serializable restricted password.
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $serverId,
        public SensitiveParameterValue $password,
    ) {}
}
