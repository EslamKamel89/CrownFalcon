# Step 10 — Test locale precedence and guest persistence

Status: instructions only; implementation and verification are pending.

Prerequisite: Step 09 implementation is reviewed and accepted. Scope: [Step 10](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-10--test-locale-precedence-and-guest-persistence). Follow the [shared workflow](../../docs/my%20ai%20assisted%20workflow.md).

## 1. Scope and preparation

Use the agreed simpler approach: framework-free resolver tests, HTTP/session tests, one stable test-only view including the real Core selector, and manual browser interaction checks. No browser plugin, dependency/lock changes, Docker changes, new base test class, Livewire test component, or playground probe is required. Existing root/package discovery already covers the new files. Leave production middleware, resolver, selector, and views unchanged.

Inspected versions: PHP 8.4 application target; Laravel 13.30.1, Pest 5.1.3, Laravel Pest plugin 5.0.1, Livewire 4.4.3, Filament 5.7.8, Stancl Tenancy 3.10.1. Boost `search-docs` is unavailable; [Laravel HTTP/view assertions](https://laravel.com/docs/13.x/http-tests) and [Pest datasets](https://pestphp.com/docs/datasets) were checked against official documentation. The adopted request flow comes from Aureus revision `36744b5972f2b0cfdf602bea5418bbb57acdc844`: [middleware](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/app/Http/Middleware/SetLocale.php), [selector](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/resources/views/filament/components/language-switcher.blade.php), and [tests](https://github.com/aureuserp/aureuserp/blob/36744b5972f2b0cfdf602bea5418bbb57acdc844/plugins/webkul/support/tests/Feature/Locale/SetLocaleMiddlewareTest.php).

Coverage boundaries: resolver inputs prove future user/scope precedence without requiring their schemas. HTTP checks prove actual query/session integration through the existing route and tenant/session guards. Step 08's existing guarded bootstrap tests remain the evidence for Core boot without database-backed optional/user/settings dependencies. No new test claims database-backed user-language persistence, JavaScript execution, worker restoration, RTL layout, or formatting.

Before implementation, restore the Step 09 playground from its exact backup if its temporary replacement is still present, following that guide's restoration procedure; preserve unrelated playground edits. Do not include temporary diagnostic edits in this step. Do not reset it from Git.

Run from the host checkout with the established development containers available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
mkdir -p plugins/islamdev/core/tests/Unit/Localization/Services plugins/islamdev/core/tests/Feature/Localization plugins/islamdev/core/tests/Fixtures/Localization
```

Confirm these generator/final test paths are absent; preserve any existing file rather than overwriting it:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:test LocaleResolverTest --pest --unit --no-interaction
mv tests/Unit/LocaleResolverTest.php plugins/islamdev/core/tests/Unit/Localization/Services/LocaleResolverTest.php
docker compose -f docker-compose.yaml exec -T app php artisan make:test CoreLocaleRequestsTest --pest --no-interaction
mv tests/Feature/CoreLocaleRequestsTest.php plugins/islamdev/core/tests/Feature/Localization/CoreLocaleRequestsTest.php
```

The only permanent changes are the two package test files, one package fixture view, and the existing `routes/testing.php`. No files are deleted. Existing fixtures/support, production code, and tracking documents stay unchanged.

## 2. Add the stable fixture page

The fixture displays the real translated message and resolved locale, and includes the production selector rather than duplicating its markup or resolution logic. Tests inspect semantic links and view data; they do not assert the platform/tenant home layouts or CSS classes.

**Create** `plugins/islamdev/core/tests/Fixtures/Localization/locale-page.blade.php` with these complete contents:

```blade
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $resolvedLocale) }}">
<head>
    <meta charset="utf-8">
    <title>Core locale test fixture</title>
</head>
<body>
    <main>
        <section id="locale-selector">
            @include('core::components.language-switcher')
        </section>
        <output id="active-locale">{{ $resolvedLocale }}</output>
        <p id="localized-message">{{ __('core::messages.welcome', ['application' => 'CrownFalcon']) }}</p>
    </main>
</body>
</html>
```

## 3. Extend the existing testing routes

**Replace** `routes/testing.php` with these complete contents:

```php
<?php

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Tests\Support\LivewireContextProbe;

if (app()->environment('testing')) {
    Livewire::component('testing.context-probe', LivewireContextProbe::class);
    $livewireProbe = function (): JsonResponse {
        return response()->json([
            'html' => Livewire::mount('testing.context-probe'),
            'csrf_token' => csrf_token(),
        ]);
    };

    $localePage = function (Request $request): View {
        return view()->file(
            base_path('plugins/islamdev/core/tests/Fixtures/Localization/locale-page.blade.php'),
            [
                'resolvedLocale' => app()->getLocale(),
                'sessionLocale' => $request->session()->get('locale'),
                'sessionId' => $request->session()->getId(),
                'sessionOwner' => $request->session()->get('_tenant_id'),
            ],
        );
    };

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->get('/test/locale', $localePage)
        ->name('test.platform.locale');

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->get('/test/livewire', $livewireProbe)
        ->name('test.platform.livewire');

    Route::domain('{tenant}.'.config('domains.platform'))
        ->middleware([
            'web',
            ScopeSessions::class,
        ])
        ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
        ->prefix('test')
        ->name('test.')
        ->group(function () use ($livewireProbe, $localePage): void {
            Route::get('/locale', $localePage)->name('locale');
            Route::get('/livewire', $livewireProbe)->name('livewire');
            Route::get('/ping', function () {
                return 'pong';
            })->name('ping');
            Route::get('/context', function () {
                return response()->json([
                    'tenant_id' => tenancy()->tenant->getTenantKey(),
                    'database' => DB::connection('tenant')
                        ->selectOne('SELECT current_database() AS name')->name,

                ]);
            })->name('context');
        });
}
```

Keep both existing testing-environment guards: this file checks `app()->environment('testing')`, and bootstrap loads it only in testing. The new paths are `/test/locale` on the platform and on valid registered tenant subdomains, with the same `web` and tenant session-owner boundaries as the other test routes. The route exposes diagnostic view data only in testing and never resolves a user or looks up settings.

## 4. Add framework-free resolver coverage

**Create** `plugins/islamdev/core/tests/Unit/Localization/Services/LocaleResolverTest.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Unit\Localization\Services;

use InvalidArgumentException;
use IslamDev\Core\Localization\Services\LocaleResolver;

/**
 * @return array<string, array{label: string, native: string, rtl: bool}>
 */
function step10LocaleRegistry(): array
{
    return [
        'en' => ['label' => 'English', 'native' => 'English', 'rtl' => false],
        'ar' => ['label' => 'Arabic', 'native' => 'العربية', 'rtl' => true],
        'pt_BR' => ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false],
        'fa' => ['label' => 'Persian', 'native' => 'فارسی', 'rtl' => true],
    ];
}

it('resolves the first supported preference using the shared precedence contract', function (
    mixed $query,
    mixed $session,
    mixed $user,
    mixed $scope,
    string $default,
    string $expected,
): void {
    $locale = (new LocaleResolver)->resolve(step10LocaleRegistry(), $default, $query, $session, $user, $scope);

    expect($locale)->toBe($expected);
})->with([
    'query before all persisted choices' => ['pt_BR', 'ar', 'fa', 'en', 'en', 'pt_BR'],
    'session before user and scope' => [null, 'ar', 'fa', 'pt_BR', 'en', 'ar'],
    'user before scope' => [null, null, 'fa', 'pt_BR', 'en', 'fa'],
    'scope before application' => [null, null, null, 'pt_BR', 'en', 'pt_BR'],
    'non-English application default' => [null, null, null, null, 'ar', 'ar'],
    'skip stale query' => ['zz', 'ar', 'fa', 'en', 'en', 'ar'],
    'skip stale session' => [null, 'zz', 'fa', 'en', 'en', 'fa'],
    'skip stale user' => [null, null, 'zz', 'pt_BR', 'en', 'pt_BR'],
    'skip stale scope' => [null, null, null, 'zz', 'ar', 'ar'],
]);

it('accepts only exact string registry keys', function (mixed $candidate): void {
    expect((new LocaleResolver)->supported($candidate, step10LocaleRegistry()))->toBeNull();
})->with([
    'missing' => [null],
    'array' => [['ar']],
    'integer' => [1],
    'boolean' => [true],
    'empty' => [''],
    'wrong case' => ['AR'],
    'whitespace' => [' ar '],
    'hyphen instead of configured underscore' => ['pt-BR'],
    'unsupported' => ['zz'],
]);

it('skips a preference after its locale has been disabled', function (): void {
    $registry = step10LocaleRegistry();
    unset($registry['pt_BR']);

    expect((new LocaleResolver)->resolve($registry, 'en', 'pt_BR', 'pt_BR', 'ar'))->toBe('ar');
});

it('rejects an invalid application default even when a supported preference exists', function (): void {
    expect(fn (): string => (new LocaleResolver)->resolve(step10LocaleRegistry(), 'zz', 'ar'))
        ->toThrow(InvalidArgumentException::class, 'The application default must reference an enabled locale.');
});
```

The strict whitespace/case cases exercise the resolver directly. HTTP query input still passes through Laravel’s existing request-normalization middleware; these tests do not redefine that behavior.

## 5. Add HTTP, selector, and real-session coverage

**Create** `plugins/islamdev/core/tests/Feature/Localization/CoreLocaleRequestsTest.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use App\Models\Tenant;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\RequestProbe;
use Tests\Support\StateProbe;
use Tests\TestCase;

/**
 * @param  array<string, string>  $cookies
 */
function step10VisitLocale(
    TestCase $test,
    StateProbe $probe,
    ?Tenant $tenant = null,
    string $query = '',
    array $cookies = [],
): TestResponse {
    app()->setLocale('en');

    return $probe->visit($test, $tenant, '/test/locale'.$query, $cookies);
}

/**
 * @return array<string, array{url: string, label: string, current: bool}>
 */
function step10SelectorLinks(TestResponse $response): array
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = [];

    foreach ($xpath->query('//*[@id="locale-selector"]//nav//a') as $anchor) {
        $url = $anchor->getAttribute('href');
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
        $locale = $query['lang'] ?? null;
        expect($locale)->toBeString();
        expect($links)->not->toHaveKey($locale);
        $links[$locale] = [
            'url' => $url,
            'label' => trim($anchor->textContent),
            'current' => $anchor->getAttribute('aria-current') === 'true',
        ];
    }

    return $links;
}

it('renders the application default without reading preference or settings tables', function (): void {
    $probe = new StateProbe([]);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    try {
        step10VisitLocale($this, $probe)
            ->assertOk()
            ->assertViewHas('resolvedLocale', 'en')
            ->assertViewHas('sessionLocale', null)
            ->assertSee('Welcome to CrownFalcon.');
        expect($queries)->toBe([]);
    } finally {
        $probe->cleanup();
    }
});

it('persists a supported selection and ignores invalid query input without overwriting it', function (string $invalidQuery): void {
    $probe = new StateProbe([]);

    try {
        $selected = step10VisitLocale($this, $probe, query: '?lang=ar');
        $selected->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        $cookies = $probe->cookies($selected);

        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        step10VisitLocale($this, $probe, query: $invalidQuery, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        step10VisitLocale($this, $probe, query: '?lang=en', cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'en');
    } finally {
        $probe->cleanup();
    }
})->with([
    'unsupported' => '?lang=zz',
    'array-shaped' => '?lang%5B%5D=en',
    'empty' => '?lang=',
]);

it('skips a stale session preference without silently rewriting it', function (): void {
    $probe = new StateProbe([]);

    try {
        $first = step10VisitLocale($this, $probe);
        $cookies = $probe->cookies($first);
        $probe->seedSession(null, $first->viewData('sessionId'), ['locale' => 'zz']);

        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'zz');
    } finally {
        $probe->cleanup();
    }
});

it('builds actual selector links from the registry and preserves host path and query parameters', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);

    try {
        $response = step10VisitLocale($this, $probe, $tenant, '?lang=ar&marker=keep&page=2');
        $response->assertOk();
        $links = step10SelectorLinks($response);
        expect(array_keys($links))->toBe(['en', 'ar']);
        expect($links['ar']['label'])->toBe('العربية');
        expect($links['ar']['current'])->toBeTrue();
        expect($links['en']['current'])->toBeFalse();
        $expectedHost = parse_url(RequestProbe::url('/test/locale', $tenant), PHP_URL_HOST);

        foreach ($links as $code => $link) {
            expect(parse_url($link['url'], PHP_URL_HOST))->toBe($expectedHost);
            expect(parse_url($link['url'], PHP_URL_PATH))->toBe('/test/locale');
            parse_str(parse_url($link['url'], PHP_URL_QUERY), $query);
            expect($query['lang'])->toBe($code);
            expect($query['marker'])->toBe('keep');
            expect($query['page'])->toBe('2');
        }
    } finally {
        $probe->cleanup();
    }
});

it('selects a configured third locale and falls back when it is later disabled', function (): void {
    $originalRegistry = config('app.supported_locales');
    $registry = $originalRegistry;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));
    $probe = new StateProbe([]);

    try {
        $response = step10VisitLocale($this, $probe, query: '?lang=pt_BR');
        $response->assertOk()->assertViewHas('resolvedLocale', 'pt_BR')->assertSee('Olá, CrownFalcon.');
        expect(step10SelectorLinks($response)['pt_BR']['label'])->toBe('Português (Brasil)');
        $cookies = $probe->cookies($response);
        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'pt_BR');

        config(['app.supported_locales' => $originalRegistry]);
        $disabled = step10VisitLocale($this, $probe, cookies: $cookies);
        $disabled->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'pt_BR');
        expect(step10SelectorLinks($disabled))->not->toHaveKey('pt_BR');
    } finally {
        config(['app.supported_locales' => $originalRegistry]);
        app()->setLocale('en');
        $probe->cleanup();
    }
});

it('keeps platform and tenant choices separate even with the same session ID and replayed cookie', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $selected = step10VisitLocale($this, $probe, $a, '?lang=ar');
        $selected->assertOk()->assertViewHas('sessionOwner', $a->id);
        $cookies = $probe->cookies($selected);
        $id = $selected->viewData('sessionId');
        step10VisitLocale($this, $probe, $b, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', null);
        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', null);

        $probe->seedSession($b, $id, ['locale' => 'en', '_tenant_id' => $b->id]);
        $probe->seedSession(null, $id, ['locale' => 'en']);
        foreach ([[$a, 'ar'], [$b, 'en'], [null, 'en'], [$a, 'ar']] as [$tenant, $locale]) {
            step10VisitLocale($this, $probe, $tenant, cookies: $cookies)
                ->assertOk()->assertViewHas('sessionId', $id)
                ->assertViewHas('resolvedLocale', $locale)->assertViewHas('sessionLocale', $locale);
        }
    } finally {
        $probe->cleanup();
    }
});

it('rejects a foreign tenant session before persisting a query preference', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $response = step10VisitLocale($this, $probe, $a);
        $cookies = $probe->cookies($response);
        $id = $response->viewData('sessionId');
        $probe->seedSession($a, $id, ['locale' => 'en', '_tenant_id' => $b->id]);

        step10VisitLocale($this, $probe, $a, '?lang=ar', $cookies)->assertForbidden();
        $probe->within($a, function () use ($id): void {
            $session = app('session')->driver();
            $session->setId($id);
            $session->start();
            expect($session->get('locale'))->toBe('en');
        });
    } finally {
        $probe->cleanup();
    }
});

it('does not change the authenticated user record when selecting a query language', function (): void {
    $probe = new StateProbe([]);
    $user = User::factory()->create(['password' => 'locale-test-password']);

    try {
        $guest = $probe->visit($this);
        $login = $probe->visit(
            $this,
            path: '/__step10/login',
            cookies: $probe->cookies($guest),
            method: 'POST',
            data: ['email' => $user->email, 'password' => 'locale-test-password'],
        );
        $login->assertOk()->assertJsonPath('user', $user->id);
        $before = $user->fresh()->getAttributes();
        $cookies = $probe->cookies($login);

        step10VisitLocale($this, $probe, query: '?lang=ar', cookies: $cookies)
            ->assertOk()->assertViewHas('sessionLocale', 'ar');
        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('user', $user->id);
        expect($user->fresh()->getAttributes())->toBe($before);
    } finally {
        $probe->cleanup();
        $user->delete();
    }
});

it('keeps the testing page unavailable for unknown tenants and invalid hosts', function (): void {
    $platform = config('domains.platform');

    foreach (['unknown-'.bin2hex(random_bytes(6)).'.', 'nested.invalid.', '-invalid.'] as $prefix) {
        $this->get('http://'.$prefix.$platform.'/test/locale')->assertNotFound();
    }
});
```

The HTTP helper explicitly resets the application locale to the deterministic English default before each request. Step 09 mutates ambient application locale; production reused-process restoration remains Steps 11–12. This reset isolates preference/persistence tests and must not be presented as evidence of lifecycle restoration. Existing global middleware still performs the actual session/auth/tenant reset.

The existing `StateProbe` tracks encrypted response cookies and session IDs, validates host-only cookies, seeds the actual scoped Redis sessions, and cleans them in `finally`. Core's inherited base owns tenant fixture cleanup. No array-session substitute or database-reset trait is added. Cookie replay exercises server-side boundary defenses; these HTTP tests do not simulate a browser's cookie-jar host policy.

The third-locale case reuses Step 08's permanent `pt_BR` catalogue fixture. The HTTP SQL observer asserts no application query occurs while serving the platform fixture page; the existing guarded bootstrap test separately proves Core initialization without database-manager access. Neither claim intercepts arbitrary direct PDO usage. Database-backed saved-language precedence is still later work.

## 6. Format and run focused checks

After all four files are saved, regenerate autoload metadata and format the PHP files, including newly untracked tests:

```bash
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --dev --optimize --strict-psr --no-interaction
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint routes/testing.php plugins/islamdev/core/tests/Unit/Localization/Services/LocaleResolverTest.php plugins/islamdev/core/tests/Feature/Localization/CoreLocaleRequestsTest.php --format agent
git diff --check
```

Expected: autoload/package discovery and formatting succeed. If dirty formatting touches unrelated files, preserve those edits and keep the review diff scoped. Do not modify production code to make an inaccurate test expectation pass.

Use the established isolated stack and keep tests serial. Assets must be built for existing Nginx regressions; if absent/stale, run `npm ci` and `npm run build` on the host first. Keep the same shell through cleanup:

```bash
locale_step10_project="crownfalcon-locale10-$(date +%s)-$$"
: "${locale_step10_project:?Testing project must be set}"
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Unit/Localization/Services/LocaleResolverTest.php --fail-on-skipped
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/Localization/CoreLocaleRequestsTest.php --fail-on-skipped
```

Expected: both files pass without skips. Each modified test must be rerun. The fixtures supply real PostgreSQL tenants and Redis sessions; never run tests on development data.

After any host-source correction, refresh the copied source before rerunning the affected file:

```bash
: "${locale_step10_project:?Testing project must be set}"
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/Localization/CoreLocaleRequestsTest.php --fail-on-skipped
```

Then run existing localization/bootstrap and routing/session regressions:

```bash
: "${locale_step10_project:?Testing project must be set}"
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreUnit,CoreFeature --fail-on-skipped
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Routing tests/Feature/TenantInfrastructure/Isolation/SessionIsolationTest.php --fail-on-skipped
```

Expected: existing translation parity, third-locale/fallback, no-database bootstrap, cache, discovery, host, session, and Livewire replay checks remain passing. Do not weaken safety bootstrap, tenant owner checks, or snapshot validation. No test-runner/browser configuration changes are needed.

## 7. Manual browser interaction checks

The isolated testing stack has no published browser port; do not change Docker or enable testing routes in development for these checks. Use the existing development platform/admin and already-provisioned tenant pages for ordinary UI interaction. The automated assertions above target the stable testing view, so later changes to home layouts do not invalidate them. Manual observations are separate evidence and do not run automatically.

1. On the configured platform home, select Arabic. Remove `lang` from the address and reload: the selected language and translated page text remain Arabic. Select English and repeat.
2. Add `marker=keep&page=2` to the current URL. Switch languages and confirm the host/path and both parameters remain intact. Try `lang=zz` and `lang[]=en`; a valid stored language must remain active, without an error page.
3. If two development tenants already exist, choose different languages on their homes. Reload without `lang`; verify each keeps its choice and correct tenant identity while the platform choice stays independent. Do not provision/reset development fixtures solely for this check. The automated HTTP test already covers A/B with disposable fixtures; report if the optional manual two-tenant check is unavailable.
4. On admin login, select Arabic, submit the empty login form, and confirm a Livewire validation response occurs. Click English afterward: the link must target the login page, not the POST-only Livewire update path. Confirm the form still works and there are no new browser-console errors. This is the essential real-panel integration check beyond the fixture-page tests.
5. With an existing permitted platform login, check the topbar selector and reload persistence. Do not add an administrator or change panel admission for this step; report if no existing authorized session is available.

Restore the browser language choices to their previous values. Do not claim RTL layout, all third-party translation coverage, user-record language persistence, or worker restoration from these checks.

## 8. Full regression, cleanup, and handoff

After focused tests pass, run the complete suite through the same isolated project:

```bash
: "${locale_step10_project:?Testing project must be set}"
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
git diff --check
git status --short
```

Expected: the full suite passes without skips. Record the actual counts/output; the guide is not evidence of execution.

After collecting results, delete only this disposable project's volumes:

```bash
: "${locale_step10_project:?Testing project must be set}"
docker compose -p "$locale_step10_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
unset locale_step10_project
```

The cleanup command is destructive to this isolated project's test data only. On failure, retain its exact project name/volumes for diagnosis if needed, then perform the same guarded cleanup when finished. Do not run it against the development Compose file. Test cases clean their own sessions/users/tenants in `finally` or the existing test base; no temporary playground or catalogue changes require restoration in this guide.

Provide the complete four-file diff, autoload/Pint results, focused/regression/full-suite results, and the manual browser observations with any unavailable checks explicitly identified. No test/style count is assumed. Step 10 and the fifth pair become complete only after review and accepted evidence. Wait for that review before Step 11; do not update tracking files or generate future steps as part of this implementation.

