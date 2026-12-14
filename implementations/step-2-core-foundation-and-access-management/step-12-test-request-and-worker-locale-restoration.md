# Step 12 — Test request and worker locale restoration

Status: instructions only; implementation and verification are pending.

Prerequisite: Step 11 implementation is reviewed and accepted. Scope: [Step 12](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-12--test-request-and-worker-locale-restoration). Follow the [shared workflow](../../docs/my%20ai%20assisted%20workflow.md).

## 1. Scope and preparation

Use existing Pest, the Core Feature base, PostgreSQL/Redis fixtures, `StateProbe`, and the stable `/test/locale` page. Add one Feature test file, one package-owned test job, and one permanent worker fixture. No production code, existing tests, routes, views, dependencies, Docker configuration, playground, or tracking files change. Do not remove Step 10's explicit resets; the new requests below deliberately do not use its helper or reset locale between visits.

Inspected versions: Laravel 13.30.1, Pest 5.1.3, Package Tools 1.93.3, Stancl Tenancy 3.10.1, PHP 8.4 application target. Boost search is unavailable in this session. API references: [Laravel request/view/exception assertions](https://laravel.com/docs/13.x/http-tests), [queue lifecycle](https://laravel.com/docs/13.x/queues#job-events), and installed Worker/Stancl sources. Aureus revision `f899d1fdc18c882310d3bc6b0b8bb2d66cb81726` remains the research baseline: its [SetLocale](https://github.com/aureuserp/aureuserp/blob/f899d1fdc18c882310d3bc6b0b8bb2d66cb81726/app/Http/Middleware/SetLocale.php) provides selection, while restoration is CrownFalcon's extension.

Core already captures the deployment default once, wraps localized operations in `finally`, and resets HTTP/named-queue boundaries. The tests must assert actual translated output, restored application/config/translator state, and real worker reuse, including failure and stale recipient preferences. A second worker starts with a locale disabled after dispatch; this tests revalidation at execution rather than copying the dispatcher's configuration. Distinct tenant scope defaults remain later settings work; current scope defaults equal the application default.

Run from the host checkout with the existing development stack available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:job --help --no-interaction
mkdir -p plugins/islamdev/core/tests/Helpers plugins/islamdev/core/tests/Feature/Localization
```

Confirm the generated and final new paths below are absent before proceeding; preserve any existing work:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:job LocaleLifecycleProbeJob --no-interaction
mv app/Jobs/LocaleLifecycleProbeJob.php plugins/islamdev/core/tests/Helpers/LocaleLifecycleProbeJob.php
docker compose -f docker-compose.yaml exec -T app php artisan make:test LocaleLifecycleTest --pest --no-interaction
mv tests/Feature/LocaleLifecycleTest.php plugins/islamdev/core/tests/Feature/Localization/LocaleLifecycleTest.php
```

The worker script is permanent test support, like the existing loader/localization subprocess fixtures, and is created directly below. It is not a temporary executable diagnostic. The package test namespace is already autoloaded and Core Feature discovery is already configured.

## 2. Add the queued test job

**Create** `plugins/islamdev/core/tests/Helpers/LocaleLifecycleProbeJob.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Localization\Services\LocaleContext;
use RuntimeException;

final class LocaleLifecycleProbeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $run,
        public int $sequence,
        public ?string $expectedTenant,
        public ?string $recipientLocale,
        public bool $fail = false,
    ) {}

    public function handle(LocaleContext $locales): void
    {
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
    private function record(array $data): void
    {
        $written = file_put_contents('/work/'.$this->run.'.jsonl', json_encode([
            'sequence' => $this->sequence,
            'pid' => getmypid(),
            ...$data,
        ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

        if ($written === false) {
            throw new RuntimeException('Could not record locale lifecycle output.');
        }
    }
}
```

The job records output inside the explicit locale callback, records restoration afterward even on failure, and deliberately leaves an alternate locale active. Worker-boundary cleanup must remove that contamination. It reads the actual active database and checks the expected tenant; no fake queue or manually fired processing event can satisfy the test.

## 3. Add the bounded real-worker fixture

**Create** `plugins/islamdev/core/tests/Helpers/locale-worker.php` with these complete contents:

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use Symfony\Component\Console\Input\ArrayInput;

require dirname(__DIR__).'/bootstrap.php';

[$script, $run, $count, $thirdMode] = $argv;
if (
    preg_match('/\Alocale12_[a-f0-9]{12}\z/', $run) !== 1
    || ! ctype_digit($count) || (int) $count < 1 || (int) $count > 10
    || ! in_array($thirdMode, ['enabled', 'disabled'], true)
) {
    throw new RuntimeException('Invalid locale worker arguments.');
}

$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$locales = $app->make(LocaleContext::class);
$baseline = $locales->defaultLocale();
$registry = config('app.supported_locales');
if ($thirdMode === 'enabled') {
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
} else {
    unset($registry['pt_BR']);
}
config(['app.supported_locales' => $registry]);
LocaleConfiguration::validate($registry, $baseline, config('app.fallback_locale'));
app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));

