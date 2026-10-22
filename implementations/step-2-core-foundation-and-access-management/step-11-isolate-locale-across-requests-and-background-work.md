# Step 11 — Isolate locale across requests and background work

Status: instructions only; implementation and verification are pending.

Prerequisite: Steps 09–10 are reviewed and complete. Scope: [Step 11](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-11--isolate-locale-across-requests-and-background-work). Follow the [shared workflow](../../docs/my%20ai%20assisted%20workflow.md). This guide changes one lifecycle capability; permanent new coverage follows separately in Step 12.

## 1. Prerequisites and boundaries

Inspected versions: Laravel 13.30.1, Package Tools 1.93.3, Stancl Tenancy 3.10.1, Pest 5.1.3, Filament 5.7.8, Livewire 4.4.3; PHP 8.4 application target. Boost documentation search confirmed queue lifecycle events and job middleware. Installed framework sources confirm that `Application::setLocale()` changes `app.locale` and the translator, `Worker::process()` dispatches `JobAttempted` in `finally`, and Stancl's `JobProcessing` listener initializes tenancy before the application's existing queue callback.

Aureus reference revision: `f899d1fdc18c882310d3bc6b0b8bb2d66cb81726`, inspected 2026-10-22. Preserve its [request selection flow](https://github.com/aureuserp/aureuserp/blob/f899d1fdc18c882310d3bc6b0b8bb2d66cb81726/app/Http/Middleware/SetLocale.php). The inspected middleware and [locale tests](https://github.com/aureuserp/aureuserp/blob/f899d1fdc18c882310d3bc6b0b8bb2d66cb81726/plugins/webkul/support/tests/Feature/Locale/SetLocaleMiddlewareTest.php) do not supply restoration across requests/exceptions/reused workers. Its [queued Chatter notification](https://github.com/aureuserp/aureuserp/blob/f899d1fdc18c882310d3bc6b0b8bb2d66cb81726/plugins/webkul/chatter/src/Notifications/ChatterDatabaseNotification.php) supplies no explicit recipient-locale policy. Lifecycle protection here is CrownFalcon's required extension, not copied upstream behavior.

Keep query → session → future user → future scope → application precedence and existing host/session/Livewire checks. Capture the validated deployment default once during Core boot, before request state can mutate it. Restore that baseline on every HTTP entry/exit, including early host/tenant failures. Within a request or explicit localized operation, use `try/finally` to restore the enclosing locale.

Jobs on the existing `central` and `tenant` connections enter with the owning-scope default after Stancl identifies their target. No scope settings store exists, so that default is currently the captured application default. Explicit recipient output uses the same Core context service and validates against the enabled registry at execution time; stale or absent recipient choices fall through to the scope/application default. Never copy ambient request locale into queue payloads. Existing job classes and serialized payloads remain unchanged.

Only five permanent PHP files change: the new Core `LocaleContext`, CoreServiceProvider, Core SetLocale, the existing HandleTenantRequests, and TenancyServiceProvider. No schemas, dependencies, route/view/test files, worker configuration, or tracking files change. The root playground is replaced temporarily for immediate verification and restored exactly afterward.

Run from the host checkout with the established development stack available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
```

Confirm both generator/final paths below are absent; preserve existing work:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:class LocaleContext --no-interaction
mv app/LocaleContext.php plugins/islamdev/core/src/Localization/Services/LocaleContext.php
```

Save all five files before exercising requests or refreshing workers.

## 2. Add the shared locale lifecycle service

**Create** `plugins/islamdev/core/src/Localization/Services/LocaleContext.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Localization\Services;

use Closure;
use Illuminate\Contracts\Foundation\Application;

final class LocaleContext
{
    public function __construct(
        private Application $application,
        private LocaleResolver $resolver,
        private readonly string $applicationDefault,
    ) {}

    public function defaultLocale(): string
    {
        return $this->applicationDefault;
    }

    public function scopeDefault(mixed $scopeLocale = null): string
    {
        return $this->resolver->resolve(
            supportedLocales: config('app.supported_locales'),
            defaultLocale: $this->applicationDefault,
            scopeLocale: $scopeLocale,
        );
    }

    public function reset(): void
    {
        $this->application->setLocale($this->scopeDefault());
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function run(mixed $locale, Closure $callback, mixed $scopeLocale = null): mixed
    {
        $resolved = $this->resolver->resolve(
            supportedLocales: config('app.supported_locales'),
            defaultLocale: $this->applicationDefault,
            queryLocale: $locale,
            scopeLocale: $scopeLocale,
        );
        $previous = $this->application->getLocale();

        try {
            $this->application->setLocale($resolved);

            return $callback();
        } finally {
            $this->application->setLocale($previous);
        }
    }
}
```

`run()` is the concrete API for explicitly localized output, including queued-job output. A caller passes its explicit recipient locale and places translation/rendering inside the callback. The service checks that value again when invoked, restores nested operations on success/failure, and does not query a user or settings table. Its optional scope argument uses the established resolver contract; future settings integration will supply the owning scope’s value. Current HTTP/queue boundaries supply no database-backed scope value. `reset()` establishes the neutral application baseline, not a previously active tenant/session choice.

**Replace** `plugins/islamdev/core/src/CoreServiceProvider.php` with these complete contents:

```php
<?php

namespace IslamDev\Core;

use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Override;
use Spatie\LaravelPackageTools\Package;

class CoreServiceProvider extends PackageServiceProvider
{
    public const string NAME = 'core';

    public function configurePackage(Package $package): void
    {
        $package->name(self::NAME)->hasTranslations()->hasViews();
    }

    #[Override]
    public function packageRegistered(): void
    {
        parent::packageRegistered();

        $this->app->singleton(LocaleContext::class, fn (): LocaleContext => new LocaleContext(
            $this->app,
            $this->app->make(LocaleResolver::class),
            config('app.locale'),
        ));
    }

    #[Override]
    public function bootingPackage(): void
    {
        parent::bootingPackage();

        LocaleConfiguration::validate(
            config('app.supported_locales'),
            config('app.locale'),
            config('app.fallback_locale'),
        );

        $this->app->make(LocaleContext::class);
    }
}
```

Eager resolution after validation freezes the deployment default while configuration is still pristine. Keep the service a singleton rather than a scoped binding: dropping scoped instances between worker jobs must not recapture an accidentally active locale. Configuration-cache boot still captures the serialized validated default. Changing deployment defaults requires the normal cache rebuild/worker refresh; no runtime configuration-management UI is added.

## 3. Restore locale around web requests

**Replace** `plugins/islamdev/core/src/Localization/Http/Middleware/SetLocale.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Localization\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    public function __construct(
        private LocaleResolver $resolver,
        private LocaleContext $locales,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $supportedLocales = config('app.supported_locales');
        $session = $request->session();
        $queryLocale = $this->resolver->supported($request->query('lang'), $supportedLocales);
        $locale = $this->resolver->resolve(
            supportedLocales: $supportedLocales,
            defaultLocale: $this->locales->defaultLocale(),
            queryLocale: $queryLocale,
            sessionLocale: $session->get('locale'),
        );

        if ($queryLocale !== null && $session->get('locale') !== $queryLocale) {
            $session->put('locale', $queryLocale);
        }

        return $this->locales->run($locale, fn (): Response => $next($request));
    }
}
```

**Replace** `app/Http/Middleware/HandleTenantRequests.php` with these complete contents:

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use IslamDev\Core\Localization\Services\LocaleContext;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\HttpFoundation\Response;

class HandleTenantRequests
{
    public function __construct(
        private Router $router,
        private LocaleContext $locales,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->locales->reset();
        $this->forgetRequestState();
        tenancy()->end();
        DomainTenantResolver::$currentDomain = null;

        try {
            $platform = config('domains.platform');
            $host = $request->getHost();

            if ($host === $platform) {
                return $next($request);
            }

            $pattern = '/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.'
                .preg_quote($platform, '/').'\z/';

            if (preg_match($pattern, $host) !== 1) {
                return $this->notFound();
            }

            // Match without dispatching; only the configured Livewire endpoints may be shared.
            $route = $this->router->getRoutes()->match($request);

            if (
                $route->getDomain() !== '{tenant}.'.$platform
                && ! $route->named('tenant-aware.livewire.update', 'tenant-aware.livewire.script')
            ) {
                return $this->notFound();
            }

            return app(InitializeTenancyBySubdomain::class)->handle(
                $request,
                function (Request $request) use ($next): Response {
                    // Open the connection now so even a page without queries fails on broken credentials.
                    DB::connection('tenant')->getPdo();

                    return $next($request);
                },
            );
        } catch (TenantCouldNotBeIdentifiedException) {
            return $this->notFound();
        } finally {
            try {
                tenancy()->end();
            } finally {
                try {
                    DomainTenantResolver::$currentDomain = null;
                    $this->forgetRequestState();
                } finally {
                    $this->locales->reset();
                }
            }
        }
    }

    private function forgetRequestState(): void
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Session::clearResolvedInstance('session');
        Auth::forgetGuards();
    }

    private function notFound(): Response
    {
        return response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
```

The existing global middleware resets the neutral baseline before host/tenant work and again after teardown, even if session/auth cleanup throws. Inner locale middleware keeps the selected language active during normal rendering and route exception handling, then restores the enclosing state. Existing middleware priority and panel registrations remain unchanged. Deferred/streamed output that renders after the request callback must explicitly wrap its rendering in `LocaleContext::run()` when introduced; this step adds no streamed endpoints.

## 4. Integrate with the existing queue lifecycle

**Replace** `app/Providers/TenancyServiceProvider.php` with these complete contents:

```php
<?php

declare(strict_types=1);

namespace App\Providers;

use App\Listeners\BootstrapTenancySafely;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Session;
use LogicException;
use IslamDev\Core\Localization\Services\LocaleContext;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

class TenancyServiceProvider extends ServiceProvider {
    // By default, no namespace is used to support the callable array syntax.
    public static string $controllerNamespace = '';

    public function events() {
        return [
            // Tenant events
            Events\CreatingTenant::class => [],
            Events\TenantCreated::class => [
                JobPipeline::make([
                    // Jobs\CreateDatabase::class,
                    // Jobs\MigrateDatabase::class,
                    // Jobs\SeedDatabase::class,

                    // Your own jobs to prepare the tenant.
                    // Provision API keys, create S3 buckets, anything you want!

                ])->send(function (Events\TenantCreated $event) {
                    return $event->tenant;
                })->shouldBeQueued(false), // `false` by default, but you probably want to make this `true` for production.
            ],
            Events\SavingTenant::class => [],
            Events\TenantSaved::class => [],
            Events\UpdatingTenant::class => [],
            Events\TenantUpdated::class => [],
            Events\DeletingTenant::class => [],
            Events\TenantDeleted::class => [
                // JobPipeline::make([
                //     Jobs\DeleteDatabase::class,
                // ])->send(function (Events\TenantDeleted $event) {
                //     return $event->tenant;
                // })->shouldBeQueued(false), // `false` by default, but you probably want to make this `true` for production.
            ],

            // Domain events
            Events\CreatingDomain::class => [],
            Events\DomainCreated::class => [],
            Events\SavingDomain::class => [],
            Events\DomainSaved::class => [],
            Events\UpdatingDomain::class => [],
            Events\DomainUpdated::class => [],
            Events\DeletingDomain::class => [],
            Events\DomainDeleted::class => [],

            // Database events
            Events\DatabaseCreated::class => [],
            Events\DatabaseMigrated::class => [],
            Events\DatabaseSeeded::class => [],
            Events\DatabaseRolledBack::class => [],
            Events\DatabaseDeleted::class => [],

            // Tenancy events
            Events\InitializingTenancy::class => [],
            Events\TenancyInitialized::class => [
                // Listeners\BootstrapTenancy::class,
                [BootstrapTenancySafely::class, 'bootstrap'],
            ],

            Events\EndingTenancy::class => [],
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
                [BootstrapTenancySafely::class, 'reset'],
            ],

            Events\BootstrappingTenancy::class => [],
            Events\TenancyBootstrapped::class => [],
            Events\RevertingToCentralContext::class => [],
            Events\RevertedToCentralContext::class => [],

            // Resource syncing
            Events\SyncedResourceSaved::class => [
                Listeners\UpdateSyncedResource::class,
            ],

            // Fired only when a synced resource is changed in a different DB than the origin DB (to avoid infinite loops)
            Events\SyncedResourceChangedInForeignDatabase::class => [],
        ];
    }

    public function register() {
        //
    }

    public function boot() {
        $this->bootEvents();
        $this->mapRoutes();

        $this->makeTenancyMiddlewareHighestPriority();
        $this->bootQueue();
    }
    protected function bootQueue() {
        Queue::createPayloadUsing(function (string $connection): array {
            if ($connection === 'tenant' && !tenancy()->initialized) {
                throw new LogicException('Initialize tenancy before dispatching to the tenant queue.');
            }
            return [];
        });
        Queue::before(function (JobProcessing $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }

            app(LocaleContext::class)->reset();

            if ($event->connectionName === 'tenant' && ! tenancy()->initialized) {
                throw new LogicException('A tenant queue job must have a resolvable tenant.');
            }
        });
        Event::listen(JobAttempted::class, function (JobAttempted $event): void {
            if (! in_array($event->connectionName, ['central', 'tenant'], true)) {
                return;
            }
            try {
                tenancy()->end();
            } finally {
                try {
                    DomainTenantResolver::$currentDomain = null;
                    app('session')->forgetDrivers();
                    app()->forgetInstance('session.store');
                    Session::clearResolvedInstance('session');
                    Auth::forgetGuards();
                } finally {
                    app(LocaleContext::class)->reset();
                }
            }
        });
    }
    protected function bootEvents() {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof JobPipeline) {
                    $listener = $listener->toListener();
                }

                Event::listen($event, $listener);
            }
        }
    }

    protected function mapRoutes() {
        $this->app->booted(function () {
            if (file_exists(base_path('routes/tenant.php'))) {
                Route::namespace(static::$controllerNamespace)
                    ->group(base_path('routes/tenant.php'));
            }
        });
    }

    protected function makeTenancyMiddlewareHighestPriority() {
        $tenancyMiddleware = [
            // Even higher priority than the initialization middleware
            Middleware\PreventAccessFromCentralDomains::class,

            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            Middleware\InitializeTenancyByDomainOrSubdomain::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,
        ];

        foreach (array_reverse($tenancyMiddleware) as $middleware) {
            $this->app[Kernel::class]->prependToMiddlewarePriority($middleware);
        }
    }
}
```

Stancl’s existing `JobProcessing` listener establishes the payload’s target tenant first; the application callback then selects the current application default, which is also the owning-scope default until scoped settings exist. `JobAttempted` runs after success, retryable failure, terminal failure, and ordinary initialization exceptions, and the nested `finally` restores locale even if tenancy/session teardown fails. Keep the existing tenant dispatch/processing guard, payload generator, queue connections, and event registration order. No dispatcher/session locale is added to payloads. Hard process termination cannot execute PHP finally blocks; the next worker boot starts from the validated default. Other queue connections and synchronous dispatch retain their existing behavior; explicit localized synchronous operations can use `LocaleContext::run()`.

For future recipient notifications/mail, prefer Laravel’s explicit locale support at the actual caller when such features exist. This step introduces no notification feature, `HasLocalePreference` user contract, or generic recipient lookup. The temporary queued job below demonstrates the working Core API without modifying existing production job classes.

## 5. Format and run existing focused regressions

After all five files are saved:

```bash
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --dev --optimize --strict-psr --no-interaction
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/src/Localization/Services/LocaleContext.php plugins/islamdev/core/src/Localization/Http/Middleware/SetLocale.php plugins/islamdev/core/src/CoreServiceProvider.php app/Http/Middleware/HandleTenantRequests.php app/Providers/TenancyServiceProvider.php --format agent
git diff --check
```

Expected: autoload/provider discovery and formatting pass. The explicit paths include the initially untracked service. Preserve unrelated changes touched by dirty formatting.

Use only the existing isolated testing environment. Ensure host assets exist for Nginx regressions; if needed run `npm ci` and `npm run build` first. Keep the same host shell through cleanup:

```bash
locale_step11_project="crownfalcon-locale11-$(date +%s)-$$"
: "${locale_step11_project:?Testing project must be set}"
docker compose -p "$locale_step11_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$locale_step11_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$locale_step11_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreUnit,CoreFeature --fail-on-skipped
docker compose -p "$locale_step11_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Routing tests/Feature/TenantInfrastructure/Isolation tests/Feature/TenantInfrastructure/Queues --fail-on-skipped
```

Expected: no skipped or failing cases. Existing Step 10 helper resets are historical isolation for those tests; do not remove/rewrite tests in this implementation step or treat them as proof of the new restoration behavior. Immediate new behavior is checked below; permanent coverage follows in Step 12.

## 6. Immediate request/exception and real reused-worker check

Back up the current root playground exactly, including uncommitted edits. The inspected playground contains the older translation diagnostics; do not assume Git is its correct restoration source:

```bash
locale_step11_playground_backup="$(mktemp -t crownfalcon-locale11-playground)"
cp -p playground.php "$locale_step11_playground_backup"
: "${locale_step11_playground_backup:?Playground backup must be set}"
```

Temporarily replace `playground.php` with the complete contents below. This single file defines both its controller and worker modes, so no additional throwaway PHP file or permanent test job is needed.

```php
<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use IslamDev\Core\Localization\Services\LocaleContext;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Process\Process;
use Tests\Support\TenantFixtures;

