<?php

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Widgets\AccountWidget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Security\Filament\Pages\LanguagePreference;
use IslamDev\Core\Security\Models\ScopedPermission;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\CorePermissionCatalogue;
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
    public function action(string $snapshot, ?string $method, array $updates = []): TestResponse
    {
        return $this->send('POST', Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => $snapshot,
            'updates' => $updates,
            'calls' => $method === null ? [] : [['path' => '', 'method' => $method, 'params' => []]],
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

    $user = User::factory()->create($attributes);
    $user->givePermissionTo(ScopedPermission::query()->firstOrCreate([
        'guard_name' => $user->guardName(),
        'name' => CorePermissionCatalogue::AccessPanel,
    ]));

    return $user;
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

it('rejects an ungranted login and forbids signed updates and saves after revocation', function (string $panel): void {
    $tenant = $panel === 'tenant' ? provisionPanelEntryTenant($this->tenantFixtures, 'secondary') : null;
    $browser = new PanelEntryBrowser($this, $tenant);
    $local = static function (Closure $operation) use ($tenant): mixed {
        if ($tenant === null) {
            return $operation();
        }

        tenancy()->initialize($tenant);
        try {
            return $operation();
        } finally {
            tenancy()->end();
        }
    };
    $password = 'step58-panel-password';
    $user = $local(static fn (): User => User::factory()->create(['password' => $password]));
    $id = $user->getKey();

    try {
        $login = PanelEntryBrowser::snapshot($browser->visit('/login?lang=en'), 'data');
        $failure = $browser->action($login, 'authenticate', [
            'data.email' => $user->email,
            'data.password' => $password,
        ])->assertOk();
        $state = json_decode($failure->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
        expect($state['memo']['errors']['data.email'])
            ->toContain(trans('filament-panels::auth/pages/login.messages.failed', [], 'en'));
        $browser->visit()->assertRedirect($browser->url('/login'));

        $local(static function () use ($id): void {
            $account = User::query()->findOrFail($id);
            $account->givePermissionTo(ScopedPermission::query()->firstOrCreate([
                'guard_name' => $account->guardName(),
                'name' => CorePermissionCatalogue::AccessPanel,
            ]));
        });
        $browser->login($user->email, $password)->assertOk();
        $browser->visit()->assertOk();
        $page = $browser->visit('/language-preference');
        $snapshot = PanelEntryBrowser::snapshot($page, 'ownerId');
        $updated = $browser->action($snapshot, null, ['data.language' => 'ar'])->assertOk();
        $signed = $updated->json('components.0.snapshot');
        $state = json_decode($signed, true, flags: JSON_THROW_ON_ERROR);
        expect($state['data']['ownerId'])->toBe((string) $id);

        $local(static function () use ($id): void {
            $account = User::query()->findOrFail($id);
            $account->revokePermissionTo($account->permissions()->sole());
            expect($account->permissions()->exists())->toBeFalse();
        });

        $browser->action($signed, null, ['data.language' => 'en'])->assertForbidden();
        $browser->action($signed, 'save', ['data.language' => 'ar'])->assertForbidden();
        $browser->visit('/language-preference')->assertForbidden();
        $browser->visit()->assertForbidden();
        expect($local(static fn (): ?string => User::query()->findOrFail($id)->language))->toBeNull();
    } finally {
        try {
            $browser->cleanup();
        } finally {
            if ($tenant === null) {
                $user->delete();
            }
        }
    }
})->with(['admin', 'tenant']);
