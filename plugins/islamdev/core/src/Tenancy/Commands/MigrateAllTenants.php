<?php

namespace IslamDev\Core\Tenancy\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Models\Tenant;
use Throwable;

#[Signature('tenants:migrate-all {--batch=10 : Number of tenant IDs to read at a time}')]
#[Description('Run pending migrations for all registered tenants, stopping on the first failure')]
class MigrateAllTenants extends Command
{
    public function handle(): int
    {
        $batch = filter_var($this->option('batch'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($batch === false) {
            $this->error('--batch must be a positive integer.');

            return self::INVALID;
        }

        if (tenancy()->initialized || DB::getDefaultConnection() !== config('tenancy.database.central_connection')) {
            $this->error('Run tenant migrations from the central application context.');

            return self::FAILURE;
        }

        $completed = 0;
        $tenantId = null;

        try {
            foreach (Tenant::query()->select('id')->lazyById($batch) as $tenant) {
                $tenantId = (string) $tenant->getTenantKey();
                $this->info("Migrating tenant {$tenantId}.");

                $status = $this->call('tenants:migrate', [
                    '--tenants' => [$tenantId],
                    '--force' => true,
                    '--no-interaction' => true,
                ]);

                if ($status !== self::SUCCESS) {
                    $this->error("Tenant {$tenantId} failed with exit code {$status}. Completed {$completed} tenant(s).");

                    return $status;
                }

                $completed++;
                $tenantId = null;
            }
        } catch (Throwable $exception) {
            report($exception);
            $operation = $tenantId === null ? 'Reading tenant IDs' : "Migrating tenant {$tenantId}";
            $this->error("{$operation} failed. Completed {$completed} tenant(s). See the application log for details.");

            return self::FAILURE;
        }

        $this->info("Completed migrations for {$completed} tenant(s).");

        return self::SUCCESS;
    }
}
