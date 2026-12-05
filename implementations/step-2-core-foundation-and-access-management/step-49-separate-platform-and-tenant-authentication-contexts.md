# Step 49 — Separate platform and tenant authentication contexts

Apply after Step 48. Follow the [approved Step 49 plan](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-49--separate-platform-and-tenant-authentication-contexts). Both migration scopes already have the shared Core user schema and nullable language preference. Keep `web` and its existing session keys for the platform. The tenant guard and future tenant permission guard name are both `tenant`.

The implementation uses the installed Laravel 13, Stancl Tenancy 3, Filament 5 and Livewire 4 APIs. No dependencies or migrations are needed. The existing platform login remains the production entry point. Step 51 connects the tenant panel. Step 50 adds permanent boundary tests.

## Apply the files in order

Run commands from the repository root. Create the two classes below before registering the provider and changing the auth configuration. Finish all replacements before booting the application.

**Create `plugins/islamdev/core/src/Security/Auth/ContextualUserProvider.php`.**

```php
<?php

namespace IslamDev\Core\Security\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use LogicException;
use SensitiveParameter;
use Stancl\Tenancy\Middleware\ScopeSessions;

final class ContextualUserProvider extends EloquentUserProvider
{
    /** @param class-string $model */
    public function __construct(Hasher $hasher, string $model, private readonly bool $tenantScope)
    {
        parent::__construct($hasher, $model);
    }

    public function retrieveById($identifier): ?Authenticatable
    {
        return $this->inScope() ? parent::retrieveById($identifier) : null;
    }

    public function retrieveByToken($identifier, #[SensitiveParameter] $token): ?Authenticatable
    {
        return $this->inScope() ? parent::retrieveByToken($identifier, $token) : null;
    }

    public function retrieveByCredentials(#[SensitiveParameter] array $credentials): ?Authenticatable
    {
        return $this->inScope() ? parent::retrieveByCredentials($credentials) : null;
    }

    public function validateCredentials(Authenticatable $user, #[SensitiveParameter] array $credentials): bool
    {
        return $this->inScope() && parent::validateCredentials($user, $credentials);
    }

    public function updateRememberToken(Authenticatable $user, #[SensitiveParameter] $token): void
    {
        $this->requireScope();

        parent::updateRememberToken($user, $token);
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[SensitiveParameter] array $credentials, bool $force = false): void
    {
        $this->requireScope();

        parent::rehashPasswordIfRequired($user, $credentials, $force);
    }

    private function requireScope(): void
    {
        if (! $this->inScope()) {
            throw new LogicException('The authentication provider is outside its database context.');
        }
    }

    private function inScope(): bool
    {
        if (tenancy()->initialized !== $this->tenantScope) {
            return false;
        }

        $connection = $this->tenantScope ? 'tenant' : config('tenancy.database.central_connection');

        if (DB::getDefaultConnection() !== $connection || $this->createModel()->getConnection()->getName() !== $connection) {
            return false;
        }

        $request = app()->bound('request') ? app('request') : null;

        if (! $request instanceof Request || ! $request->attributes->has(HandleTenantRequests::AUTH_SCOPE)) {
            return true;
        }

        $tenantId = $this->tenantScope ? (string) tenant()->getTenantKey() : '';

        if ($request->attributes->get(HandleTenantRequests::AUTH_SCOPE) !== $tenantId || ! $request->hasSession()) {
            return false;
        }

        $sessionOwner = $request->session()->get(ScopeSessions::$tenantIdKey);

        return $this->tenantScope
            ? $sessionOwner !== null && (string) $sessionOwner === $tenantId
            : $sessionOwner === null;
    }
}
```

**Create `plugins/islamdev/core/src/Security/Providers/SecurityServiceProvider.php`.**

```php
<?php

namespace IslamDev\Core\Security\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;
use IslamDev\Core\Security\Auth\ContextualUserProvider;
use Stancl\Tenancy\Events\EndingTenancy;
use Stancl\Tenancy\Events\InitializingTenancy;

final class SecurityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Auth::provider('core-contextual-eloquent', static function (Application $app, array $config): ContextualUserProvider {
            return new ContextualUserProvider($app->make('hash'), $config['model'], $config['tenant']);
        });

        Event::listen(
            [InitializingTenancy::class, EndingTenancy::class],
            static function (): void {
                Auth::forgetGuards();
            },
        );

        Event::listen([Login::class, Logout::class], static function (Login|Logout $event): void {
            $request = app()->bound('request') ? app('request') : null;

            if ($request instanceof Request && $event->guard === Auth::getDefaultDriver()) {
                app(SetLocale::class)->refreshAfterAuthentication(
                    $request,
                    $event instanceof Login ? $event->user : null,
                );
            }
        });
    }
}
```

