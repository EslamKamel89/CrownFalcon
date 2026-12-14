# Step 52 — Test panel entry boundaries

Apply after the accepted [Step 51 implementation](step-51-establish-platform-and-tenant-panel-entry-points.md). Follow the [approved Step 52 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-52--test-panel-entry-boundaries). Platform uses `/admin` and `web`. Each registered tenant uses `/workspace` and `tenant`. The tests use real Filament login, logout, and profile pages, encrypted session cookies, and signed Livewire snapshots. Step 58 owns permission-based admission.

Run commands from the repository root. This step includes a middleware correction found by the manual browser check. No dependencies, migrations, or asset source changes are required.

```bash
php artisan make:test --pest PanelEntryBoundariesTest --no-interaction
mkdir -p plugins/islamdev/core/tests/Feature/Security/Filament
mv tests/Feature/PanelEntryBoundariesTest.php plugins/islamdev/core/tests/Feature/Security/Filament/PanelEntryBoundariesTest.php
```

**Replace `plugins/islamdev/core/tests/Feature/Security/Filament/PanelEntryBoundariesTest.php` with these complete contents.**

```php
<?php

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Widgets\AccountWidget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Security\Filament\Pages\LanguagePreference;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Livewire\Livewire;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class PanelEntryBrowser
{
    /** @var array<string, string> */
    private array $cookies = [];

    /** @var array<string, true> */
    private array $sessionIds = [];

    private readonly string $address;

    public function __construct(private TestCase $test, private ?Tenant $tenant = null)
    {
        $this->address = '2001:db8:'.implode(':', str_split(bin2hex(random_bytes(12)), 4));
    }

    public function path(string $suffix = ''): string
    {
        return ($this->tenant === null ? '/admin' : '/workspace').$suffix;
    }

    public function url(string $suffix = ''): string
    {
        return RequestProbe::url($this->path($suffix), $this->tenant);
    }

    public function visit(string $suffix = ''): TestResponse
    {
        return $this->send('GET', $this->path($suffix));
    }

    public function logout(): TestResponse
    {
        return $this->send('POST', $this->path('/logout'));
    }

    /** @param array<string, mixed> $updates */
    public function action(string $snapshot, string $method, array $updates = []): TestResponse
    {
        return $this->send('POST', Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => $snapshot,
            'updates' => $updates,
            'calls' => [['path' => '', 'method' => $method, 'params' => []]],
        ]]]);
    }

    public function login(string $email, string $password): TestResponse
    {
        $snapshot = self::snapshot($this->visit('/login'), 'data');

        return $this->action($snapshot, 'authenticate', [
            'data.email' => $email,
            'data.password' => $password,
        ])->assertJsonStructure(['components' => [['effects' => ['redirect']]]]);
    }

    public static function snapshot(TestResponse $page, string $property): string
    {
        $page->assertOk();
        preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);

        foreach ($matches[1] as $value) {
            $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $snapshot = json_decode($decoded, true, flags: JSON_THROW_ON_ERROR);

            if (array_key_exists($property, $snapshot['data'])) {
                return $decoded;
            }
        }

        Assert::fail("No Livewire snapshot contains {$property}.");
    }

    public function cleanup(): void
    {
        $destroySessions = function (): void {
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            Session::clearResolvedInstance('session');
            $handler = app('session')->driver()->getHandler();

            foreach (array_keys($this->sessionIds) as $id) {
                $handler->destroy($id);
            }
        };

        try {
            if ($this->tenant === null) {
                $destroySessions();
            } else {
                $this->tenant->run($destroySessions);
            }
        } finally {
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            Session::clearResolvedInstance('session');
        }
    }

    /** @param array<string, mixed>|null $payload */
    private function send(string $method, string $path, ?array $payload = null): TestResponse
    {
        $server = ['REMOTE_ADDR' => $this->address];
        if ($payload !== null) {
            $server += [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_LIVEWIRE' => 'true',
            ];
        }

        $response = $this->test->call(
            $method,
            RequestProbe::url($path, $this->tenant),
            [],
            $this->cookies,
            [],
            $server,
            $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR),
        );

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        $session = $response->getCookie(config('session.cookie'));
        if ($session !== null && ! $session->isCleared()) {
            $this->sessionIds[$session->getValue()] = true;
        }

        RequestProbe::assertCentral();
        expect(Auth::getDefaultDriver())->toBe('web');
        expect(Filament::getCurrentPanel())->toBeNull();
        expect(app()->getLocale())->toBe('en');

        return $response;
    }
}

function provisionPanelEntryTenant(TenantFixtures $fixtures, string $server): Tenant
{
    $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
    $tenant = Tenant::query()->findOrFail($result->tenantId);
    $fixtures->remember($tenant);
    expect($result->created)->toBeTrue();
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

function createPanelEntryUser(string $name, string $password, ?User $matching = null): User
{
    $attributes = ['name' => $name, 'password' => $password];
    if ($matching !== null) {
        $attributes += ['id' => $matching->id, 'email' => $matching->email];
    }

    return User::factory()->create($attributes);
}

beforeEach(function (): void {
    config(['app.supported_locales' => [
        ...config('app.supported_locales'),
        'pt_BR' => ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false],
    ]]);
});

it('serves real platform and tenant panels with host-scoped login and logout', function (): void {
    $a = provisionPanelEntryTenant($this->tenantFixtures, 'primary');
    $b = provisionPanelEntryTenant($this->tenantFixtures, 'secondary');
    $platform = createPanelEntryUser('Platform panel account', 'panel-platform-password');
    $centralBrowser = new PanelEntryBrowser($this);
    $primaryBrowser = new PanelEntryBrowser($this, $a);
    $secondaryBrowser = new PanelEntryBrowser($this, $b);
    $scopes = [
        [$centralBrowser, null, 'Platform panel account', 'panel-platform-password'],
        [$primaryBrowser, $a, 'Primary panel account', 'panel-primary-password'],
        [$secondaryBrowser, $b, 'Secondary panel account', 'panel-secondary-password'],
    ];

    try {
        foreach (array_slice($scopes, 1) as [, $tenant, $name, $password]) {
            $tenant->run(fn (): User => createPanelEntryUser($name, $password, $platform));
        }

        expect(Filament::getPanel('admin')->getAuthGuard())->toBe('web');
        expect(Filament::getPanel('tenant')->getAuthGuard())->toBe('tenant');

        foreach ($scopes as [$browser, $tenant, $name, $password]) {
            $browser->visit()->assertRedirect($browser->url('/login'));
            $browser->visit('/language-preference')->assertRedirect($browser->url('/login'));
            $loginPage = $browser->visit('/login?lang=en')->assertOk()
                ->assertSee('data-update-uri="'.RequestProbe::url(Livewire::getUpdateUri(), $tenant).'"', false)
                ->assertSee('data-csrf=', false);
            $loginSnapshot = json_decode(PanelEntryBrowser::snapshot($loginPage, 'data'), true, flags: JSON_THROW_ON_ERROR);
            expect($loginSnapshot['memo']['tenancy_tenant_id'])->toBe($tenant?->id);

            $browser->login($platform->email, $password)->assertOk();
            $browser->visit()->assertOk()->assertSee($name)->assertSee('dir="ltr"', false);
        }

        $this->get(RequestProbe::url('/admin/login', $a))->assertNotFound();
        $this->get(RequestProbe::url('/workspace/login'))->assertNotFound();
        $this->get('http://missing-'.bin2hex(random_bytes(8)).'.'.config('domains.platform').'/workspace/login')
            ->assertNotFound();

        $primaryBrowser->logout()->assertRedirect($primaryBrowser->url('/login'));
        $primaryBrowser->visit()->assertRedirect($primaryBrowser->url('/login'));
        $secondaryBrowser->visit()->assertOk()->assertSee('Secondary panel account');
        $centralBrowser->visit()->assertOk()->assertSee('Platform panel account');
    } finally {
        try {
            foreach ($scopes as [$browser]) {
                $browser->cleanup();
            }
        } finally {
            $platform->delete();
        }
    }
});

it('uses the selected locale for login validation without persisting a guest choice to a user', function (): void {
    $tenant = provisionPanelEntryTenant($this->tenantFixtures, 'primary');
    $browser = new PanelEntryBrowser($this, $tenant);
    $account = $tenant->run(fn (): User => createPanelEntryUser('Local account', 'panel-valid-password'));

    try {
        $arabicLogin = $browser->visit('/login?lang=ar')->assertOk()->assertSee('dir="rtl"', false);
        $snapshot = PanelEntryBrowser::snapshot($arabicLogin, 'data');
        $failure = $browser->action($snapshot, 'authenticate', [
            'data.email' => $account->email,
            'data.password' => 'wrong-password',
        ])->assertOk();

        $updated = json_decode($failure->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
        $expected = trans('filament-panels::auth/pages/login.messages.failed', [], 'ar');
        expect($updated['memo']['errors']['data.email'])->toContain($expected);
        $browser->visit()->assertRedirect($browser->url('/login'));

        $browser->visit('/login?lang=unsupported')->assertSee('dir="rtl"', false);
        $browser->login($account->email, 'panel-valid-password')->assertOk();
        $browser->visit()->assertOk()->assertSee('dir="rtl"', false);
        $tenant->run(fn () => expect(User::query()->findOrFail($account->id)->language)->toBeNull());
    } finally {
        $browser->cleanup();
    }
});

it('validates and saves a preference only for the current account and tenant', function (): void {
    $a = provisionPanelEntryTenant($this->tenantFixtures, 'primary');
    $b = provisionPanelEntryTenant($this->tenantFixtures, 'secondary');
    $platform = createPanelEntryUser('Platform profile', 'panel-platform-password');
    $browser = new PanelEntryBrowser($this, $a);
    $otherTenant = new PanelEntryBrowser($this, $b);
    $guest = new PanelEntryBrowser($this, $a);

    try {
        $a->run(fn (): User => createPanelEntryUser('Primary profile', 'panel-primary-password', $platform));
        $b->run(fn (): User => createPanelEntryUser('Secondary profile', 'panel-secondary-password', $platform));
        $otherUser = $a->run(fn (): User => createPanelEntryUser('Another primary user', 'panel-other-password'));

        $browser->login($platform->email, 'panel-primary-password')->assertOk();
        $otherTenant->login($platform->email, 'panel-secondary-password')->assertOk();

        $page = $browser->visit('/language-preference?lang=ar')->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('Português (Brasil)');
        $snapshot = PanelEntryBrowser::snapshot($page, 'ownerId');
        $original = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        expect($original['data']['ownerId'])->toBe((string) $platform->id);
        expect($original['memo']['tenancy_tenant_id'])->toBe($a->id);

        $invalid = $browser->action($snapshot, 'save', ['data.language' => 'not-enabled'])->assertOk();
        $invalidSnapshot = $invalid->json('components.0.snapshot');
        $invalidState = json_decode($invalidSnapshot, true, flags: JSON_THROW_ON_ERROR);
        expect($invalidState['memo']['errors'])->toHaveKey('data.language');
        $a->run(fn () => expect(User::query()->findOrFail($platform->id)->language)->toBeNull());

        $otherTenant->action($snapshot, 'save', ['data.language' => 'pt_BR'])->assertForbidden();
        $guest->action($snapshot, 'save', ['data.language' => 'pt_BR'])->assertUnauthorized();

        $saved = $browser->action($invalidSnapshot, 'save', ['data.language' => 'pt_BR'])->assertOk();
        $saved->assertJsonPath('components.0.effects.redirect', $browser->url('/language-preference'));
        $a->run(fn () => expect(User::query()->findOrFail($platform->id)->language)->toBe('pt_BR'));
        $b->run(fn () => expect(User::query()->findOrFail($platform->id)->language)->toBeNull());
        expect($platform->fresh()->language)->toBeNull();

        $browser->visit('/language-preference')->assertOk()->assertSee('lang="pt-BR"', false)
            ->assertSee('dir="ltr"', false);
        $browser->logout()->assertRedirect($browser->url('/login'));
        $browser->login($platform->email, 'panel-primary-password')->assertOk();
        $browser->visit('/language-preference')->assertOk()->assertSee('lang="pt-BR"', false);

        $browser->logout()->assertRedirect($browser->url('/login'));
        $browser->login($otherUser->email, 'panel-other-password')->assertOk();
        $browser->action($snapshot, 'save', ['data.language' => 'ar'])->assertForbidden();
        $a->run(fn () => expect(User::query()->findOrFail($otherUser->id)->language)->toBeNull());
        $a->run(fn () => expect(User::query()->findOrFail($platform->id)->language)->toBe('pt_BR'));
    } finally {
        try {
            $browser->cleanup();
            $otherTenant->cleanup();
            $guest->cleanup();
        } finally {
            $platform->delete();
        }
    }
});

it('registers the Core panel contributions once and retains distinct routes after cache building', function (): void {
    foreach (['admin', 'tenant'] as $id) {
        $panel = Filament::getPanel($id);
        expect(array_keys($panel->getPlugins()))->toBe(['core-security']);
        expect($panel->getPages())->toBe([Dashboard::class, LanguagePreference::class]);
        expect($panel->getWidgets())->toBe([AccountWidget::class]);
    }

    $directory = sys_get_temp_dir().'/step52-routes-'.bin2hex(random_bytes(8));
    Assert::assertTrue(mkdir($directory, 0700));
    $cache = $directory.'/routes.php';
    $artisan = static fn (array $args): Process => new Process(
        [PHP_BINARY, base_path('artisan'), ...$args, '--no-interaction'],
        base_path(),
        ['APP_ROUTES_CACHE' => $cache],
    );

    try {
        $artisan(['route:cache'])->mustRun();
        Assert::assertFileExists($cache);
        $listed = $artisan(['route:list', '--json', '--name=filament.'])->mustRun();
        $routes = collect(json_decode($listed->getOutput(), true, flags: JSON_THROW_ON_ERROR));

        foreach (['admin' => 'admin', 'tenant' => 'workspace'] as $id => $path) {
            $domain = ($id === 'tenant' ? '{tenant}.' : '').config('domains.platform');
            foreach ([
                'pages.dashboard' => $path,
                'auth.login' => $path.'/login',
                'auth.logout' => $path.'/logout',
                'pages.language-preference' => $path.'/language-preference',
            ] as $name => $uri) {
                $matches = $routes->where('name', "filament.{$id}.{$name}")->values();
                expect($matches)->toHaveCount(1);
                expect($matches->first())->toMatchArray(['domain' => $domain, 'uri' => $uri]);
            }
        }
    } finally {
        if (is_file($cache)) {
            unlink($cache);
        }
        rmdir($directory);
    }
});
```

