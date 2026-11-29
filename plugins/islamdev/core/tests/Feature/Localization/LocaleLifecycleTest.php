<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tests\Helpers\LocaleLifecycleProbeJob;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\StateProbe;
use RuntimeException;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Symfony\Component\Process\Process;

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
                $run,
                $index + 1,
                $connection === 'central' ? null : $tenant?->id,
                $recipient,
                $fail,
            ), '', $run);
        }
        tenancy()->end();
        app(LocaleContext::class)->reset();
        $process = new Process([
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'),
            $run,
            implode(',', array_column($cases, 1)),
            'enabled',
        ], base_path(), ['APP_LOCALE' => $default, 'APP_FALLBACK_LOCALE' => $default], timeout: 60);
        $process->mustRun();
        $this->assertFileExists($journal);
        $rows = array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
        expect($rows)->toHaveCount(18);
        expect(array_unique(array_column($rows, 'pid')))->toHaveCount(1);
        $outputs = array_values(array_filter($rows, static fn (array $row): bool => $row['type'] === 'output'));
        $callbacks = array_values(array_filter($rows, static fn (array $row): bool => $row['type'] === 'callback-restored'));
        $attempts = array_values(array_filter($rows, static fn (array $row): bool => $row['type'] === 'attempt'));
        expect(array_column($outputs, 'sequence'))->toBe([1, 2, 3, 4, 5, 6]);
        expect(array_column($outputs, 'tenant'))->toBe([$a->id, $b->id, null, $b->id, $a->id, null]);
        expect(array_column($outputs, 'database'))->toBe([
            $a->tenancy_db_name,
            $b->tenancy_db_name,
            config('database.connections.central.database'),
            $b->tenancy_db_name,
            $a->tenancy_db_name,
            config('database.connections.central.database'),
        ]);
        expect(array_column($outputs, 'active'))->toBe(['ar', 'en', $default, 'pt_BR', 'ar', $default]);
        expect(array_column($outputs, 'message'))->toBe([
            'مرحبًا بك في CrownFalcon.',
            'Welcome to CrownFalcon.',
            $neutralMessage,
            'Olá, CrownFalcon.',
            'مرحبًا بك في CrownFalcon.',
            $neutralMessage,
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
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Helpers/locale-worker.php'),
            $run,
            'tenant',
            'disabled',
        ], base_path(), ['APP_LOCALE' => 'en', 'APP_FALLBACK_LOCALE' => 'en'], timeout: 60);
        $process->mustRun();
        $this->assertFileExists($journal);
        $rows = array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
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