**Replace `bootstrap/providers.php` with these complete contents.**

```php
<?php

use App\Providers\Filament\AdminPanelProvider;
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
    TenancyServiceProvider::class,
    PermissionServiceProvider::class,
];
```

**Replace `config/auth.php` with these complete contents.**

```php
<?php

use IslamDev\Core\Security\Models\User;

$userModel = env('AUTH_MODEL', User::class);

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
        'tenant' => [
            'driver' => 'session',
            'provider' => 'tenant_users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'core-contextual-eloquent',
            'model' => $userModel === 'App\Models\User' ? User::class : $userModel,
            'tenant' => false,
        ],
        'tenant_users' => [
            'driver' => 'core-contextual-eloquent',
            'model' => User::class,
            'tenant' => true,
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
```

**Replace `plugins/islamdev/core/src/Tenancy/Http/Middleware/HandleTenantRequests.php` with these complete contents.**

```php
<?php

namespace IslamDev\Core\Tenancy\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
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
    }

    private function notFound(): Response
    {
        return response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
```

**Replace `plugins/islamdev/core/src/Localization/Http/Middleware/SetLocale.php` with these complete contents.**

```php
<?php

namespace IslamDev\Core\Localization\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Security\Models\User;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    private const string ACTIVE = 'core.locale.active';

    public function __construct(
        private LocaleResolver $resolver,
        private LocaleContext $locales,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $queryLocale = $this->resolver->supported($request->query('lang'), config('app.supported_locales'));

        if ($queryLocale !== null && $session->get('locale') !== $queryLocale) {
            $session->put('locale', $queryLocale);
        }

        $locale = $this->resolve($request, $request->user());
        $alreadyActive = $request->attributes->getBoolean(self::ACTIVE);
        $request->attributes->set(self::ACTIVE, true);

        try {
            return $this->locales->run($locale, fn (): Response => $next($request));
        } finally {
            if (! $alreadyActive) {
                $request->attributes->remove(self::ACTIVE);
            }
        }
    }

    public function refreshAfterAuthentication(Request $request, ?Authenticatable $user): void
    {
        if ($request->attributes->getBoolean(self::ACTIVE)) {
            app()->setLocale($this->resolve($request, $user));
        }
    }

    private function resolve(Request $request, ?Authenticatable $user): string
    {
        return $this->resolver->resolve(
            supportedLocales: config('app.supported_locales'),
            defaultLocale: $this->locales->defaultLocale(),
            queryLocale: $request->query('lang'),
            sessionLocale: $request->session()->get('locale'),
            userLocale: $user instanceof User ? $user->language : null,
        );
    }
}
```

**Replace `bootstrap/app.php` with these complete contents.**

```php
<?php

use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use IslamDev\Core\Localization\Http\Middleware\SetLocale;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use IslamDev\Core\Tenancy\Http\Middleware\ScopeTenantLivewireSessions;
use Stancl\Tenancy\Middleware\ScopeSessions;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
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
        $middleware->prependToPriorityList(AuthenticatesRequests::class, SetLocale::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeSessions::class);
        $middleware->prependToPriorityList(SetLocale::class, ScopeTenantLivewireSessions::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
```

**Replace `app/Providers/Filament/AdminPanelProvider.php` with these complete contents.**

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

## Update the codebase index

Add exact entries for `plugins/islamdev/core/src/Security/Auth/ContextualUserProvider.php` and `plugins/islamdev/core/src/Security/Providers/SecurityServiceProvider.php`. Index the provider’s constructor and typed methods and the service provider’s `boot(): void`. Describe the database and request scope checks and the guard reset and authentication locale listeners. Update the existing entries for `config/auth.php`, `bootstrap/providers.php`, `bootstrap/app.php`, `app/Providers/Filament/AdminPanelProvider.php`, `plugins/islamdev/core/src/Localization/Http/Middleware/SetLocale.php`, and `plugins/islamdev/core/src/Tenancy/Http/Middleware/HandleTenantRequests.php` wherever their indexed responsibilities or declarations differ. Add an entry for an affected path if it is missing. Preserve unrelated entries, including previously indexed tenant migration commands.

Run from the repository root.