## Preserve automatic Livewire assets

Livewire adds scripts and styles when Laravel emits `RequestHandled`, after the middleware stack returns. Reset Livewire at request entry so each request reapplies its persistent middleware and the response retains the render state needed for asset injection.

**Replace `plugins/islamdev/core/src/Tenancy/Http/Middleware/HandleTenantRequests.php` with these complete contents.**

```php
<?php

namespace IslamDev\Core\Tenancy\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use Livewire\Livewire;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Symfony\Component\HttpFoundation\Response;

class HandleTenantRequests
{
    public const string AUTH_SCOPE = 'core.auth.scope';

    public function __construct(
        private Router $router,
        private LocaleContext $locales,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $previousGuard = Auth::getDefaultDriver();
        $previousResolver = Auth::userResolver();
        $previousTenantParameter = URL::getDefaultParameters()['tenant'] ?? null;

        try {
            Livewire::flushState();
            $this->locales->reset();
            $this->forgetRequestState();
            tenancy()->end();
            DomainTenantResolver::$currentDomain = null;
            $platform = config('domains.platform');
            $host = $request->getHost();

            if ($host === $platform) {
                return $this->dispatchInScope($request, $next, 'web', '');
            }

            $pattern = '/\A(?<subdomain>[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)\.'
                .preg_quote($platform, '/').'\z/';

            if (preg_match($pattern, $host, $matches) !== 1) {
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

            URL::defaults(['tenant' => $matches['subdomain']]);

            return app(InitializeTenancyBySubdomain::class)->handle(
                $request,
                fn (Request $request): Response => $this->dispatchInScope(
                    $request,
                    $next,
                    'tenant',
                    (string) tenant()->getTenantKey(),
                ),
            );
        } catch (TenantDatabaseUnavailable $exception) {
            report($exception);

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 500);
            }

            return response($exception->getMessage(), 500, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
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
                    $request->attributes->remove(self::AUTH_SCOPE);
                    Auth::setDefaultDriver($previousGuard);
                    Auth::resolveUsersUsing($previousResolver);
                    URL::defaults(['tenant' => $previousTenantParameter]);
                    $this->locales->reset();
                }
            }
        }
    }

    private function dispatchInScope(Request $request, Closure $next, string $guard, string $tenantId): Response
    {
        $request->attributes->set(self::AUTH_SCOPE, $tenantId);
        Auth::shouldUse($guard);

        return $next($request);
    }

    private function forgetRequestState(): void
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Session::clearResolvedInstance('session');
        Auth::forgetGuards();
        app()->forgetInstance(NavigationManager::class);
        app()->forgetInstance('filament');
        Filament::clearResolvedInstance('filament');
    }

    private function notFound(): Response
    {
        return response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
```

