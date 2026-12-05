# Step 51 — Establish platform and tenant panel entry points

Apply after Step 50. Follow the [approved plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-51--establish-platform-and-tenant-panel-entry-points). Both scopes already have user and language columns, session isolation, and separate guards. The platform keeps panel ID `admin` and guard `web`. The tenant panel uses ID and guard `tenant`. The platform keeps `/admin`. The tenant panel uses `/workspace` so tenant hosts continue to reject platform admin routes. Stancl continues to select the tenant and database. Filament provides panel login, logout, and the dashboard.

The existing Filament catalogues supply the login, logout, and dashboard translations. Core supplies the profile wording and registry-based language choices. Step 57 adds role-backed panel admission. Step 52 owns permanent panel and Livewire tests. No dependency, asset source, or migration changes are needed.

## Apply the files

Work from the repository root. Create the page, view, translations, and plugin before connecting them to the panels. Finish the replacements before starting the app.

```bash
mkdir -p plugins/islamdev/core/src/Security/Filament/Pages plugins/islamdev/core/resources/views/security
```

**Replace `plugins/islamdev/core/src/Security/Models/User.php` with these complete contents.**

```php
<?php

namespace IslamDev\Core\Security\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public function canAccessPanel(Panel $panel): bool
    {
        $scope = request()->attributes->get(HandleTenantRequests::AUTH_SCOPE);
        $connection = DB::getDefaultConnection();

        if (Auth::getDefaultDriver() !== $panel->getAuthGuard() || $this->getConnection()->getName() !== $connection) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $panel->getAuthGuard() === 'web'
                && $scope === ''
                && ! tenancy()->initialized
                && $connection === config('tenancy.database.central_connection'),
            'tenant' => $panel->getAuthGuard() === 'tenant'
                && tenancy()->initialized
                && $scope === (string) tenant()->getTenantKey()
                && $connection === 'tenant',
            default => false,
        };
    }

    /**
     * Preserve the discriminator used by both historical authorization pivots.
     * getMorphClass() tells Laravel what value to use in Spatie’s model_type column for user role and permission assignments.
     */
    public function getMorphClass(): string
    {
        return 'App\Models\User';
    }

    /**
     * Validate explicit writes while preserving historical values on hydration.
     *
     * @return Attribute<string|null, mixed>
     */
    protected function language(): Attribute
    {
        return Attribute::make(
            set: function (mixed $value): ?string {
                if ($value === null) {
                    return null;
                }

                $locale = app(LocaleResolver::class)->supported($value, config('app.supported_locales'));

                if ($locale === null) {
                    throw ValidationException::withMessages(['language' => [__('validation.in', [
                        'attribute' => 'language',
                    ])]]);
                }

                return $locale;
            },
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
```

**Create `plugins/islamdev/core/src/Security/Filament/Pages/LanguagePreference.php`.**

