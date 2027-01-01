<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Http\Middleware\EnsurePlatformHost;
use IslamDev\Core\Tenancy\TenantConnections;
use IslamDev\Core\Tenancy\TenantDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use Tests\Trial\TenantScreen;
use Tests\Trial\TrialAccess;

require_once __DIR__.'/../../Fixtures/Tenancy/bootstrap.php';

beforeEach(function (): void {
    $this->withoutMiddleware(EnsurePlatformHost::class);
    Livewire::component('trial-records', TenantScreen::class);
    $this->app['router']->middleware('web')->get('/trial', fn () => Livewire::mount('trial-records'));
    $this->tenants = $this->app->make(TenantConnections::class);
    $this->session(['trial' => ['tenant' => TrialAccess::A, 'actor' => 7]]);
    $this->withCookie(config('session.cookie'), session()->getId())->withCredentials();
    $this->open = function (string $host = 'a.localhost'): string {
        $page = $this->get("http://$host/trial")->assertOk()->getContent();
        expect(preg_match('/wire:snapshot="([^"]+)"/', $page, $matches))->toBe(1);
        expect($page)->not->toContain('cf_u_', 'runtime_credentials', 'cf_t_');

        return html_entity_decode($matches[1], ENT_QUOTES);
    };
    $this->update = function (string $snapshot, array $updates = [], string $method = 'save', string $host = 'a.localhost'): TestResponse {
        $params = $method === 'select' ? [43] : [];
        $calls = $method === '' ? [] : [['path' => '', 'method' => $method, 'params' => $params]];
        $path = route('default-livewire.update', absolute: false);

        return $this->postJson("http://$host$path", ['components' => [compact('snapshot', 'updates', 'calls')]], ['X-Livewire' => 'true']);
    };
    $this->queries = new ArrayObject;
    $this->handles = new ArrayObject;
    $this->app['events']->listen(QueryExecuted::class, function (QueryExecuted $query): void {
        if (preg_match('/trial_(records|links|choices|actors|editors)/', $query->sql, $match)) {
            if ($query->connection->getName() === 'tenant') {
                $this->handles[spl_object_id($query->connection)] = $query->connection;
            }
            $database = $query->connection->getPdo()->query('select current_database()')->fetchColumn();
            $this->queries[] = [$database, $match[1], explode(' ', $query->sql)[0]];
        }
    });
});

afterEach(function (): void {
    foreach ($this->handles as $connection) {
        expect($connection->getRawPdo())->toBeNull()->and($connection->transactionLevel())->toBe(0);
    }
});

test('a signed edit writes only the guarded A record and association', function (): void {
    $snapshot = ($this->open)();
    $response = ($this->update)($snapshot, ['title' => 'A Alpine', 'choice' => 2])->assertOk();
    $html = $response->json('components.0.effects.html');
    expect($html)->toContain('A Alpine · A South')->not->toContain('B Atlas', 'Central Atlas');
    $a = 'cf_t_'.str_replace('-', '', TrialAccess::A);
    expect(array_unique(array_column($this->queries->getArrayCopy(), 0)))->toBe([$a]);
    expect($this->queries->getArrayCopy())->toContain([$a, 'records', 'update'], [$a, 'links', 'update']);
    foreach ([TrialAccess::A => ['A Alpine', 2], TrialAccess::B => ['B Atlas', 1]] as $id => $expected) {
        $this->tenants->run($id, function (TenantDatabase $scope) use ($expected): void {
            $row = $scope->connection->table('trial_records')->join('trial_links', 'record_id', '=', 'id')->where('id', 42)->first();
            expect([$row->title, $row->choice_id])->toBe($expected);
        });
    }
    $central = $this->app['db']->connection('central');
    expect($central->table('trial_records')->where('id', 42)->value('title'))->toBe('Central Atlas')
        ->and($central->table('trial_links')->where('record_id', 42)->value('choice_id'))->toBe(1);
    ($this->update)($response->json('components.0.snapshot'), ['title' => 'A Atlas', 'choice' => 1])->assertOk();
});

test('a signed screen rejects replay before any protected query', function (string $case): void {
    $snapshot = ($this->open)();
    $host = 'a.localhost';
    match ($case) {
        'other tenant' => $host = 'b.localhost',
        'central' => $host = 'localhost',
        'expired' => $this->flushSession(),
        'actor changed' => $this->session(['trial' => ['tenant' => TrialAccess::A, 'actor' => 8]]),
    };
    if ($case === 'other tenant') {
        $this->session(['trial' => ['tenant' => TrialAccess::B, 'actor' => 7]]);
    }
    $this->app['session']->save();
    $this->queries->exchangeArray([]);
    ($this->update)($snapshot, ['title' => 'A Atlas'], 'save', $host)->assertForbidden();
    expect($this->queries)->toHaveCount(0);
})->with(['other tenant', 'central', 'expired', 'actor changed']);