```bash
vendor/bin/pint --dirty --format agent
python3 - <<'PYINDEX'
import json
from pathlib import Path, PurePosixPath

def unique(pairs):
    values = {}
    for key, value in pairs:
        assert key not in values, f'Duplicate key: {key}'
        values[key] = value
    return values

entries = json.loads(Path('CODEBASE_MAP.json').read_text(), object_pairs_hook=unique)
assert isinstance(entries, dict)
for key, value in entries.items():
    path = PurePosixPath(key)
    assert not path.is_absolute() and '..' not in path.parts and str(path) == key
    assert Path(key).is_file() and isinstance(value, dict), key
print('Codebase map passed')
PYINDEX
git diff --check
```

## Immediate verification

Use a disposable testing Compose project. The probe exercises real web sessions through the Laravel HTTP kernel. It registers its routes in the probe process and uses a shared ID and email with distinct passwords and preferences. Production routes and Step 50’s permanent tests are outside this guide.

In the shell that will run the verification, back up the original root playground.

```bash
step49_backup="$(mktemp)" && cp -p playground.php "$step49_backup"
```

**Temporarily replace `playground.php` with these complete contents.**

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

require __DIR__.'/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$kernel = $app->make(Kernel::class);
$defaultLocale = $app->getLocale();
$defaultGuard = Auth::getDefaultDriver();

$state = static function (Request $request): array {
    return [
        'guard' => Auth::getDefaultDriver(),
        'account' => $request->user()?->name,
        'locale' => app()->getLocale(),
    ];
};

$register = static function () use ($state): void {
    Route::get('/_step49', static fn (Request $request): array => $state($request));
    Route::post('/_step49/login', static function (Request $request) use ($state): array|Response {
        if (! Auth::attempt($request->only(['email', 'password']))) {
            return response()->json($state($request), 401);
        }

        $request->session()->regenerate();

        return $state($request);
    });
    Route::post('/_step49/logout', static function (Request $request): Response {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    });
};

Route::domain(config('domains.platform'))->middleware('core.platform')->group($register);
Route::domain('{tenant}.'.config('domains.platform'))->middleware('core.tenant')->group($register);
app('router')->getRoutes()->refreshNameLookups();

$visit = static function (
    string $path,
    ?Tenant $tenant = null,
    string $method = 'GET',
    array $data = [],
    array $cookies = [],
) use ($kernel, $defaultLocale, $defaultGuard): Response {
    $request = Request::create(RequestProbe::url($path, $tenant), $method, $data, $cookies, [], [
        'HTTP_ACCEPT' => 'application/json',
    ]);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    RequestProbe::assertCentral();
    Assert::assertSame($defaultGuard, Auth::getDefaultDriver());
    Assert::assertSame($defaultLocale, app()->getLocale());

    return $response;
};

$cookiesFrom = static function (Response $response): array {
    $cookies = [];
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }
    Assert::assertNotEmpty($cookies);

    return $cookies;
};

$assertState = static function (Response $response, string $guard, ?string $account, string $locale, int $code = 200): void {
    Assert::assertSame($code, $response->getStatusCode(), (string) $response->getContent());
    Assert::assertSame(
        ['guard' => $guard, 'account' => $account, 'locale' => $locale],
        json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR),
    );
};

$fixtures = new TenantFixtures;
$suffix = bin2hex(random_bytes(6));
$email = "step49-{$suffix}@example.test";
$id = random_int(10000000, 100000000);
$central = null;

$createUser = static function (string $name, string $password, string $locale) use ($id, $email): User {
    $user = User::factory()->make(['name' => $name, 'email' => $email, 'password' => $password]);
    $user->forceFill(['id' => $id, 'language' => $locale])->save();

    return $user;
};

