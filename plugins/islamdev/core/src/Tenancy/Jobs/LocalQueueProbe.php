<?php

namespace IslamDev\Core\Tenancy\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalQueueProbe implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $run,
        public int $recordId,
        public string $value,
        public ?string $expectedTenant,
        public bool $failOnce = false,
        public bool $alwaysFail = false,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if (! app()->environment('local') || preg_match('/\A[a-f0-9]{12}\z/', $this->run) !== 1) {
            throw new RuntimeException('This verification job is local-only.');
        }

        $actualTenant = tenancy()->initialized ? (string) tenancy()->tenant->getTenantKey() : null;

        if ($actualTenant !== $this->expectedTenant) {
            throw new RuntimeException('Unexpected tenant context.');
        }

        if ($this->alwaysFail) {
            throw new RuntimeException('Intentional terminal verification failure.');
        }

        DB::table('step6_'.$this->run)->updateOrInsert(
            ['id' => $this->recordId],
            ['value' => $this->value, 'attempts' => $this->attempts()],
        );

        if ($this->failOnce && $this->attempts() === 1) {
            throw new RuntimeException('Intentional retry after an idempotent write.');
        }
    }
}
