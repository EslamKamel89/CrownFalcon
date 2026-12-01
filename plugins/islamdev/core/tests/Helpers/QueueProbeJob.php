<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\Security\Models\User;
use RuntimeException;

class QueueProbeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $run,
        // Identify the row this job should create or update.
        public int $record,
        // The tenant ID this job expects to run under.
        //
        // "?string" means a string or null is allowed.
        // null means the job must run in the central/platform context.
        public ?string $expectedTenant,
        // Select whether this job deliberately fails:
        //
        // ''       = normal execution
        // 'always' = fail on every attempt
        // 'once'   = fail on the first attempt, then succeed on retry
        public string $failure = '',
    ) {}

    public function handle(): void
    {
        static $workerIdentity;
        $workerIdentity ??= gethostname().':'.getmypid().':'.bin2hex(random_bytes(8));
        if (! app()->environment('testing') || ! preg_match('/\Astep11_[a-f0-9]{12}\z/', $this->run)) {
            throw new RuntimeException('Test queue job outside its isolated environment.');
        }
        // This job does not initialize tenancy itself.
        // Stancl should already have initialized it from the queue payload.
        $actual = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        if ($actual !== $this->expectedTenant) {
            throw new RuntimeException('Wrong queue tenant context.');
        }
        // Tenant jobs use their tenant ID; central jobs use "central".
        $marker = $actual ?? 'central';
        if (Cache::get($this->run) !== $marker || Storage::disk('local')->get($this->run.'/seed.txt') !== $marker) {
            throw new RuntimeException('Wrong cache or filesystem context.');
        }
        if (app('session')->driver()->get('step11_user') !== null || Auth::guard()->hasUser()) {
            throw new RuntimeException('Previous job leaked session or authentication state.');
        }
        app('session')->driver()->put('step11_user', $marker);
        Auth::guard()->setUser(User::factory()->make(['id' => 987654]));

        if ($this->failure === 'always') {
            throw new RuntimeException('Intentional terminal Step 11 failure.');
        }

        DB::table($this->run)->updateOrInsert(['id' => $this->record], [
            'marker' => $marker,
            'database_name' => DB::selectOne('SELECT current_database() AS name')->name,
            'attempts' => $this->attempts(),
            'worker' => $workerIdentity,
        ]);
        if ($this->failure === 'once' && $this->attempts() === 1) {
            throw new RuntimeException('Intentional retry after an idempotent write.');
        }
    }
}