Event::listen(JobAttempted::class, function (JobAttempted $event) use ($run, $baseline): void {
    $written = file_put_contents('/work/'.$run.'.jsonl', json_encode([
        'type' => 'attempt',
        'pid' => getmypid(),
        'locale' => app()->getLocale(),
        'config' => config('app.locale'),
        'translator' => app('translator')->getLocale(),
        'central' => ! tenancy()->initialized && DB::getDefaultConnection() === 'central',
        'baseline' => $baseline,
        'message' => __('core::messages.welcome', ['application' => 'CrownFalcon']),
        'exception' => $event->exception === null ? null : $event->exception->getMessage(),
    ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

    if ($written === false) {
        throw new RuntimeException('Could not record locale attempt teardown.');
    }
});

$input = new ArrayInput([
    'command' => 'queue:work',
    'connection' => 'central',
    '--queue' => $run,
    '--max-jobs' => (int) $count,
    '--max-time' => 30,
    '--sleep' => 1,
    '--tries' => 1,
    '--timeout' => 20,
    '--no-interaction' => true,
]);
$status = $kernel->handle($input);
$kernel->terminate($input, $status);
exit($status);
```

The worker uses only the unique test queue. Tenant and central Redis connections share the unprefixed queue transport; tenant-produced payloads retain Stancl’s tenant identifier, while central-produced payloads do not. Consuming this dedicated mixed queue through the existing central connection proves scope switching in one process without changing production queue configuration or weakening tenant-connection guards. Normal Compose workers do not consume it. The observer is registered after application boot so it sees state after existing `JobAttempted` cleanup. The fixture’s third-locale registry is deterministic test configuration; it does not alter production files or bypass default/fallback validation.

## 4. Add lifecycle Feature coverage

**Create** `plugins/islamdev/core/tests/Feature/Localization/LocaleLifecycleTest.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tests\Helpers\LocaleLifecycleProbeJob;
use RuntimeException;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Symfony\Component\Process\Process;
use Tests\Support\RequestProbe;
use Tests\Support\StateProbe;

function step12AssertNeutral(): void
{
    expect(app()->getLocale())->toBe('en');
    expect(config('app.locale'))->toBe('en');
    expect(app('translator')->getLocale())->toBe('en');
    RequestProbe::assertCentral();
}

it('retains its boot default and restores nested localized output including exceptions', function (): void {
    $locales = app(LocaleContext::class);

    try {
        app()->setLocale('ar');
        expect($locales->defaultLocale())->toBe('en');
        expect($locales->scopeDefault())->toBe('en');
        $result = $locales->run('en', function () use ($locales): string {
            try {
                $locales->run('ar', function (): never {
                    expect(__('core::messages.saved'))->toBe('تم حفظ التغييرات بنجاح.');
                    throw new RuntimeException('nested-step12');
                });
            } catch (RuntimeException $exception) {
                expect($exception->getMessage())->toBe('nested-step12');
                expect(app()->getLocale())->toBe('en');
            }

            return __('core::messages.saved');
        });
        expect($result)->toBe('Changes saved successfully.');
        expect(app()->getLocale())->toBe('ar');
        expect(app('translator')->getLocale())->toBe('ar');
    } finally {
        $locales->reset();
    }
    step12AssertNeutral();
});

it('restores third-locale output and validates stale explicit values against the current registry', function (): void {
    $locales = app(LocaleContext::class);
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));

    try {
        expect($locales->run('pt_BR', fn (): string => __('core::messages.welcome', ['application' => 'CrownFalcon'])))
            ->toBe('Olá, CrownFalcon.');
        step12AssertNeutral();
        config(['app.supported_locales' => $original]);
        expect($locales->run('pt_BR', fn (): string => __('core::messages.saved')))
            ->toBe('Changes saved successfully.');
        expect($locales->run('zz', fn (): string => __('core::messages.saved'), 'ar'))
            ->toBe('تم حفظ التغييرات بنجاح.');
        step12AssertNeutral();
    } finally {
        config(['app.supported_locales' => $original]);
        $locales->reset();
    }
});

it('renders A then B then platform in one application without resetting locale between requests', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $first = $probe->visit($this, $a, '/test/locale?lang=ar');
        $first->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertSee('مرحبًا بك في CrownFalcon.');
        $cookies = $probe->cookies($first);
        step12AssertNeutral();
        $probe->visit($this, $b, '/test/locale')
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertSee('Welcome to CrownFalcon.');
        step12AssertNeutral();
        $probe->visit($this, path: '/test/locale')
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertSee('Welcome to CrownFalcon.');
        step12AssertNeutral();
        $probe->visit($this, $a, '/test/locale', $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar');
        step12AssertNeutral();
    } finally {
        $probe->cleanup();
    }
});

