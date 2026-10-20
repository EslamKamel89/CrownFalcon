# Step 09 — Establish locale resolution and guest preference persistence

Status: instructions only; implementation and verification are pending.

Prerequisite: Steps 07–08 are reviewed and complete. Scope: [Step 09](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-09--establish-locale-resolution-and-guest-preference-persistence). Follow the [shared workflow](../../docs/my%20ai%20assisted%20workflow.md). Apply this guide manually; do not advance the tracking documents yet. Dedicated permanent coverage follows in Step 10 after review.

## 1. Prerequisites and adopted flow

Inspected installed versions: Laravel 13.30.1, Filament 5.7.8, Livewire 4.4.3, Package Tools 1.93.3, Stancl Tenancy 3.10.1, Pest 5.1.3. Application runtime target: PHP 8.4. Boost `search-docs` is unavailable in this session; middleware, render-hook and package-view APIs were checked against official documentation and the installed sources.

Aureus reference revision: `36744b5972f2b0cfdf602bea5418bbb57acdc844`. Sources: [SetLocale](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/app/Http/Middleware/SetLocale.php), [selector](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/resources/views/filament/components/language-switcher.blade.php), [web registration](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/bootstrap/app.php), [panel integration](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/app/Providers/Filament/CustomerPanelProvider.php), and [behavioral tests](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/plugins/webkul/support/tests/Feature/Locale/SetLocaleMiddlewareTest.php).

Adopt supported query `lang` → session `locale` → user preference → default. Query selection changes only the current session. Unsupported/non-string choices are ignored without overwriting a supported session choice. Selector links preserve the current host, path, and other query parameters and perform a full page load.

CrownFalcon adaptations: keep middleware/services/views in mandatory Core; retain strict locale configuration validation and existing session/host/Livewire protections. No user language column or scoped settings store exists yet, so request integration supplies neither; the resolver accepts explicit future user/scope inputs without reading schemas. A future scope default sits below user preference. Aureus's defensive invalid-configuration fallback is unnecessary under the validated deployment contract. Request/exception/worker restoration remains Steps 11–12, and document direction/formatting remains Steps 13–14.

The platform root currently renders the Laravel starter welcome view. Replace only its route target with a minimal translated Core home so guest switching has an observable result; retain the starter file unchanged. Tenant identity and the existing tenant route remain intact. Register the same selector on admin login and the panel topbar. No new routes, dependencies, authentication features, test files, or migrations are introduced.

Reference APIs: [Laravel middleware and priority](https://laravel.com/docs/13.x/middleware), [Filament render hooks](https://filamentphp.com/docs/5.x/advanced/render-hooks), [Package Tools views](https://github.com/spatie/laravel-package-tools#working-with-views).

Run from the host checkout with the existing development stack available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:middleware --help --no-interaction
```

Confirm the two temporary generator paths and final new files below are absent before generating; preserve unrelated work. Create directories inside the existing Core package only:

```bash
mkdir -p plugins/islamdev/core/src/Localization/Http/Middleware plugins/islamdev/core/resources/views/components plugins/islamdev/core/resources/views/localization
docker compose -f docker-compose.yaml exec -T app php artisan make:class LocaleResolver --no-interaction
mv app/LocaleResolver.php plugins/islamdev/core/src/Localization/Services/LocaleResolver.php
docker compose -f docker-compose.yaml exec -T app php artisan make:middleware SetLocale --no-interaction
mv app/Http/Middleware/SetLocale.php plugins/islamdev/core/src/Localization/Http/Middleware/SetLocale.php
rm plugins/islamdev/core/src/Localization/Http/Middleware/.gitkeep
```

The last command removes only the now-populated folder's empty marker. Save all files below before refreshing containers or exercising requests.

## 2. Add the resolver and request middleware

**Create** `plugins/islamdev/core/src/Localization/Services/LocaleResolver.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Localization\Services;

use InvalidArgumentException;

final class LocaleResolver
{
    /**
     * @param  array<string, array{label: string, native: string, rtl: bool, flag?: string}>  $supportedLocales
     */
    public function supported(mixed $candidate, array $supportedLocales): ?string
    {
        return is_string($candidate) && array_key_exists($candidate, $supportedLocales)
            ? $candidate
            : null;
    }

    /**
     * @param  array<string, array{label: string, native: string, rtl: bool, flag?: string}>  $supportedLocales
     */
    public function resolve(
        array $supportedLocales,
        string $defaultLocale,
        mixed $queryLocale = null,
        mixed $sessionLocale = null,
        mixed $userLocale = null,
        mixed $scopeLocale = null,
    ): string {
        if ($this->supported($defaultLocale, $supportedLocales) === null) {
            throw new InvalidArgumentException('The application default must reference an enabled locale.');
        }

        return $this->supported($queryLocale, $supportedLocales)
            ?? $this->supported($sessionLocale, $supportedLocales)
            ?? $this->supported($userLocale, $supportedLocales)
            ?? $this->supported($scopeLocale, $supportedLocales)
            ?? $defaultLocale;
    }
}
```

**Create** `plugins/islamdev/core/src/Localization/Http/Middleware/SetLocale.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Localization\Http\Middleware;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    public function __construct(
        private LocaleResolver $resolver,
        private Application $application,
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
            defaultLocale: config('app.locale'),
            queryLocale: $queryLocale,
            sessionLocale: $session->get('locale'),
        );

        if ($queryLocale !== null && $session->get('locale') !== $queryLocale) {
            $session->put('locale', $queryLocale);
        }

        if ($this->application->getLocale() !== $locale) {
            $this->application->setLocale($locale);
        }

        return $next($request);
    }
}
```

The middleware deliberately does not resolve a user or read `language`: tenant user tables/preferences are later work. Later authentication integration passes the authenticated boundary’s preference to this same resolver. Do not add persistent middleware replay for `SetLocale`; the actual Livewire update route already receives it through `web`.

## 3. Add translated selector and home resources

**Replace** `plugins/islamdev/core/resources/lang/en/messages.php` with these complete contents:

```php
<?php