try {
    $central = $createUser('Platform', 'step49-platform-password', 'ar');
    $tenants = [];
    foreach (['primary', 'secondary'] as $server) {
        $result = app(TenantProvisioner::class)->provision("step49-{$server}-{$suffix}", $server);
        Assert::assertTrue($result->created);
        $tenant = Tenant::query()->findOrFail($result->tenantId);
        $fixtures->remember($tenant);
        $tenant->run(static fn (): User => $createUser(
            $server,
            "step49-{$server}-password",
            $server === 'primary' ? 'ar' : 'en',
        ));
        $tenants[$server] = $tenant;
    }

    Assert::assertNull(Auth::guard('tenant')->getProvider()->retrieveById($id));

    $primary = $tenants['primary'];
    $secondary = $tenants['secondary'];
    $primary->run(static function () use ($id): void {
        Assert::assertNull(Auth::guard('web')->getProvider()->retrieveById($id));
        Assert::assertSame('primary', Auth::guard('tenant')->getProvider()->retrieveById($id)?->name);
    });
    Assert::assertNull(Auth::guard('tenant')->getProvider()->retrieveById($id));

    $platformLogin = $visit('/_step49/login', method: 'POST', data: ['email' => $email, 'password' => 'step49-platform-password']);
    $assertState($platformLogin, 'web', 'Platform', 'ar');
    $platformCookies = $cookiesFrom($platformLogin);

    $denied = $visit('/_step49/login', $primary, 'POST', ['email' => $email, 'password' => 'step49-platform-password']);
    $assertState($denied, 'tenant', null, $defaultLocale, 401);

    $tenantLogin = $visit('/_step49/login', $primary, 'POST', ['email' => $email, 'password' => 'step49-primary-password']);
    $assertState($tenantLogin, 'tenant', 'primary', 'ar');
    $primaryCookies = $cookiesFrom($tenantLogin);
    $assertState($visit('/_step49', $primary, cookies: $primaryCookies), 'tenant', 'primary', 'ar');

    $replay = $visit('/_step49', $secondary, cookies: $primaryCookies);
    if ($replay->getStatusCode() !== 403) {
        $assertState($replay, 'tenant', null, $defaultLocale);
    }
    $assertState($visit('/_step49', cookies: $primaryCookies), 'web', null, $defaultLocale);

    $guest = $visit('/_step49?lang=ar', $secondary);
    $secondaryLogin = $visit('/_step49/login', $secondary, 'POST', [
        'email' => $email,
        'password' => 'step49-secondary-password',
    ], $cookiesFrom($guest));
    $assertState($secondaryLogin, 'tenant', 'secondary', 'ar');
    $secondaryCookies = $cookiesFrom($secondaryLogin);
    $assertState($visit('/_step49?lang=en', $secondary, cookies: $secondaryCookies), 'tenant', 'secondary', 'en');

    Assert::assertSame(204, $visit('/_step49/logout', $primary, 'POST', cookies: $primaryCookies)->getStatusCode());
    $assertState($visit('/_step49', $primary, cookies: $primaryCookies), 'tenant', null, $defaultLocale);
    $assertState($visit('/_step49', cookies: $platformCookies), 'web', 'Platform', 'ar');
} finally {
    try {
        $fixtures->cleanup();
    } finally {
        $central?->delete();
    }
}

fwrite(STDOUT, "PASS: Step 49 scoped authentication, session replay, logout, and locale precedence\n");
```

Run from the repository root in the shell holding the backup. The disposable app copies the current checkout at startup. The trap restores the original local playground and removes the disposable project and its volumes. If the image is missing, build it with `docker compose -f docker-compose.testing.yaml build app` first.

```bash
(
    set -euo pipefail
    step49_project="crownfalcon-step49-$(date +%s)-$$"
    compose() {
        docker compose -p "${step49_project:?}" -f docker-compose.testing.yaml "$@"
    }
    cleanup() {
        result=$?
        trap - EXIT
        cp -p "${step49_backup:?}" playground.php && rm -f "$step49_backup" || result=1
        compose down --volumes --remove-orphans || result=1
        exit "$result"
    }
    trap cleanup EXIT
    printf 'Disposable project: %s\n' "$step49_project"
    compose up -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
    compose exec -T --user www-data app php playground.php
    compose run --rm tests php artisan test --compact --fail-on-skipped \
        plugins/islamdev/core/tests/Feature/Security/Models/UserTest.php \
        plugins/islamdev/core/tests/Feature/Localization \
        plugins/islamdev/core/tests/Feature/Tenancy/Routing \
        plugins/islamdev/core/tests/Feature/Tenancy/Isolation/SessionIsolationTest.php \
        plugins/islamdev/core/tests/Feature/Tenancy/TenantAuthenticationMigrationTest.php
)
```

Expect the PASS line and exit 0 from the probe. Expect the focused suites to pass with zero skips. If interrupted before the cleanup trap can run, copy the exact backup back to `playground.php` and run `docker compose -p PROJECT -f docker-compose.testing.yaml down --volumes --remove-orphans`, substituting only the disposable project name printed above. For login failures, check the host, session owner, and effective default connection before investigating the password or locale.

Run the full serial regression and infrastructure checks from the repository root.

```bash
bash tests/Support/check-infrastructure.sh --skip-build
git diff --check
git status --short
```

Share the application diff, map diff, probe and test outputs, counts and skips, and cleanup result. Step 50 follows review and acceptance of these checks.
