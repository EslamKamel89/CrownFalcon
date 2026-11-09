<?php

namespace Tests\Support;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use PHPUnit\Framework\Assert;
use Stancl\Tenancy\CacheManager;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Tests\TestCase;

final class StateProbe
{
    /**
     * Unique identifier used to separate this test's resources.
     */
    public readonly string $run;

    /**
     * Relative private-file path shared across the tested contexts.
     */
    public readonly string $file;

    /**
     * Session IDs grouped by tenant ID or the central context.
     * Example:
     * [
     *     'central' => ['session-id-1' => true],
     *     'tenant-uuid-a' => ['session-id-2' => true],
     *     'tenant-uuid-b' => ['session-id-3' => true],
     * ]
     *
     * @var array<string, array<string, true>>
     */
    private array $sessions = [];

    /**
     * Original storage paths and Redis prefixes used to verify restoration.
     *
     * Example:
     * [
     *     0 => '/var/www/html/storage',
     *     1 => '/var/www/html/storage/app/private/',
     *     2 => '/var/www/html/storage/app/public/',
     *     3 => 'crownfalcon-database-',
     *     4 => 'crownfalcon-database-',
     * ]
     *
     * @var array{
     *     0: string,
     *     1: string,
     *     2: string,
     *     3: string,
     *     4: string
     * }
     */
    private array $baseline;

    /**
     * Creates unique test resource names, records the original storage paths
     * and Redis prefixes, and registers platform and tenant test routes.
     *
     * The routes exercise cache, session, private-file, and authentication
     * behavior, including deliberate failures to verify state cleanup.
     *
     * @param  array<Tenant>  $tenants  Tenants whose test resources will be cleaned up.
     */
    public function __construct(private array $tenants)
    {
        $this->run = 'step10_'.bin2hex(random_bytes(6));
        $this->file = $this->run.'/same.txt';
        $this->baseline = [
            storage_path(),
            Storage::disk('local')->path(''),
            Storage::disk('public')->path(''),
            Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX),
            Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX),
        ];

        foreach ([config('domains.platform'), '{tenant}.'.config('domains.platform')] as $index => $domain) {
            Route::domain($domain)
                ->middleware($index === 0 ? ['web'] : ['web', ScopeSessions::class])
                ->match(['GET', 'POST'], '/__step10/{operation}', function (Request $request) {
                    $this->rememberSession($request->session()->getId());
                    $operation = $request->route('operation');
                    $guard = Auth::guard(Filament::getPanel('admin')->getAuthGuard());

                    if ($operation === 'write') {
                        $value = $request->input('value');
                        abort_unless(is_string($value), 422);
                        Cache::put($this->run, $value, 600);
                        $request->session()->put('step10_value', $value);
                        Storage::disk('local')->put($this->file, $value);
                    } elseif ($operation === 'clear') {
                        abort_unless(tenancy()->initialized, 403);
                        Cache::flush();
                    } elseif ($operation === 'fail') {
                        $guard->setUser(User::factory()->make(['id' => 987654]));
                        throw new \RuntimeException('Intentional Step 10 request failure');
                    } elseif ($operation === 'login') {
                        abort_if(tenancy()->initialized, 404);
                        abort_unless($guard->attempt($request->only('email', 'password')), 422);
                        $request->session()->regenerate();
                        $this->rememberSession($request->session()->getId());
                    }

                    return response()->json([
                        'cache' => Cache::get($this->run),
                        'session' => $request->session()->get('step10_value'),
                        'file' => Storage::disk('local')->exists($this->file)
                            ? Storage::disk('local')->get($this->file) : null,
                        'path' => Storage::disk('local')->path($this->file),
                        'user' => $guard->id(),
                        'session_id' => $request->session()->getId(),
                    ]);
                });
        }
    }

    /**
     * Sends a platform or tenant test request, validates any session cookie,
     * tracks its session ID for cleanup, and optionally checks state restoration.
     *
     * @param  array<string, string>  $cookies  Request cookie names and values.
     * @param  array<string, mixed>  $data  Request input values.
     */
    public function visit(
        TestCase $test,
        ?Tenant $tenant = null,
        string $path = '/__step10/read',
        array $cookies = [],
        string $method = 'GET',
        array $data = [],
        bool $checkRestored = true,
    ): TestResponse {
        $response = $test->call($method, RequestProbe::url($path, $tenant), $data, $cookies, [], [
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $name = config('session.cookie');
        if ($cookie = $response->getCookie($name, false)) {
            Assert::assertEmpty($cookie->getDomain(), 'Session cookies must be host-only.');
            Assert::assertTrue($cookie->isHttpOnly());
            Assert::assertSame('/', $cookie->getPath());
            $this->sessions[$tenant?->id ?? 'central'][$response->getCookie($name)->getValue()] = true;
        }
        if ($checkRestored) {
            $this->assertRestored();
        }

        return $response;
    }

    /** @return array<string, string> */
    public function cookies(TestResponse $response): array
    {
        $name = config('session.cookie');
        $cookie = $response->getCookie($name, false);
        Assert::assertNotNull($cookie, 'Expected a real encrypted session cookie.');

        return [$name => $cookie->getValue()];
    }

    public function within(?Tenant $tenant, callable $callback): mixed
    {
        tenancy()->end();
        try {
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }

            return $callback();
        } finally {
            tenancy()->end();
            $this->forgetSession();
        }
    }

    /** @param array<string, mixed> $values */
    public function seedSession(?Tenant $tenant, string $id, array $values): void
    {
        $this->within($tenant, function () use ($id, $values): void {
            $this->forgetSession();
            $store = app('session')->driver();
            $store->setId($id);
            $store->start();
            $store->put($values);
            $store->save();
            $this->rememberSession($id);
        });
    }

    public function assertRestored(): void
    {
        RequestProbe::assertCentral();
        Assert::assertSame($this->baseline, [
            storage_path(),
            Storage::disk('local')->path(''),
            Storage::disk('public')->path(''),
            Redis::connection('sessions')->client()->getOption(\Redis::OPT_PREFIX),
            Redis::connection('queue')->client()->getOption(\Redis::OPT_PREFIX),
        ]);
        Assert::assertNotInstanceOf(CacheManager::class, app('cache'));
        Assert::assertNull(tenancy()->getBootstrappersUsing);
        Assert::assertFalse(Auth::guard(Filament::getPanel('admin')->getAuthGuard())->hasUser());
        Assert::assertNull(app('session')->driver()->get('step10_value'));
    }

    public function cleanup(): void
    {
        foreach ([null, ...$this->tenants] as $tenant) {
            $this->within($tenant, function () use ($tenant): void {
                if ($tenant === null) {
                    Cache::forget($this->run);
                } else {
                    Cache::flush();
                }
                Storage::disk('local')->deleteDirectory($this->run);
                $this->forgetSession();
                foreach (array_keys($this->sessions[$tenant?->id ?? 'central'] ?? []) as $id) {
                    app('session')->driver()->getHandler()->destroy($id);
                }
            });
        }
        Storage::disk('public')->deleteDirectory($this->run);
    }

    private function rememberSession(string $id): void
    {
        $this->sessions[tenancy()->tenant?->getTenantKey() ?? 'central'][$id] = true;
    }

    private function forgetSession(): void
    {
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Session::clearResolvedInstance('session');
        Auth::forgetGuards();
    }
}