## Index and focused checks

Add the exact test path to `CODEBASE_MAP.json`. Index the `PanelEntryBrowser` class, its cookie/session fields and methods, and the two fixture functions. Summarize the real panel requests, signed Livewire actions and cached route verification. Update the request middleware entry to reflect the Livewire reset before dispatch. Preserve unrelated entries.

```bash
vendor/bin/pint --dirty --format agent
vendor/bin/pint --format agent plugins/islamdev/core/tests/Feature/Security/Filament/PanelEntryBoundariesTest.php
php -l plugins/islamdev/core/tests/Feature/Security/Filament/PanelEntryBoundariesTest.php
python3 - <<'PYINDEX'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    result = {}
    for key, value in pairs:
        assert key not in result, key
        result[key] = value
    return result

with Path('CODEBASE_MAP.json').open() as source:
    entries = json.load(source, object_pairs_hook=unique)
assert isinstance(entries, dict)
for key, value in entries.items():
    path = PurePosixPath(key)
    assert not path.is_absolute() and '..' not in path.parts and str(path) == key
    assert Path(key).is_file() and isinstance(value, dict), key
print('Codebase index passed')
PYINDEX
git diff --check
```

If the testing image is missing, run `docker compose -f docker-compose.testing.yaml build app`. Run from the repository root in an isolated project.

