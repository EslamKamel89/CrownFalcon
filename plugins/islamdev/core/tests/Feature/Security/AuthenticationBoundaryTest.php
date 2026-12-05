<?php

use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\StateProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;

function registerAuthenticationBoundaryRoutes(): void
{
    $identity = static function (Request $request): JsonResponse {
        $user = $request->user();

        return response()->json([
            'guard' => Auth::getDefaultDriver(),
            'user_id' => $user?->getAuthIdentifier(),
            'user_name' => $user?->name,
            'locale' => app()->getLocale(),
            'session_id' => $request->session()->getId(),
        ]);
    };

    $register = static function () use ($identity): void {
        Route::get('/__auth-boundary', $identity);
        Route::get('/__auth-boundary/protected', $identity)->middleware('auth');
        Route::post('/__auth-boundary/login', static function (Request $request) use ($identity): JsonResponse {
            if (! Auth::attempt($request->only(['email', 'password']), $request->boolean('remember'))) {
                return $identity($request)->setStatusCode(401);
            }

            $request->session()->regenerate();

            return $identity($request);
        });
        Route::post('/__auth-boundary/logout', static function (Request $request) use ($identity): JsonResponse {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $identity($request);
        });
    };

    Route::domain(config('domains.platform'))->middleware('core.platform')->group($register);
    Route::domain('{tenant}.'.config('domains.platform'))->middleware('core.tenant')->group($register);
}

function provisionAuthenticationBoundaryTenant(TenantFixtures $fixtures, string $server): Tenant
{
    $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
    $tenant = Tenant::query()->findOrFail($result->tenantId);
    $fixtures->remember($tenant);

    expect($result->created)->toBeTrue();
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

/** @return array{email: string, password: string} */
function authenticationBoundaryCredentials(User $user, string $scope): array
{
    return ['email' => $user->email, 'password' => "boundary-password-{$scope}"];
}

function createAuthenticationBoundaryUser(string $scope, string $language, ?User $identity = null): User
{
    $attributes = ['name' => $scope, 'password' => "boundary-password-{$scope}"];

    if ($identity !== null) {
        $attributes += ['id' => $identity->id, 'email' => $identity->email];
    }

    $user = User::factory()->create($attributes);
    $user->language = $language;
    $user->save();

    return $user;
}

/** @return array<string, string> */
function authenticationBoundaryRememberCookie(TestResponse $response, string $guard): array
{
    $cookies = array_values(array_filter(
        $response->headers->getCookies(),
        static fn ($cookie): bool => str_starts_with($cookie->getName(), "remember_{$guard}_"),
    ));

    expect($cookies)->toHaveCount(1);
    $cookie = $cookies[0];
    expect($cookie->getDomain())->toBeEmpty();
    expect($cookie->isHttpOnly())->toBeTrue();

    return [$cookie->getName() => $cookie->getValue()];
}

beforeEach(function (): void {
    config(['app.supported_locales' => [
        ...config('app.supported_locales'),
        'pt_BR' => ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false],
    ]]);

    registerAuthenticationBoundaryRoutes();
});

