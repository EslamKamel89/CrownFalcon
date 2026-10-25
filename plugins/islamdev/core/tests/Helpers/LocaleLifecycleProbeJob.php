<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Localization\Services\LocaleContext;
use RuntimeException;

class LocaleLifecycleProbeJob implements ShouldQueue {
    use Queueable;


    public function __construct(
        public string $run,
        public int $sequence,
        public ?string $expectedTenant,
        public ?string $recipientLocale,
        public bool $fail = false,
    ) {
        //
    }


    public function handle(LocaleContext $locales): void {
        require base_path('tests/bootstrap.php');
        if (preg_match('/\Alocale12_[a-f0-9]{12}\z/', $this->run) !== 1) {
            throw new RuntimeException('Invalid locale lifecycle run.');
        }
        $tenant = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        if ($tenant !== $this->expectedTenant) {
            throw new RuntimeException('Unexpected locale lifecycle tenant.');
        }
        $before = app()->getLocale();
        try {
            $locales->run($this->recipientLocale, function () use ($tenant, $before): void {
                $this->record([
                    'type' => 'output',
                    'tenant' => $tenant,
                    'database' => DB::selectOne('SELECT current_database() AS name')->name,
                    'before' => $before,
                    'active' => app()->getLocale(),
                    'message' => __('core::messages.welcome', ['application' => 'CrownFalcon']),
                ]);

                if ($this->fail) {
                    throw new RuntimeException('Intentional locale lifecycle failure.');
                }
            });
        } finally {
            $this->record(['type' => 'callback-restored', 'locale' => app()->getLocale()]);
            app()->setLocale($locales->defaultLocale() === 'en' ? 'ar' : 'en');
        }
    }
    /**
     * @param  array<string, mixed>  $data
     */
    private function record(array $data): void {
        $written = file_put_contents('/work/' . $this->run . '.jsonl', json_encode([
            'sequence' => $this->sequence,
            'pid' => getmypid(),
            ...$data,
        ], JSON_THROW_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX);

        if ($written === false) {
            throw new RuntimeException('Could not record locale lifecycle output.');
        }
    }
}