```php
<?php

namespace IslamDev\Core\Security\Filament\Pages;

use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rule;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Security\Models\User;
use Livewire\Attributes\Locked;

/** @property-read Schema $form */
final class LanguagePreference extends Page
{
    protected static ?string $slug = 'language-preference';

    protected string $view = 'core::security.language-preference';

    /** @var array<string, mixed> */
    public array $data = [];

    #[Locked]
    public string $ownerId = '';

    public static function getNavigationLabel(): string
    {
        return __('core::profile.title');
    }

    public function getTitle(): string|Htmlable
    {
        return __('core::profile.title');
    }

    public static function canAccess(): bool
    {
        return self::scopedUser() !== null;
    }

    public function mount(): void
    {
        $user = $this->authorizedUser();
        $this->ownerId = (string) $user->getAuthIdentifier();

        $supported = app(LocaleResolver::class)->supported($user->language, config('app.supported_locales'));
        $this->form->fill(['language' => $supported ?? app()->getLocale()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Select::make('language')
                    ->label(__('core::messages.language'))
                    ->options(fn (): array => array_map(
                        static fn (array $locale): string => $locale['native'],
                        config('app.supported_locales'),
                    ))
                    ->required()
                    ->rules(fn (): array => [Rule::in(array_keys(config('app.supported_locales')))]),
            ]);
    }

    public function save(): void
    {
        $user = $this->authorizedUser();
        abort_unless((string) $user->getAuthIdentifier() === $this->ownerId, 403);

        $language = $this->form->getState()['language'];
        $user->language = $language;
        $user->save();

        session()->put('locale', $language);
        app()->setLocale($language);

        $this->redirect(self::getUrl(panel: Filament::getCurrentOrDefaultPanel()->getId()));
    }

    private static function scopedUser(): ?User
    {
        $panel = Filament::getCurrentPanel();

        if ($panel === null) {
            return null;
        }

        $user = $panel->auth()->user();

        return $user instanceof User && $user->canAccessPanel($panel) ? $user : null;
    }

    private function authorizedUser(): User
    {
        $user = self::scopedUser();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
```

**Create `plugins/islamdev/core/resources/views/security/language-preference.blade.php`.**

```blade
<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}

        <x-filament::button type="submit">
            {{ __('core::profile.save') }}
        </x-filament::button>
    </form>
</x-filament-panels::page>
```

**Create `plugins/islamdev/core/resources/lang/en/profile.php`.**

```php
<?php

return [
    'title' => 'Language preference',
    'save' => 'Save language',
];
```

**Create `plugins/islamdev/core/resources/lang/ar/profile.php`.**

```php
<?php

return [
    'title' => 'تفضيل اللغة',
    'save' => 'حفظ اللغة',
];
```

**Create `plugins/islamdev/core/src/Security/Filament/CoreSecurityPlugin.php`.**

```php
<?php

namespace IslamDev\Core\Security\Filament;

use Filament\Contracts\Plugin;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use IslamDev\Core\Security\Filament\Pages\LanguagePreference;
use LogicException;

final class CoreSecurityPlugin implements Plugin
{
    public function getId(): string
    {
        return 'core-security';
    }

    public function register(Panel $panel): void
    {
        if (! in_array($panel->getId(), ['admin', 'tenant'], true)) {
            throw new LogicException('The Core Security plugin requires the platform or tenant panel.');
        }

        $panel
            ->pages([Dashboard::class, LanguagePreference::class])
            ->widgets([AccountWidget::class])
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): View => view('core::components.language-switcher'),
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_END,
                fn (): View => view('core::components.language-switcher'),
            );
    }

    public function boot(Panel $panel): void {}
}
```

**Replace `app/Providers/Filament/AdminPanelProvider.php` with these complete contents.**

```php
<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use IslamDev\Core\Security\Filament\CoreSecurityPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->domain(config('domains.platform'))
            ->path('admin')
            ->authGuard('web')
            ->login()
            ->colors(['primary' => Color::Amber])
            ->middleware([
                'core.platform',
                AuthenticateSession::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class], isPersistent: true)
            ->plugin(new CoreSecurityPlugin);
    }
}
```

**Create `app/Providers/Filament/TenantPanelProvider.php`.**