it('renders a localized exception before restoring state and handles the next request normally', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);
    Route::domain('{tenant}.'.config('domains.platform'))->middleware(['web', ScopeSessions::class])
        ->get('/test/locale-step12-error', function (): never {
            throw new RuntimeException('step12-http-error');
        });
    app(ExceptionHandler::class)->renderable(function (RuntimeException $exception) {
        if ($exception->getMessage() === 'step12-http-error') {
            return response(__('core::messages.saved'), 500);
        }

        return null;
    });
    Exceptions::fake();

    try {
        $probe->visit($this, $tenant, '/test/locale-step12-error?lang=ar')
            ->assertInternalServerError()->assertSee('تم حفظ التغييرات بنجاح.');
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'step12-http-error');
        step12AssertNeutral();
        $probe->visit($this, path: '/test/locale')->assertOk()->assertSee('Welcome to CrownFalcon.');
        step12AssertNeutral();
    } finally {
        $probe->cleanup();
    }
});

it('restores the default after early host rejection and failed tenant initialization', function (): void {
    $tenant = $this->tenantFixtures->create();
    $password = $tenant->tenancy_db_password;
    Exceptions::fake();

    try {
        app()->setLocale('ar');
        $this->get('http://invalid.nested.'.config('domains.platform').'/test/locale')->assertNotFound();
        step12AssertNeutral();
        DB::connection('central')->table('tenants')->where('id', $tenant->id)
            ->update(['tenancy_db_password' => 'step12-invalid-password']);
        app()->setLocale('ar');
        $this->getJson(RequestProbe::url('/test/locale', $tenant))->assertInternalServerError();
        step12AssertNeutral();
    } finally {
        DB::connection('central')->table('tenants')->where('id', $tenant->id)
            ->update(['tenancy_db_password' => $password]);
    }
});

