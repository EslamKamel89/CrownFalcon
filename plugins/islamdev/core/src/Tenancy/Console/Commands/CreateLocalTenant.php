<?php

namespace IslamDev\Core\Tenancy\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;

#[Signature('tenants:create-local {subdomain}')]
#[Description('Prepare a local tenant database and restricted login')]
class CreateLocalTenant extends Command
{
    /**
     * Provision the requested local/testing tenant and display the result.
     * Returns zero for a new or healthy existing tenant, one for rejection/failure.
     * The service validates input and context for every caller independently.
     */
    public function handle(TenantProvisioner $provisioner): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Tenant creation is allowed only in local/testing environments.');

            return self::FAILURE;
        }

        $label = (string) $this->argument('subdomain');

        try {
            $result = $provisioner->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $this->error($exception->getMessage());

            if ($exception->cleanupWarning !== null) {
                $this->error($exception->cleanupWarning);
            }

            return self::FAILURE;
        }

        if ($result->created) {
            $this->info(
                "Created {$label}: {$result->database}. Browser access remains disabled until Step 4."
            );
        } else {
            $this->info("Tenant {$label} already exists and is healthy; no data changed.");
        }

        return self::SUCCESS;
    }
}