```bash
(
    set -euo pipefail
    step52_project="crownfalcon-step52-tests-$(date +%s)-$$"
    compose() {
        docker compose -p "${step52_project:?}" -f docker-compose.testing.yaml "$@"
    }
    trap 'compose down --volumes --remove-orphans' EXIT
    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security/Filament/PanelEntryBoundariesTest.php
    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security \
        plugins/islamdev/core/tests/Feature/Localization \
        plugins/islamdev/core/tests/Feature/Tenancy/Routing \
        plugins/islamdev/core/tests/Feature/Tenancy/Isolation/SessionIsolationTest.php
)
```

Expect four dedicated cases to pass with zero skips, followed by the related regressions. If a signed request fails, verify that its snapshot and session came from the expected host before investigating the action. A failed regression is evidence to investigate before advancing.

## Manual browser verification

Use a second disposable Compose project. The temporary port override exposes only its Nginx on loopback. The playground seeds accounts for the browser and prints their URLs and generated password. The disposable project and volumes own all seeded data.

Back up the local playground in the same shell.

```bash
step52_backup="$(mktemp)" && cp -p playground.php "$step52_backup"
```

**Temporarily replace `playground.php` with these complete contents.**

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$suffix = bin2hex(random_bytes(6));
$email = "step52-{$suffix}@example.test";
$password = bin2hex(random_bytes(16));
$origin = rtrim(config('app.url'), '/');
$port = parse_url($origin, PHP_URL_PORT);
$platform = config('domains.platform');