it('restores locale across tenant central and failed jobs in one real reused worker', function (string $default): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $run = 'locale12_'.bin2hex(random_bytes(6));
    $journal = '/work/'.$run.'.jsonl';
    $process = null;
    $originalRegistry = config('app.supported_locales');
    $registry = $originalRegistry;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    $neutralMessage = $default === 'en' ? 'Welcome to CrownFalcon.' : 'مرحبًا بك في CrownFalcon.';

    try {
        expect(Queue::connection('central')->size($run))->toBe(0);
        $cases = [
            [$a, 'tenant', 'ar', false],
            [$b, 'tenant', 'en', false],
            [$a, 'central', null, false],
            [$b, 'tenant', 'pt_BR', false],
            [$a, 'tenant', 'ar', true],
            [null, 'central', null, false],
        ];
        foreach ($cases as $index => [$tenant, $connection, $recipient, $fail]) {
            tenancy()->end();
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }
            app()->setLocale($default === 'en' ? 'ar' : 'en');
            Queue::connection($connection)->push(new LocaleLifecycleProbeJob(
                $run, $index + 1, $connection === 'central' ? null : $tenant?->id, $recipient, $fail,
            ), '', $run);
        }
        tenancy()->end();
        app(LocaleContext::class)->reset();
        $process = new Process([
            PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'), $run, '6', 'enabled',
        ], base_path(), ['APP_LOCALE' => $default, 'APP_FALLBACK_LOCALE' => $default], timeout: 60);
        $process->mustRun();
        $this->assertFileExists($journal);
        $rows = array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        expect($rows)->toHaveCount(18);
        expect(array_unique(array_column($rows, 'pid')))->toHaveCount(1);
        $outputs = array_values(array_filter($rows, static fn (array $row): bool => $row['type'] === 'output'));
        $callbacks = array_values(array_filter($rows, static fn (array $row): bool => $row['type'] === 'callback-restored'));
        $attempts = array_values(array_filter($rows, static fn (array $row): bool => $row['type'] === 'attempt'));
        expect(array_column($outputs, 'sequence'))->toBe([1, 2, 3, 4, 5, 6]);
        expect(array_column($outputs, 'tenant'))->toBe([$a->id, $b->id, null, $b->id, $a->id, null]);
        expect(array_column($outputs, 'database'))->toBe([
            $a->tenancy_db_name, $b->tenancy_db_name, config('database.connections.central.database'),
            $b->tenancy_db_name, $a->tenancy_db_name, config('database.connections.central.database'),
        ]);
        expect(array_column($outputs, 'active'))->toBe(['ar', 'en', $default, 'pt_BR', 'ar', $default]);
        expect(array_column($outputs, 'message'))->toBe([
            'مرحبًا بك في CrownFalcon.', 'Welcome to CrownFalcon.', $neutralMessage,
            'Olá, CrownFalcon.', 'مرحبًا بك في CrownFalcon.', $neutralMessage,
        ]);
        expect(array_column($outputs, 'before'))->toBe(array_fill(0, 6, $default));
        expect(array_column($callbacks, 'locale'))->toBe(array_fill(0, 6, $default));
        expect(array_column($attempts, 'exception'))->toBe([null, null, null, null, 'Intentional locale lifecycle failure.', null]);
        foreach ($attempts as $attempt) {
            expect($attempt['locale'])->toBe($default);
            expect($attempt['config'])->toBe($default);
            expect($attempt['translator'])->toBe($default);
            expect($attempt['central'])->toBeTrue();
            expect($attempt['message'])->toBe($neutralMessage);
        }
        expect(DB::connection('central')->table('failed_jobs')->where('queue', $run)->count())->toBe(1);
    } finally {
        if ($process !== null && $process->isRunning()) {
            $process->stop(1);
        }
        tenancy()->end();
        config(['app.supported_locales' => $originalRegistry]);
        app(LocaleContext::class)->reset();
        try {
            Queue::connection('central')->clear($run);
            DB::connection('central')->table('failed_jobs')->where('queue', $run)->delete();
        } finally {
            if (is_file($journal)) {
                unlink($journal);
            }
        }
    }
})->with(['English baseline' => 'en', 'Arabic baseline' => 'ar']);