it('isolates credentials and authenticated sessions across the platform and two tenants', function (): void {
    $a = provisionAuthenticationBoundaryTenant($this->tenantFixtures, 'primary');
    $b = provisionAuthenticationBoundaryTenant($this->tenantFixtures, 'secondary');
    $probe = new StateProbe([$a, $b]);
    $platform = createAuthenticationBoundaryUser('platform', 'en');

    try {
        $a->run(fn (): User => createAuthenticationBoundaryUser('primary', 'ar', $platform));
        $b->run(fn (): User => createAuthenticationBoundaryUser('secondary', 'pt_BR', $platform));

        expect(Filament::getPanel('admin')->getAuthGuard())->toBe('web');
        $scopes = ['platform' => null, 'primary' => $a, 'secondary' => $b];
        $cookies = [];

        foreach ($scopes as $scope => $tenant) {
            $guard = $tenant === null ? 'web' : 'tenant';

            foreach (array_diff_key($scopes, [$scope => true]) as $other => $_) {
                $probe->visit($this, $tenant, '/__auth-boundary/login', method: 'POST',
                    data: authenticationBoundaryCredentials($platform, $other))
                    ->assertUnauthorized()
                    ->assertJsonPath('guard', $guard)
                    ->assertJsonPath('user_id', null);
            }

            $response = $probe->visit($this, $tenant, '/__auth-boundary/login', method: 'POST',
                data: authenticationBoundaryCredentials($platform, $scope))
                ->assertOk()
                ->assertJsonPath('guard', $guard)
                ->assertJsonPath('user_id', $platform->id)
                ->assertJsonPath('user_name', $scope);
            $cookies[$scope] = $probe->cookies($response);

            expect(Auth::guard('tenant')->hasUser())->toBeFalse();
        }

        foreach (['primary', 'secondary', 'platform', 'primary'] as $scope) {
            $probe->visit($this, $scopes[$scope], '/__auth-boundary/protected', $cookies[$scope])->assertOk()
                ->assertJsonPath('user_name', $scope);
            expect(Auth::getDefaultDriver())->toBe('web');
            expect(Auth::guard('tenant')->hasUser())->toBeFalse();
        }

        foreach ($scopes as $scope => $tenant) {
            foreach (array_diff_key($scopes, [$scope => true]) as $other => $otherTenant) {
                $probe->visit($this, $otherTenant, '/__auth-boundary/protected', $cookies[$scope])
                    ->assertUnauthorized();
            }
        }

        $this->call('GET', 'http://unknown-'.bin2hex(random_bytes(8)).'.'.config('domains.platform').'/__auth-boundary',
            cookies: $cookies['primary'])->assertNotFound();
        $probe->assertRestored();

        $probe->visit($this, $a, '/__auth-boundary/logout', $cookies['primary'], 'POST')
            ->assertOk()
            ->assertJsonPath('user_id', null);
        $probe->visit($this, $a, '/__auth-boundary', $cookies['primary'])->assertJsonPath('user_id', null);
        $probe->visit($this, $b, '/__auth-boundary', $cookies['secondary'])->assertJsonPath('user_name', 'secondary');
        $probe->visit($this, path: '/__auth-boundary', cookies: $cookies['platform'])->assertJsonPath('user_name', 'platform');
    } finally {
        try {
            $probe->cleanup();
        } finally {
            $platform->delete();
        }
    }
});

it('recalls a remembered account only in its own scope and revokes the token on logout', function (): void {
    $a = provisionAuthenticationBoundaryTenant($this->tenantFixtures, 'primary');
    $b = provisionAuthenticationBoundaryTenant($this->tenantFixtures, 'secondary');
    $probe = new StateProbe([$a, $b]);
    $platform = createAuthenticationBoundaryUser('platform', 'en');

    try {
        $a->run(fn (): User => createAuthenticationBoundaryUser('primary', 'ar', $platform));
        $b->run(fn (): User => createAuthenticationBoundaryUser('secondary', 'pt_BR', $platform));

        $login = $probe->visit($this, $a, '/__auth-boundary/login', method: 'POST', data: [
            ...authenticationBoundaryCredentials($platform, 'primary'),
            'remember' => true,
        ])->assertOk();
        $remember = authenticationBoundaryRememberCookie($login, 'tenant');

        $probe->visit($this, $b, '/__auth-boundary', $remember)->assertOk()->assertJsonPath('user_id', null);
        $probe->visit($this, path: '/__auth-boundary', cookies: $remember)->assertOk()->assertJsonPath('user_id', null);
        $remembered = $probe->visit($this, $a, '/__auth-boundary', $remember)
            ->assertOk()
            ->assertJsonPath('user_name', 'primary')
            ->assertJsonPath('locale', 'ar');
        $probe->visit($this, $a, '/__auth-boundary/logout', $probe->cookies($remembered) + $remember, 'POST')
            ->assertOk()
            ->assertCookieExpired(array_key_first($remember));
        $probe->visit($this, $a, '/__auth-boundary', $remember)->assertOk()->assertJsonPath('user_id', null);

        $platformLogin = $probe->visit($this, path: '/__auth-boundary/login', method: 'POST', data: [
            ...authenticationBoundaryCredentials($platform, 'platform'),
            'remember' => true,
        ])->assertOk();
        $platformRemember = authenticationBoundaryRememberCookie($platformLogin, 'web');
        $probe->visit($this, $a, '/__auth-boundary', $platformRemember)->assertOk()->assertJsonPath('user_id', null);
        $probe->visit($this, path: '/__auth-boundary/protected', cookies: $platformRemember)
            ->assertOk()
            ->assertJsonPath('guard', 'web')
            ->assertJsonPath('user_name', 'platform');
    } finally {
        try {
            $probe->cleanup();
        } finally {
            $platform->delete();
        }
    }
});