if ($platform !== 'localhost' || $port !== 8088) {
    throw new RuntimeException('Run this probe with the documented loopback browser override.');
}

$central = User::factory()->create([
    'name' => 'Step 52 platform',
    'email' => $email,
    'password' => $password,
]);

printf("Platform: %s/admin/login\n", $origin);

foreach (['primary', 'secondary'] as $server) {
    $label = "step52-{$server}-{$suffix}";
    $result = app(TenantProvisioner::class)->provision($label, $server);
    if (! $result->created) {
        throw new RuntimeException('The browser probe requires newly provisioned fixtures.');
    }

    $tenant = Tenant::query()->findOrFail($result->tenantId);
    $tenant->run(static fn (): User => User::factory()->create([
        'id' => $central->id,
        'name' => "Step 52 {$server}",
        'email' => $email,
        'password' => $password,
    ]));

    printf("Tenant %s: http://%s.%s:%d/workspace/login\n", $server, $label, $platform, $port);
}

printf("Disposable email: %s\nDisposable password: %s\n", $email, $password);
```

Run the following from the repository root. If port 8088 is occupied, free it or change the override and playground port check together.

```bash
: "${step52_backup:?Existing playground backup is required}"
step52_browser_project="crownfalcon-step52-browser-$(date +%s)-$$"
step52_browser_file="$(mktemp)"
cat > "$step52_browser_file" <<'YAML'
services:
  app:
    environment:
      APP_URL: http://localhost:8088
      PLATFORM_DOMAIN: localhost
      APP_LOCALE: en
      APP_FALLBACK_LOCALE: en
      SESSION_DOMAIN: ""
  nginx:
    networks: [application, browser]
    ports:
      - "127.0.0.1:8088:80"
