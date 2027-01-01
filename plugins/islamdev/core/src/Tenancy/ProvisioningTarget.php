<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy;

use SensitiveParameterValue;

/** One operator login paired with its validated placement for this attempt only. */
final readonly class ProvisioningTarget
{
    /**
     * @param  array{host:string, port:int}  $endpoint  Direct PostgreSQL destination.
     * @param  SensitiveParameterValue  $login  Protected operator username and password.
     */
    public function __construct(public array $endpoint, public SensitiveParameterValue $login) {}
}