it('revalidates a queued recipient after its locale was disabled before worker execution', function (): void {
    $tenant = $this->tenantFixtures->create();
    $run = 'locale12_'.bin2hex(random_bytes(6));
    $journal = '/work/'.$run.'.jsonl';
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    $process = null;

    try {
        tenancy()->initialize($tenant);
        Queue::connection('tenant')->push(new LocaleLifecycleProbeJob($run, 1, $tenant->id, 'pt_BR'), '', $run);
        tenancy()->end();
        config(['app.supported_locales' => $original]);
        $process = new Process([
            PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'), $run, '1', 'disabled',
        ], base_path(), ['APP_LOCALE' => 'en', 'APP_FALLBACK_LOCALE' => 'en'], timeout: 60);
        $process->mustRun();
        $this->assertFileExists($journal);
        $rows = array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        expect($rows)->toHaveCount(3);
        expect($rows[0]['active'])->toBe('en');
        expect($rows[0]['message'])->toBe('Welcome to CrownFalcon.');
        expect($rows[1]['locale'])->toBe('en');
        expect($rows[2]['locale'])->toBe('en');
        expect($rows[2]['translator'])->toBe('en');
        expect($rows[2]['central'])->toBeTrue();
        expect($rows[2]['exception'])->toBeNull();
    } finally {
        if ($process !== null && $process->isRunning()) {
            $process->stop(1);
        }
        tenancy()->end();
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        try {
            Queue::connection('central')->clear($run);
            DB::connection('central')->table('failed_jobs')->where('queue', $run)->delete();
        } finally {
            if (is_file($journal)) {
                unlink($journal);
            }
        }
    }
});
```

The HTTP tests use the existing fixture page and real selector without Step 10's request helper. The exception route and render callback exist only in that test's application instance; no production exception handler or route file changes. `Exceptions::fake()` follows the existing request-isolation convention for reporting while normal exception rendering remains active. Early failures verify entry/teardown behavior before locale-selection middleware can run.

The real worker matrix runs twice, with English and Arabic deployment defaults. It checks database/tenant scope, recipient output, callback restoration, queue-attempt cleanup, a terminal failure followed by successful work, and one PID across the entire sequence. Its deliberately contaminated locale must be cleared by production hooks. The stale-recipient test dispatches while the locale is enabled and starts a worker with that locale absent. Normal default queues and existing Compose worker gates are untouched. Each process is bounded; cleanup stops it before deleting only its own queue/failed rows/journal. The inherited Feature base owns tenant fixture cleanup. No framework fake can replace the queue/worker boundary here.

## 5. Format and execute focused tests

After saving all three files:

```bash
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --dev --optimize --strict-psr --no-interaction
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/tests/Helpers/LocaleLifecycleProbeJob.php plugins/islamdev/core/tests/Helpers/locale-worker.php plugins/islamdev/core/tests/Feature/Localization/LocaleLifecycleTest.php --format agent
git diff --check
```

Expected: autoload/package discovery and formatting pass, including initially untracked files. Preserve unrelated developer edits. Existing discovery needs no changes; all new Feature cases inherit the package base. The worker's environment is validated by the same safety bootstrap as existing subprocess fixtures.

Use only the isolated testing stack, with serial execution. Existing routing/Nginx regressions need built host assets; if missing/stale, run `npm ci` then `npm run build` before startup. Keep the same shell through cleanup:

```bash
locale_step12_project="crownfalcon-locale12-$(date +%s)-$$"
: "${locale_step12_project:?Testing project must be set}"
docker compose -p "$locale_step12_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$locale_step12_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$locale_step12_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact plugins/islamdev/core/tests/Feature/Localization/LocaleLifecycleTest.php --fail-on-skipped
```

The parent HTTP/context cases deliberately use a deterministic English deployment default, established before Core boot by these environment arguments. Worker subprocesses explicitly test both English and Arabic defaults. This does not bypass configuration validation or mutate development data. Expected: all cases pass with no skips; intentional failures occur only inside the controlled request/job scenarios, with subsequent output and teardown asserted.

If a test changes, reformat it and refresh the copied source before rerunning:

```bash
: "${locale_step12_project:?Testing project must be set}"
docker compose -p "$locale_step12_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$locale_step12_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact plugins/islamdev/core/tests/Feature/Localization/LocaleLifecycleTest.php --fail-on-skipped
```

Then run the existing Core and infrastructure regressions:

```bash
: "${locale_step12_project:?Testing project must be set}"
docker compose -p "$locale_step12_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact --testsuite=CoreUnit,CoreFeature --fail-on-skipped
docker compose -p "$locale_step12_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact tests/Feature/TenantInfrastructure/Routing tests/Feature/TenantInfrastructure/Isolation tests/Feature/TenantInfrastructure/Queues --fail-on-skipped
```

Expected: existing translations, configuration-cache/no-database boot, query/session selection, session replay, queue routing/failure, and worker lifecycle checks remain passing. Do not weaken environment guards or alter production code merely to satisfy an incorrect test. Report a genuine implementation defect and stay on this pair if one appears.

## 6. Full suite, cleanup, and review

After focused checks pass, run the complete regression suite serially:

```bash
: "${locale_step12_project:?Testing project must be set}"
docker compose -p "$locale_step12_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact --fail-on-skipped
git diff --check
git status --short
```

Record actual results and counts. No browser automation or new manual layout verification is needed to establish this lifecycle behavior; the selected simpler PHP/HTTP approach remains in place. Visible direction/formatting checks belong to Steps 13–14. These tests do not claim hard-kill cleanup or multi-server verification; later worker/server steps repeat the relevant evidence across servers.

After collecting results, delete only this disposable testing project's volumes:

```bash
: "${locale_step12_project:?Testing project must be set}"
docker compose -p "$locale_step12_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
unset locale_step12_project
```

This cleanup deletes isolated test data only. If a worker/test is killed before `finally`, retain the project's exact name for diagnosis if necessary and perform this guarded cleanup when finished; do not target development or unrelated Docker volumes. No playground restoration or temporary host-file cleanup is required.

Provide the full three-file diff, autoload/Pint results, focused and full-suite output, and any worker failures/cleanup limitations. Actual translated observations, one-process reuse, and teardown assertions are the evidence; generated code is not proof that checks ran. Stop for review. Step 12 and the sixth pair are complete only after the diff and required results are accepted; do not change tracking files or generate Step 13 in this step.