return [
    'welcome' => 'Welcome to :application.',
    'saved' => 'Changes saved successfully.',
    'language' => 'Language',
    'platform_home' => 'Platform home',
    'tenant_id' => 'Tenant ID: :id',
    'tenant_connected' => 'Your tenant database is connected.',
];
```

**Replace** `plugins/islamdev/core/resources/lang/ar/messages.php` with these complete contents:

```php
<?php

return [
    'welcome' => 'مرحبًا بك في :application.',
    'saved' => 'تم حفظ التغييرات بنجاح.',
    'language' => 'اللغة',
    'platform_home' => 'الصفحة الرئيسية للمنصة',
    'tenant_id' => 'معرّف المستأجر: :id',
    'tenant_connected' => 'تم الاتصال بقاعدة بيانات المستأجر.',
];
```

**Create** `plugins/islamdev/core/resources/views/components/language-switcher.blade.php` with these complete contents:

```blade
@php
    $locales = config('app.supported_locales');
    $currentLocale = app()->getLocale();
@endphp

<nav wire:ignore aria-label="{{ __('core::messages.language') }}">
    <span>{{ __('core::messages.language') }}</span>
    <ul>
        @foreach ($locales as $code => $metadata)
            <li>
                <a
                    href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}"
                    lang="{{ str_replace('_', '-', $code) }}"
                    @if ($currentLocale === $code) aria-current="true" @endif
                >{{ $metadata['native'] }}</a>
            </li>
        @endforeach
    </ul>
</nav>
```

This intentionally plain selector needs no CSS/JavaScript dependency or flag assets. `wire:ignore` preserves the original page links when the login form rerenders through the Livewire POST endpoint. Language changes reload the page, rebuilding the translated label and selected state. Do not add `wire:navigate` to these links. Presentation styling and document direction remain later work.

**Create** `plugins/islamdev/core/resources/views/localization/platform-home.blade.php` with these complete contents:

```blade
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
</head>
<body>
    <main>
        @include('core::components.language-switcher')
        <h1>{{ __('core::messages.platform_home') }}</h1>
        <p>{{ __('core::messages.welcome', ['application' => config('app.name')]) }}</p>
    </main>
</body>
</html>
```

**Replace** `resources/views/tenant/home.blade.php` with these complete contents:

```blade
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $label }} — CrownFalcon</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <main>
        @include('core::components.language-switcher')
        <h1>{{ $label }}</h1>
        <p>{{ __('core::messages.tenant_id', ['id' => $tenantId]) }}</p>
        <p>{{ __('core::messages.tenant_connected') }}</p>
    </main>
</body>
</html>
```

**Replace** `plugins/islamdev/core/src/CoreServiceProvider.php` with these complete contents:

```php
<?php

namespace IslamDev\Core;

use IslamDev\Core\Localization\Services\LocaleConfiguration;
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
    public function bootingPackage(): void
    {
        parent::bootingPackage();

        LocaleConfiguration::validate(
            config('app.supported_locales'),
            config('app.locale'),
            config('app.fallback_locale'),
        );
    }
}
```

## 4. Connect web, tenant sessions, Livewire, and the existing panel

**Replace** `bootstrap/app.php` with these complete contents:

```php
<?php