```php
<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use IslamDev\Core\Security\Filament\CoreSecurityPlugin;

class TenantPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('tenant')
            ->domain('{tenant}.'.config('domains.platform'))
            ->path('workspace')
            ->authGuard('tenant')
            ->login()
            ->colors(['primary' => Color::Amber])
            ->middleware([
                'core.tenant',
                AuthenticateSession::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class], isPersistent: true)
            ->plugin(new CoreSecurityPlugin);
    }
}
```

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
        Livewire::flushState();
    }

    private function notFound(): Response
    {
        return response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
```

**Replace `bootstrap/providers.php` with these complete contents.**

```php
<?php

use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\TenantPanelProvider;
use IslamDev\Core\CoreServiceProvider;
use IslamDev\Core\Security\Providers\SecurityServiceProvider;
use IslamDev\Core\Tenancy\Providers\LivewireServiceProvider;
use IslamDev\Core\Tenancy\Providers\TenancyServiceProvider;
use Spatie\Permission\PermissionServiceProvider;

return [
    CoreServiceProvider::class,
    SecurityServiceProvider::class,
    LivewireServiceProvider::class,
    AdminPanelProvider::class,
    TenantPanelProvider::class,
    TenancyServiceProvider::class,
    PermissionServiceProvider::class,
];
```

## Update the codebase index

Add exact entries for the new tenant provider, Core Security plugin, preference page and view, and both profile catalogues. Index the page’s scoped access, form, and save methods, the plugin’s explicit registrations, and the tenant provider’s panel method. Update `User.php` with its `FilamentUser` contract and `canAccessPanel(Panel $panel): bool`. Update the changed admin provider, bootstrap provider list, and request middleware summaries to reflect scoped panel registration, tenant route parameters, and Filament and Livewire request state cleanup. Preserve unrelated entries.

Run from the repository root.

```bash
vendor/bin/pint --dirty --format agent
vendor/bin/pint --format agent \
    app/Providers/Filament/TenantPanelProvider.php \
    plugins/islamdev/core/src/Security/Filament/CoreSecurityPlugin.php \
    plugins/islamdev/core/src/Security/Filament/Pages/LanguagePreference.php \
    plugins/islamdev/core/resources/lang/en/profile.php \
    plugins/islamdev/core/resources/lang/ar/profile.php
python3 - <<'PYINDEX'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    entries = {}
    for key, value in pairs:
        assert key not in entries, key
        entries[key] = value
    return entries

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

## Immediate verification

The disposable probe uses the real Filament pages, the shared Livewire update route, and both PostgreSQL servers. It verifies tenant URL generation and login, a signed preference action, session precedence after logout and a fresh login, replay rejection, and platform login. Step 52 adds permanent coverage.

Back up the root playground in the shell that will run verification.

```bash
step51_backup="$(mktemp)" && cp -p playground.php "$step51_backup"
```

**Temporarily replace `playground.php` with these complete contents.**

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use Livewire\Livewire;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
$kernel = $app->make(HttpKernel::class);

$send = static function (
    string $url,
    array &$cookies,
    string $method = 'GET',
    array $input = [],
    ?array $livewire = null,
) use ($kernel): Response {
    $server = [];
    if ($livewire !== null) {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_LIVEWIRE' => 'true'];
    }

    $request = Request::create(
        $url,
        $method,
        $input,
        $cookies,
        [],
        $server,
        $livewire === null ? null : json_encode($livewire, JSON_THROW_ON_ERROR),
    );
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    foreach ($response->headers->getCookies() as $cookie) {
        if ($cookie->isCleared()) {
            unset($cookies[$cookie->getName()]);
        } else {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }
    }

    RequestProbe::assertCentral();

    return $response;
};

$snapshot = static function (Response $response, string $property): string {
    Assert::assertSame(200, $response->getStatusCode(), substr((string) $response->getContent(), 0, 500));
    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $response->getContent(), $matches);

    foreach ($matches[1] as $value) {
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $data = json_decode($decoded, true, flags: JSON_THROW_ON_ERROR);

        if (array_key_exists($property, $data['data'])) {
            return $decoded;
        }
    }

    Assert::fail("The panel did not render the Livewire component containing {$property}.");
};

$action = static function (
    ?Tenant $tenant,
    array &$cookies,
    string $snapshot,
    string $method,
    array $updates,
) use ($send): Response {
    return $send(
        RequestProbe::url(Livewire::getUpdateUri(), $tenant),
        $cookies,
        'POST',
        livewire: ['components' => [[
            'snapshot' => $snapshot,
            'updates' => $updates,
            'calls' => [['path' => '', 'method' => $method, 'params' => []]],
        ]]],
    );
};