require __DIR__.'/plugins/islamdev/core/tests/bootstrap.php';

final class Step11LocaleDiagnosticJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $run,
        public ?string $expectedTenant,
        public ?string $recipientLocale,
        public bool $fail = false,
    ) {}

    public function handle(LocaleContext $locales): void
    {
        if (! app()->environment('testing') || preg_match('/\Alocale11_[a-f0-9]{12}\z/', $this->run) !== 1) {
            throw new RuntimeException('Unsafe locale diagnostic job.');
        }

        $tenant = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        if ($tenant !== $this->expectedTenant) {
            throw new RuntimeException('Unexpected diagnostic tenant.');
        }

        $before = app()->getLocale();
        $message = $locales->run($this->recipientLocale, fn (): string => __('core::messages.saved'));
        file_put_contents('/work/'.$this->run.'-jobs.jsonl', json_encode([
            'pid' => getmypid(),
            'tenant' => $tenant,
            'before' => $before,
            'after' => app()->getLocale(),
            'message' => $message,
        ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

        if ($this->fail) {
            app()->setLocale('ar');
            throw new RuntimeException('Intentional locale diagnostic failure.');
        }
    }
}

$app = require __DIR__.'/bootstrap/app.php';
$console = $app->make(ConsoleKernel::class);
$console->bootstrap();
$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$locales = $app->make(LocaleContext::class);
$check($locales->defaultLocale() === 'en', 'Run this diagnostic with APP_LOCALE=en.');

if (($argv[1] ?? '') === 'worker') {
    $run = $argv[2] ?? '';
    $check(preg_match('/\Alocale11_[a-f0-9]{12}\z/', $run) === 1, 'Invalid diagnostic queue.');
    Event::listen(JobAttempted::class, function (JobAttempted $event) use ($run): void {
        file_put_contents('/work/'.$run.'-attempts.jsonl', json_encode([
            'pid' => getmypid(),
            'locale' => app()->getLocale(),
            'translator' => app('translator')->getLocale(),
            'central' => ! tenancy()->initialized && DB::getDefaultConnection() === 'central',
            'exception' => $event->exception !== null,
        ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
    });
    $input = new ArrayInput([
        'command' => 'queue:work',
        'connection' => 'central',
        '--queue' => $run,
        '--max-jobs' => 5,
        '--max-time' => 20,
        '--sleep' => 1,
        '--tries' => 1,
        '--timeout' => 15,
        '--no-interaction' => true,
    ]);
    $status = $console->handle($input);
    $console->terminate($input, $status);
    exit($status);
}

$check(Artisan::call('migrate', ['--database' => 'central', '--no-interaction' => true]) === 0, Artisan::output());
$fixtures = new TenantFixtures;
$run = 'locale11_'.bin2hex(random_bytes(6));
$worker = null;
$http = $app->make(HttpKernel::class);
$visit = static function (string $host, string $path, int $status = 200) use ($app, $http, $check): string {
    $request = Request::create('http://'.$host.$path);
    $response = $http->handle($request);
    try {
        $check($response->getStatusCode() === $status, 'Unexpected diagnostic HTTP status.');
        $check($app->getLocale() === 'en', 'HTTP request leaked application locale.');
        $check(config('app.locale') === 'en', 'HTTP request changed the default.');
        $check(app('translator')->getLocale() === 'en', 'HTTP request leaked translator locale.');

        return $response->getContent();
    } finally {
        $http->terminate($request, $response);
    }
};

try {
    $a = $fixtures->create();
    $b = $fixtures->create();
    $platform = config('domains.platform');
    $hostA = $a->domains()->value('domain').'.'.$platform;
    $hostB = $b->domains()->value('domain').'.'.$platform;
    $html = $visit($hostA, '/test/locale?lang=ar');
    $check(str_contains($html, 'مرحبًا بك في CrownFalcon.'), 'Selected Arabic output was lost before rendering.');
    $html = $visit($hostB, '/test/locale');
    $check(str_contains($html, 'Welcome to CrownFalcon.'), 'Tenant B inherited Tenant A locale.');
    $html = $visit($platform, '/test/locale');
    $check(str_contains($html, 'Welcome to CrownFalcon.'), 'Platform inherited a tenant locale.');
    Route::domain('{tenant}.'.$platform)->middleware(['web', ScopeSessions::class])
        ->get('/test/locale-failure', function (): never {
            throw new RuntimeException('locale11-http-failure');
        });
    $app->make(ExceptionHandler::class)->renderable(function (RuntimeException $exception) {
        if ($exception->getMessage() === 'locale11-http-failure') {
            return response(__('core::messages.saved'), 500);
        }

        return null;
    });
    $failure = $visit($hostA, '/test/locale-failure?lang=ar', 500);
    $check($failure === 'تم حفظ التغييرات بنجاح.', 'Error response was not localized before restoration.');
    $visit('unknown-'.$run.'.'.$platform, '/', 404);

    try {
        $locales->run('ar', function () use ($locales, $check): void {
            $check(app()->getLocale() === 'ar', 'Explicit locale was not applied.');
            $locales->run('en', function (): never {
                throw new RuntimeException('nested-locale-diagnostic');
            });
        });
    } catch (RuntimeException $exception) {
        $check($exception->getMessage() === 'nested-locale-diagnostic', 'Unexpected nested error.');
    }
    $check(app()->getLocale() === 'en', 'Nested exceptional operation leaked locale.');

    foreach ([[$a, 'ar', false], [$b, null, false], [$a, 'ar', true], [null, null, false], [$b, 'zz', false]] as [$tenant, $recipient, $fail]) {
        tenancy()->end();
        if ($tenant !== null) {
            tenancy()->initialize($tenant);
        }
        app()->setLocale('ar');
        Queue::connection($tenant === null ? 'central' : 'tenant')->push(
            new Step11LocaleDiagnosticJob($run, $tenant?->id, $recipient, $fail),
            '',
            $run,
        );
    }
    tenancy()->end();
    $locales->reset();
    $worker = new Process([PHP_BINARY, base_path('playground.php'), 'worker', $run], base_path());
    $worker->setTimeout(45);
    $worker->mustRun();
    $read = static fn (string $suffix): array => array_map(
        static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
        file('/work/'.$run.$suffix.'.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
    );
    $jobs = $read('-jobs');
    $attempts = $read('-attempts');
    $check(count($jobs) === 5 && count($attempts) === 5, 'Not all five jobs/attempts were observed.');
    $check(count(array_unique(array_column($jobs, 'pid'))) === 1, 'The worker was not reused.');
    $check(array_column($jobs, 'tenant') === [$a->id, $b->id, $a->id, null, $b->id], 'Target scopes changed.');
    $check(array_column($jobs, 'message') === [
        'تم حفظ التغييرات بنجاح.', 'Changes saved successfully.', 'تم حفظ التغييرات بنجاح.',
        'Changes saved successfully.', 'Changes saved successfully.',
    ], 'Explicit/default/stale recipient output did not match.');
    foreach ($jobs as $job) {
        $check($job['before'] === 'en' && $job['after'] === 'en', 'A job inherited dispatcher/previous-job locale.');
    }
    foreach ($attempts as $attempt) {
        $check($attempt['locale'] === 'en' && $attempt['translator'] === 'en' && $attempt['central'], 'Attempt teardown leaked state.');
    }
    $check(array_column($attempts, 'exception') === [false, false, true, false, false], 'Failure/recovery sequence changed.');
    echo "Request output, localized exception, baseline restoration, explicit recipient output, stale recipient fallback, and five jobs in one reused worker: OK\n";
} finally {
    if ($worker !== null && $worker->isRunning()) {
        $worker->stop(1);
    }
    tenancy()->end();
    $locales->reset();
    try {
        Queue::connection('central')->clear($run);
        DB::connection('central')->table('failed_jobs')->where('queue', $run)->delete();
        $fixtures->cleanup();
    } finally {
        foreach (['-jobs', '-attempts'] as $suffix) {
            $path = '/work/'.$run.$suffix.'.jsonl';
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
```

The five diagnostic jobs share a unique Redis queue, never the normal `platform`/`tenants` queues. Tenant-produced payloads retain Stancl’s tenant identifier; the central-produced payload does not. One dedicated worker consumes that queue through the existing central Redis connection (both named connections use the same unprefixed queue transport), allowing tenant A → B → failing A → central → stale-recipient B in a single process. Target-scope assertions verify payload interpretation. No production queue routing/guards are weakened. The ordinary Compose workers do not consume this unique queue.

The intentional failure should be reported by the worker, but it must process the following jobs and exit successfully after five attempts. The diagnostic deletes only failed-job rows with its random queue name, clears only that queue, removes its two observation files, and cleans owned tenant fixtures. Diagnostic HTTP sessions exist only in this disposable project's Redis until volume cleanup. The probe registers its temporary route/error renderer only in its own process.

Refresh the copied source after saving the playground; run with explicit English diagnostic defaults so expectations are deterministic independently of the development default:

```bash
: "${locale_step11_project:?Testing project must be set}"
docker compose -p "$locale_step11_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$locale_step11_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php playground.php
```

Expected: exit status 0 and `Request output, localized exception, baseline restoration, explicit recipient output, stale recipient fallback, and five jobs in one reused worker: OK`. Do not confuse the expected worker failure report with failure of the diagnostic; missing observations, wrong output, or nonzero parent exit are failures. This is immediate evidence only, not Step 12 permanent coverage. No application locale reset occurs between the probe's HTTP visits.

Restore the exact playground backup after success **or failure**, then refresh the copied source again:

```bash
: "${locale_step11_playground_backup:?Playground backup must be set}"
cp -p "$locale_step11_playground_backup" playground.php
cmp playground.php "$locale_step11_playground_backup"
rm "$locale_step11_playground_backup"
unset locale_step11_playground_backup
: "${locale_step11_project:?Testing project must be set}"
docker compose -p "$locale_step11_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
```

If interrupted, retain the backup path and restore before further edits/tests. Do not reset playground from Git. If a process is forcibly killed before fixture cleanup, the disposable project cleanup below removes its remaining isolated resources; never weaken the test-environment guard to inspect development data.

## 7. Final regression and cleanup

After focused checks and the diagnostic pass, run the full suite serially:

```bash
: "${locale_step11_project:?Testing project must be set}"
docker compose -p "$locale_step11_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
git diff --check
git status --short
```

Expected: full suite passes without skips; report actual output/counts. If code changes after a failed check, reformat, refresh copied source, and rerun the affected check. No browser automation or new manual layout checks are needed for this lifecycle step; a quick existing language-selector reload can confirm visible behavior remains unchanged.

Clean up the disposable project after collecting evidence. This command **deletes its isolated test volumes**, including temporary sessions and any resources left by an interrupted probe:

```bash
: "${locale_step11_project:?Testing project must be set}"
docker compose -p "$locale_step11_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
unset locale_step11_project
```

On failure you may retain this project's volumes for diagnosis; record its exact name and perform the same guarded cleanup afterward. Never substitute the development Compose file/project or delete unrelated volumes.

## 8. Review handoff

Provide the complete five-file production diff, autoload/Pint output, focused and full-suite results, actual diagnostic output/exit status, and playground-restoration confirmation. No temporary probe code, failed-job rows, observation files, or diagnostic queue should become part of the feature. Do not update tracking documents or create Step 12 here.

Acceptance: deployment default remains stable; translated request/error output is produced before teardown; application/translator locale returns to baseline after requests and failed/successful named-queue attempts; a reused worker does not inherit dispatcher/previous-job locale; explicit and stale recipient choices use the shared validated context; existing tenancy/session/queue behavior remains intact. Later authentication/settings work supplies real user preferences/scope defaults, and later multi-server steps repeat lifecycle evidence across database servers. Wait for diff review before requesting Step 12.