use App\Http\Middleware\HandleTenantRequests;
use App\Http\Middleware\ScopeTenantLivewireSessions;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;
use Stancl\Tenancy\Middleware\ScopeSessions;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            if (app()->environment('testing')) {
                require __DIR__.'/../routes/testing.php';
            }
        }
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(HandleTenantRequests::class);
        $middleware->web(append: [SetLocale::class]);
        $middleware->prependToPriorityList(SubstituteBindings::class, SetLocale::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeSessions::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeTenantLivewireSessions::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

The priority additions leave session startup before both scope checks, place any applicable session-owner check before locale persistence, and apply locale before route bindings and endpoint validation. The existing global tenant identification still runs first. Leave `routes/tenant.php`, `AppServiceProvider`, Livewire snapshot hooks, and `ScopeTenantLivewireSessions` unchanged.

**Replace** `routes/web.php` with these complete contents:

```php
<?php

use Illuminate\Support\Facades\Route;

Route::domain(config('domains.platform'))->group(function (): void {
    Route::view('/', 'core::localization.platform-home')->name('platform.home');
});
```

**Replace** `app/Providers/Filament/AdminPanelProvider.php` with these complete contents:

```php
<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;

class AdminPanelProvider extends PanelProvider {
    public function panel(Panel $panel): Panel {
        return $panel
            ->default()
            ->id('admin')
            ->domain(config('domains.platform'))
            ->path('admin')
            ->login()
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): View => view('core::components.language-switcher'),
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_END,
                fn (): View => view('core::components.language-switcher'),
            )
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                SetLocale::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
```

The existing admin panel defines its own middleware stack, so it explicitly receives `SetLocale` after session startup. Livewire updates receive the middleware through the existing `web` update route; do not set `isPersistent: true`, which would rerun query selection against replayed page middleware. This step adds no Filament plugin, tenant panel, or profile preference operation.

## 5. Format and prepare the isolated verification project

Run after every file above has been saved:

```bash
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --dev --optimize --strict-psr --no-interaction
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/src/Localization/Services/LocaleResolver.php plugins/islamdev/core/src/Localization/Http/Middleware/SetLocale.php plugins/islamdev/core/src/CoreServiceProvider.php plugins/islamdev/core/resources/lang/en/messages.php plugins/islamdev/core/resources/lang/ar/messages.php bootstrap/app.php routes/web.php app/Providers/Filament/AdminPanelProvider.php --format agent
git diff --check
```

Expected: autoload/package discovery and formatting pass. Explicit Pint paths include initially untracked PHP files. No dependency or lock-file changes are required. Preserve unrelated edits that the dirty formatter may touch.

Keep the same host shell through all checks and cleanup. Existing Nginx/tenant views require built assets; if missing or stale, run `npm ci` then `npm run build` on the host. Prepare a disposable testing project; never run these checks against development data:

```bash
locale_step09_project="crownfalcon-locale09-$(date +%s)-$$"
: "${locale_step09_project:?Testing project must be set}"
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
```

Run existing regressions serially:

```bash
: "${locale_step09_project:?Testing project must be set}"
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreUnit,CoreFeature --fail-on-skipped
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Routing tests/Feature/TenantInfrastructure/Isolation/SessionIsolationTest.php --fail-on-skipped
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml run --rm tests php artisan route:list -vv --path=admin --no-interaction
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml run --rm tests php artisan route:list -vv --path=livewire --no-interaction
```

Expected: all existing tests pass without skips. Routes retain the platform domain, tenant domain constraints, and tenant-aware Livewire update route. The expanded middleware listing must include Core `SetLocale`; no language-change endpoint exists. Route output alone does not prove sorted runtime ordering; the existing foreign-session and Livewire replay tests must still pass.

## 6. Immediate resolver and real-session checks

Existing tests protect the earlier infrastructure but do not yet prove this new behavior. Use the root playground temporarily for the following immediate check; Step 10 will supply permanent tests. The current playground contains Step 07 diagnostics and must be restored exactly.

Back up on the host before replacing it:

```bash
locale_step09_playground_backup="$(mktemp -t crownfalcon-locale09-playground)"
cp -p playground.php "$locale_step09_playground_backup"
: "${locale_step09_playground_backup:?Playground backup must be set}"
```

Temporarily replace `playground.php` with these complete contents:

```php
<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Tests\Support\TenantFixtures;

require __DIR__.'/plugins/islamdev/core/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$resolver = $app->make(LocaleResolver::class);
$registry = config('app.supported_locales');
$defaultLocale = config('app.locale');
$originalLocale = $app->getLocale();
$check($resolver->resolve($registry, $defaultLocale, 'ar', 'en', 'en') === 'ar', 'Query precedence failed.');
$check($resolver->resolve($registry, $defaultLocale, null, 'ar', 'en') === 'ar', 'Session precedence failed.');
$check($resolver->resolve($registry, $defaultLocale, null, null, 'ar') === 'ar', 'Explicit future user input failed.');
$check($resolver->resolve($registry, $defaultLocale, ['ar'], 'ar') === 'ar', 'Non-string query was not ignored.');
$check($resolver->resolve($registry, $defaultLocale, 'zz', 'zz', 'zz') === $defaultLocale, 'Stale values did not fall through.');
$thirdRegistry = $registry;
$thirdRegistry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
$check($resolver->resolve($thirdRegistry, $defaultLocale, 'pt_BR') === 'pt_BR', 'Third locale was not accepted.');
$check($resolver->resolve($registry, $defaultLocale, 'pt_BR', 'pt_BR') === $defaultLocale, 'Disabled locale did not fall through.');
$check(Artisan::call('migrate', ['--database' => 'central', '--no-interaction' => true]) === 0, Artisan::output());
$fixtures = new TenantFixtures;
$http = $app->make(HttpKernel::class);
$cookieName = config('session.cookie');
$visit = static function (string $host, string $path, array $cookies = []) use ($app, $http, $defaultLocale, $cookieName, $check): array {
    // Step 11 owns reused-process locale restoration; reset between diagnostic requests explicitly.
    $app->setLocale($defaultLocale);
    $request = Request::create('http://'.$host.$path, 'GET', [], $cookies);
    $response = $http->handle($request);

    try {
        $check($response->getStatusCode() === 200, 'Unexpected HTTP status for '.$path.': '.$response->getStatusCode());
        $session = $request->session();
        $values = ['locale' => $session->get('locale'), 'owner' => $session->get('_tenant_id')];
        $nextCookies = $cookies;

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $cookieName) {
                $nextCookies[$cookieName] = $cookie->getValue();
                $check($cookie->getDomain() === '', 'Expected a host-only session cookie.');
            }
        }

        return ['html' => $response->getContent(), 'cookies' => $nextCookies, ...$values];
    } finally {
        $http->terminate($request, $response);
    }
};

try {
    $a = $fixtures->create();
    $b = $fixtures->create();
    $platform = config('domains.platform');
    $hostA = $a->domains()->firstOrFail()->domain.'.'.$platform;
    $hostB = $b->domains()->firstOrFail()->domain.'.'.$platform;
    $central = $visit($platform, '/?lang=en');
    $tenantA = $visit($hostA, '/?lang=ar&marker=keep');
    $check($tenantA['locale'] === 'ar', 'Tenant A query was not persisted.');
    $check($tenantA['owner'] === $a->getTenantKey(), 'Tenant A session owner changed.');
    $check(str_contains($tenantA['html'], 'تم الاتصال بقاعدة بيانات المستأجر.'), 'Tenant A did not render Arabic.');
    $check(str_contains($tenantA['html'], 'marker=keep'), 'Selector dropped an unrelated query parameter.');
    $again = $visit($hostA, '/', $tenantA['cookies']);
    $check($again['locale'] === 'ar', 'Tenant A session did not persist.');
    $invalid = $visit($hostA, '/?lang=zz', $again['cookies']);
    $check($invalid['locale'] === 'ar', 'Unsupported query overwrote the session.');
    $nonString = $visit($hostA, '/?lang%5B%5D=en', $invalid['cookies']);
    $check($nonString['locale'] === 'ar', 'Array query overwrote the session.');
    $tenantB = $visit($hostB, '/?lang=en');
    $check($tenantB['locale'] === 'en', 'Tenant B choice was not persisted.');
    $replayed = $visit($hostB, '/', $tenantA['cookies']);
    $check($replayed['locale'] === null, 'Tenant A cookie leaked its preference into B.');
    $centralReplay = $visit($platform, '/', $tenantA['cookies']);
    $check($centralReplay['locale'] === null, 'Tenant A cookie leaked its preference into platform.');
    $centralAgain = $visit($platform, '/', $central['cookies']);
    $check($centralAgain['locale'] === 'en', 'Platform choice changed.');
    $aFinal = $visit($hostA, '/', $tenantA['cookies']);
    $check($aFinal['locale'] === 'ar', 'Other scopes changed Tenant A preference.');
    $login = $visit($platform, '/admin/login?lang=ar');
    $check(str_contains($login['html'], 'core::messages.language') === false, 'Selector translation was unresolved.');
    $check(str_contains($login['html'], 'اللغة'), 'Login selector did not render Arabic.');
    echo "Resolver precedence, ignored inputs, third/disabled locale, real session persistence, platform/A/B separation, selector links, and login integration: OK\n";
} finally {
    try {
        $fixtures->cleanup();
    } finally {
        $app->setLocale($originalLocale);
    }
}
```

Refresh the copied source after saving the playground and run it inside the same isolated project:

```bash
: "${locale_step09_project:?Testing project must be set}"
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml run --rm tests php playground.php
```

Expected: exit status 0 and the single `Resolver precedence, ignored inputs, third/disabled locale, real session persistence, platform/A/B separation, selector links, and login integration: OK` line, apart from ordinary container startup output. The diagnostic creates disposable tenants through the existing fixture helper and removes them in `finally`. Its session keys remain only in this disposable project's Redis volume until the cleanup below. It does not query future user/settings tables or prove worker/exception locale restoration. The explicit locale reset between requests is diagnostic isolation, not production lifecycle implementation.

Restore the exact backup after success **or failure**, before making another code change or rerunning existing tests:

```bash
: "${locale_step09_playground_backup:?Playground backup must be set}"
cp -p "$locale_step09_playground_backup" playground.php
cmp playground.php "$locale_step09_playground_backup"
rm "$locale_step09_playground_backup"
unset locale_step09_playground_backup
: "${locale_step09_project:?Testing project must be set}"
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
```

If interrupted, retain the backup path and restore before continuing; do not reset playground from Git. If a probe failed, preserve its output and correct the current step before proceeding. Do not accept its expected output as actual evidence.

## 7. Browser check and final regression

The testing stack has no published browser port. After the isolated checks above pass, inspect the already-running development platform/tenant pages using existing provisioned development tenants; do not create/delete development fixtures or run diagnostic PHP there. This ordinary UI check changes only that browser's language session choices. Use the configured project host, not a guessed domain.

- On the platform home, select Arabic, then open the same page without `lang`: the translated heading and selected language remain Arabic. Select English to restore the previous choice.
- On two existing tenant homes, choose different languages. Reload each without `lang`; verify each retains its own choice and tenant identity. The platform choice must remain independent.
- Add an unrelated query parameter to the home page, switch languages, and verify the host/path/parameter remain intact. Unsupported `lang=zz` and array-shaped `lang[]=en` must leave the previous valid choice unchanged.
- On admin login, select Arabic. Submit the empty login form to trigger a Livewire validation response. Inspect/click the selector: links must still target `/admin/login`, never the Livewire update endpoint. Switching back to English must work. Confirm the Livewire request succeeds without cross-tenant replay errors and without new console errors.
- If an existing authorized platform session is available, verify the same selector appears in the admin topbar and session-only switching works. Do not add an administrator, change panel admission, or claim database-backed language persistence for this step.

Direction, full third-party translation parity, and localized formatting are not acceptance claims here. Restore browser language choices to their previous values.

Request the complete regression suite after focused checks pass:

```bash
: "${locale_step09_project:?Testing project must be set}"
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
git diff --check
git status --short
```

Expected: complete suite passes without skips. Do not invent test/assertion counts; report actual output.

Clean up this disposable testing project after collecting results. This command **deletes only its isolated test volumes**, including diagnostic sessions; it must never target the development Compose file/project:

```bash
: "${locale_step09_project:?Testing project must be set}"
docker compose -p "$locale_step09_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
unset locale_step09_project
```

If verification fails, restore the playground first. You may retain this project's volumes for diagnosis, but record its exact name and execute the same guarded cleanup when finished. Do not remove unrelated Docker volumes. No temporary translation files, routes, or cache probes were created in the host checkout.

## 8. Review handoff

Provide the complete implementation diff, including added files and the removed middleware `.gitkeep`; dependency/autoload and Pint results; focused and complete-suite output; the actual diagnostic output/exit status; playground-restoration confirmation; and browser results or specific missing checks. The implementation changes exactly the two new classes, three views (two Core-owned and the existing tenant home), two message catalogues, CoreServiceProvider, bootstrap/app.php, routes/web.php, AdminPanelProvider, and the empty marker deletion. Playground replacement is temporary and must not appear as feature implementation.

Acceptance requires supported query/session resolution, actual scoped persistence, ignored invalid inputs, registry-generated links, Core translation/view registration, working login links after Livewire updates, and preserved existing isolation regressions. No authenticated preference/settings schema or lifecycle-restoration claim is made. Stop for review; Step 09 is not complete merely because this guide exists, and Step 10 is not generated here.