$login = static function (
    ?Tenant $tenant,
    array &$cookies,
    string $email,
    ?string $queryLocale = 'en',
) use ($send, $snapshot, $action): void {
    $loginPath = $tenant === null ? '/admin/login' : '/workspace/login';
    $path = $queryLocale === null ? $loginPath : $loginPath.'?lang='.$queryLocale;
    $page = $send(RequestProbe::url($path, $tenant), $cookies);
    $response = $action($tenant, $cookies, $snapshot($page, 'data'), 'authenticate', [
        'data.email' => $email,
        'data.password' => 'Step51-disposable-password',
    ]);

    Assert::assertSame(200, $response->getStatusCode(), substr((string) $response->getContent(), 0, 500));
    $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    $redirect = $payload['components'][0]['effects']['redirect'] ?? null;
    Assert::assertIsString($redirect, 'Successful Filament login must redirect.');
    Assert::assertSame(
        parse_url(RequestProbe::url('/', $tenant), PHP_URL_HOST),
        parse_url($redirect, PHP_URL_HOST),
    );
};

$fixtures = new TenantFixtures;
$centralUser = null;
$platformCookies = [];
$primaryCookies = [];
$secondaryCookies = [];

try {
    $centralUser = User::factory()->create(['password' => 'Step51-disposable-password']);
    $email = $centralUser->email;
    $tenants = [];

    foreach (['primary', 'secondary'] as $server) {
        $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
        Assert::assertTrue($result->created);

        $tenant = Tenant::query()->findOrFail($result->tenantId);
        $fixtures->remember($tenant);
        $tenant->run(static fn (): User => User::factory()->create([
            'id' => $centralUser->id,
            'email' => $email,
            'password' => 'Step51-disposable-password',
        ]));
        $tenants[$server] = $tenant;
    }

    $primary = $tenants['primary'];
    $secondary = $tenants['secondary'];
    $profilePath = '/workspace/language-preference';

    $guest = $send(RequestProbe::url($profilePath, $primary), $primaryCookies);
    Assert::assertSame(404, $send(RequestProbe::url('/admin/login', $primary), $primaryCookies)->getStatusCode());
    Assert::assertSame(302, $guest->getStatusCode());
    Assert::assertSame(RequestProbe::url('/workspace/login', $primary), $guest->headers->get('Location'));

    $login(null, $platformCookies, $email);
    $login($primary, $primaryCookies, $email);
    $login($secondary, $secondaryCookies, $email);

    Assert::assertSame(200, $send(RequestProbe::url('/admin'), $platformCookies)->getStatusCode());
    Assert::assertSame(200, $send(RequestProbe::url('/workspace', $primary), $primaryCookies)->getStatusCode());
    Assert::assertSame(200, $send(RequestProbe::url('/workspace', $secondary), $secondaryCookies)->getStatusCode());

    $page = $send(RequestProbe::url($profilePath.'?lang=en', $primary), $primaryCookies);
    $preference = $snapshot($page, 'ownerId');
    $replay = $action($secondary, $secondaryCookies, $preference, 'save', ['data.language' => 'ar']);
    Assert::assertSame(403, $replay->getStatusCode());

    $saved = $action($primary, $primaryCookies, $preference, 'save', ['data.language' => 'ar']);
    Assert::assertSame(200, $saved->getStatusCode(), substr((string) $saved->getContent(), 0, 500));
    $payload = json_decode((string) $saved->getContent(), true, flags: JSON_THROW_ON_ERROR);
    Assert::assertSame(
        RequestProbe::url($profilePath, $primary),
        $payload['components'][0]['effects']['redirect'] ?? null,
    );
    Assert::assertSame('ar', $primary->run(static fn (): mixed => User::query()->findOrFail($centralUser->id)->language));
    Assert::assertNull($secondary->run(static fn (): mixed => User::query()->findOrFail($centralUser->id)->language));
    Assert::assertNull($centralUser->refresh()->language);

    $afterSave = $send(RequestProbe::url($profilePath, $primary), $primaryCookies);
    Assert::assertSame(200, $afterSave->getStatusCode());
    Assert::assertStringContainsString('تفضيل اللغة', (string) $afterSave->getContent());
    Assert::assertStringContainsString('dir="rtl"', (string) $afterSave->getContent());

    $logout = $send(RequestProbe::url('/workspace/logout', $primary), $primaryCookies, 'POST');
    Assert::assertSame(302, $logout->getStatusCode());
    Assert::assertSame(RequestProbe::url('/workspace/login', $primary), $logout->headers->get('Location'));
    Assert::assertSame(302, $send(RequestProbe::url($profilePath, $primary), $primaryCookies)->getStatusCode());
    Assert::assertSame(200, $send(RequestProbe::url($profilePath, $secondary), $secondaryCookies)->getStatusCode());
    $login($primary, $primaryCookies, $email, queryLocale: null);
    $afterRelogin = $send(RequestProbe::url($profilePath, $primary), $primaryCookies);
    Assert::assertSame(200, $afterRelogin->getStatusCode());
    Assert::assertStringContainsString('تفضيل اللغة', (string) $afterRelogin->getContent());

    $unknown = 'http://unknown-'.bin2hex(random_bytes(8)).'.'.config('domains.platform').'/workspace/login';
    $anonymous = [];
    Assert::assertSame(404, $send($unknown, $anonymous)->getStatusCode());
} finally {
    try {
        $fixtures->cleanup();
    } finally {
        $centralUser?->delete();
    }
}