test('target updates and altered signatures cannot load another record', function (bool $signed): void {
    $snapshot = ($this->open)();
    $this->queries->exchangeArray([]);
    $this->withoutExceptionHandling();
    if ($signed) {
        expect(fn () => ($this->update)($snapshot, ['target' => 43]))->toThrow(CannotUpdateLockedPropertyException::class);
    } else {
        $payload = json_decode($snapshot, true);
        $payload['data']['target'] = 43;
        expect(fn () => ($this->update)(json_encode($payload)))->toThrow(CorruptComponentPayloadException::class);
    }
    expect($this->queries)->toHaveCount(0);
})->with([true, false]);

test('direct saves require a current local grant before loading records', function (bool $revoke): void {
    $host = $revoke ? 'a.localhost' : 'b.localhost';
    $id = $revoke ? TrialAccess::A : TrialAccess::B;
    $this->session(['trial' => ['tenant' => $id, 'actor' => $revoke ? 8 : 7]]);
    $snapshot = ($this->open)($host);
    if ($revoke) {
        $this->get("http://$host/trial")->assertSee('Save order');
        $this->tenants->run($id, fn (TenantDatabase $scope) => $scope->connection->table('trial_editors')->where('actor_id', 8)->delete());
    } else {
        $this->get("http://$host/trial")->assertSee('Read only')->assertSee('B Atlas')->assertDontSee('Save order');
    }
    $this->queries->exchangeArray([]);
    ($this->update)($snapshot, ['title' => 'Denied'], 'save', $host)->assertForbidden();
    $database = 'cf_t_'.str_replace('-', '', $id);
    expect($this->queries->getArrayCopy())->toBe([[$database, 'actors', 'select'], [$database, 'editors', 'select']]);
})->with([true, false]);

test('list queries honor search filter ordering and bounded paging', function (): void {
    $snapshot = ($this->open)();
    $list = fn (array $options) => ($this->update)($snapshot, $options, '')->assertOk()->json('components.0.effects.html');
    expect($list(['search' => 'atlas']))->toContain('A Atlas')->not->toContain('A Beacon');
    expect($list(['filter' => 2]))->toContain('A Beacon')->not->toContain('A Atlas');
    expect($list(['sort' => 'amount']))->toContain('A Beacon', 'A Cove')->not->toContain('A Atlas');
    $second = ($this->update)($snapshot, ['page' => 2], '')->assertOk();
    expect($second->json('components.0.effects.html'))->toContain('A Cove', 'Page 2')->not->toContain('A Beacon');
    $reset = ($this->update)($second->json('components.0.snapshot'), ['filter' => 2], '')->assertOk();
    expect($reset->json('components.0.effects.html'))->toContain('Page 1', 'A Beacon');
    expect($list(['search' => "' or true --"]))->toContain('No matching orders');
    foreach ([['page' => 0], ['page' => 101], ['sort' => 'id desc'], ['filter' => -1], ['search' => str_repeat('x', 61)]] as $bad) {
        ($this->update)($snapshot, $bad, '')->assertBadRequest();
    }
});

test('invalid input and forged associations leave the order unchanged', function (array $changes, string $field): void {
    $snapshot = ($this->open)();
    $response = ($this->update)($snapshot, $changes)->assertOk();
    $state = json_decode($response->json('components.0.snapshot'), true);
    expect($state['memo']['errors'])->toHaveKey($field);
    expect($response->json('components.0.effects.html'))->toContain('role="alert"', 'A Atlas · A North');
    expect(array_column($this->queries->getArrayCopy(), 2))->not->toContain('update');
})->with([
    [['title' => ''], 'title'],
    [['title' => str_repeat('a', 61)], 'title'],
    [['choice' => 0], 'choice'],
    [['choice' => 999], 'choice'],
    [['amount' => '3.33333'], 'amount'],
    [['due' => '2026-02-30'], 'due'],
]);

test('selecting a local record refreshes signed form values without exposing foreign choices', function (): void {
    $response = ($this->update)(($this->open)(), [], 'select')->assertOk();
    $form = json_decode($response->json('components.0.snapshot'), true)['data'];
    expect([$form['target'], $form['choice'], $form['title'], $form['due']])->toBe([43, 2, 'A Beacon', null]);
    expect($response->json('components.0.effects.html'))->toContain('Order #43')->not->toContain('B only');
});

test('a fresh session for the same local actor cannot replay the old snapshot', function (): void {
    $snapshot = ($this->open)();
    $this->app['session']->start();
    $this->app['session']->regenerate();
    $this->withCookie(config('session.cookie'), session()->getId());
    $this->app['session']->save();
    $this->queries->exchangeArray([]);
    ($this->update)($snapshot)->assertForbidden();
    expect($this->queries)->toHaveCount(0);
});