networks:
  browser: {}
YAML
docker compose -p "${step52_browser_project:?}" -f docker-compose.testing.yaml -f "$step52_browser_file" \
    up -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$step52_browser_project" -f docker-compose.testing.yaml -f "$step52_browser_file" port nginx 80
docker compose -p "$step52_browser_project" -f docker-compose.testing.yaml -f "$step52_browser_file" \
    exec -T --user www-data app php playground.php
```

Expect the port to be `127.0.0.1:8088` and the playground to print three panel URLs and one disposable credential pair. Open the URLs in a regular browser.

1. On the platform and each tenant, sign in and verify that the dashboard shows the correct account name and stays on the original host. Try an incorrect password in Arabic and verify the localized error. Try a platform `/admin/login` path on a tenant host and verify a 404.
2. Use the selector on the login page and dashboard to switch between Arabic and English. Check labels, keyboard focus, direction, and readable email input. In the Network panel verify that Filament CSS and JavaScript and the Livewire script load successfully, that the Livewire update is sent to the current host, and that the console has no asset or script errors.
3. Open Language preference with the opposite `lang` value in the URL. Save the desired language and verify that the redirect removes `lang`, the layout changes direction, and the other panel sessions retain their own language. Log out, sign in again without a query choice, and verify the saved language is restored.
4. Log out of one tenant and verify its dashboard returns to that tenant’s login while the platform and other tenant stay signed in.

Restore the playground and delete the browser project even if a check fails. The copied application is discarded with the disposable volumes.

```bash
: "${step52_backup:?}"
: "${step52_browser_project:?}"
: "${step52_browser_file:?}"
cp -p "$step52_backup" playground.php && rm -f "$step52_backup"
docker compose -p "$step52_browser_project" -f docker-compose.testing.yaml -f "$step52_browser_file" \
    down --volumes --remove-orphans
rm -f "$step52_browser_file"
unset step52_backup step52_browser_project step52_browser_file
```

Run the full serial regression and infrastructure lifecycle checks from the repository root.

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

Share the applied test and index diff, actual results and skip counts, browser observations from both directions, and cleanup evidence. Advance to Step 53 after review and passing checks.