fwrite(STDOUT, "PASS: Step 51 panels, Livewire preferences, session isolation, and tenant URL generation\n");
```

Run the following from the repository root in the shell holding the backup. Build the testing image with `docker compose -f docker-compose.testing.yaml build app` if the image is missing. The app copies the current checkout on startup. Route caching and clearing below affect the disposable app only. The request reset also flushes Livewire’s persistent middleware state so a reused application re-applies panel middleware when another host requests the same path.

```bash
(
    set -euo pipefail
    step51_project="crownfalcon-step51-$(date +%s)-$$"
    compose() {
        docker compose -p "${step51_project:?}" -f docker-compose.testing.yaml "$@"
    }
    cleanup() {
        result=$?
        trap - EXIT
        cp -p "${step51_backup:?}" playground.php && rm -f "$step51_backup" || result=1
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$step51_project"
    compose up -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
    compose exec -T --user www-data app php artisan route:list --name=filament --no-interaction
    compose exec -T --user www-data app php artisan route:cache --no-interaction
    probe_output="$(compose exec -T --user www-data app php playground.php)"
    printf '%s\n' "$probe_output"
    [[ "$probe_output" == *"PASS: Step 51 panels"* ]]
    compose exec -T --user www-data app php artisan route:clear --no-interaction
    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security \
        plugins/islamdev/core/tests/Feature/Localization \
        plugins/islamdev/core/tests/Feature/Tenancy/Routing \
        plugins/islamdev/core/tests/Feature/Tenancy/Isolation/SessionIsolationTest.php
)
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

Expect the route list to show two distinct Filament panel route sets and the probe to print its PASS line. Both regressions should pass with zero skips. If interrupted before the trap runs, restore `playground.php` from the exact backup and remove only the printed project with `docker compose -p PROJECT -f docker-compose.testing.yaml down --volumes --remove-orphans`. If a tenant URL parameter is missing, inspect the host and the URL defaults set by `HandleTenantRequests`. If a profile action is refused, check the snapshot’s tenant memo, the session owner, and the user’s panel context.

Share the code and map diff, route and probe output, test totals and skip counts, and cleanup result. Advance to Step 52 after review and passing checks.