it('uses persisted locale after identity resolution while preserving scoped query and session choices', function (): void {
    $tenant = provisionAuthenticationBoundaryTenant($this->tenantFixtures, 'secondary');
    $probe = new StateProbe([$tenant]);
    $platform = createAuthenticationBoundaryUser('platform', 'ar');

    try {
        $tenant->run(fn (): User => createAuthenticationBoundaryUser('secondary', 'pt_BR', $platform));
        $credentials = authenticationBoundaryCredentials($platform, 'secondary');
        $path = '/__auth-boundary';

        $probe->visit($this, $tenant, $path)->assertOk()->assertJsonPath('locale', 'en');
        $probe->visit($this, $tenant, $path.'/login?lang=ar', method: 'POST',
            data: authenticationBoundaryCredentials($platform, 'platform'))
            ->assertUnauthorized()
            ->assertJsonPath('locale', 'ar')
            ->assertJsonPath('user_id', null);
        expect(app()->getLocale())->toBe('en');

        $login = $probe->visit($this, $tenant, $path.'/login', method: 'POST', data: $credentials)
            ->assertOk()
            ->assertJsonPath('locale', 'pt_BR');
        $cookies = $probe->cookies($login);
        $probe->visit($this, $tenant, $path.'?lang=unsupported', $cookies)->assertJsonPath('locale', 'pt_BR');
        $probe->visit($this, $tenant, $path.'/logout', $cookies, 'POST')->assertJsonPath('locale', 'en');

        $guest = $probe->visit($this, $tenant, $path.'?lang=ar')->assertJsonPath('locale', 'ar');
        $login = $probe->visit($this, $tenant, $path.'/login', $probe->cookies($guest), 'POST', $credentials)
            ->assertJsonPath('locale', 'ar');
        expect($login->json('session_id'))->not->toBe($guest->json('session_id'));

        $cookies = $probe->cookies($login);
        $probe->visit($this, $tenant, $path, $cookies)->assertJsonPath('locale', 'ar');
        $probe->visit($this, $tenant, $path.'?lang=en', $cookies)->assertJsonPath('locale', 'en');
        $probe->visit($this, $tenant, $path.'?lang=unsupported', $cookies)->assertJsonPath('locale', 'en');
        $logout = $probe->visit($this, $tenant, $path.'/logout', $cookies, 'POST')->assertOk();
        $probe->visit($this, $tenant, $path, $probe->cookies($logout))
            ->assertJsonPath('locale', 'en')
            ->assertJsonPath('user_id', null);
        $probe->visit($this, $tenant, $path.'/login', $probe->cookies($logout), 'POST', $credentials)
            ->assertJsonPath('locale', 'pt_BR');
    } finally {
        try {
            $probe->cleanup();
        } finally {
            $platform->delete();
        }
    }
});
