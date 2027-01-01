<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\LostConnectionException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use IslamDev\Core\Tenancy\TenantConnections;
use IslamDev\Core\Tenancy\TenantDatabase;
use IslamDev\Core\Tenancy\TenantNames;
use IslamDev\Core\Tenancy\TenantServers;
use Tests\Trial\TrialAccess;

require_once __DIR__.'/../../Fixtures/Tenancy/bootstrap.php';

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->central = $this->app['db']->connection('central');
    $this->tenants = $this->app->make(TenantConnections::class);
    $this->servers = new TenantServers($this->app['config']->get('tenant_servers'));
});

test('central A B central reads retain the default and release every builder and handle', function (): void {
    $central = $this->central;
    $read = fn () => $central->table('trial_records')->where('id', 42)->value('title');
    expect($read())->toBe('Central Atlas');
    foreach ([TrialAccess::A => 'A', TrialAccess::B => 'B'] as $id => $letter) {
        $result = $this->tenants->run($id, function (TenantDatabase $scope) use ($id, $letter, &$handle, &$builder): string {
            expect($scope->id)->toBe($id)->and($scope->serverId)->toBe($letter === 'A' ? 'primary' : 'secondary');
            $handle = $scope->connection;
            expect($this->app['db']->getDefaultConnection())->toBe('central')
                ->and($this->app['db']->getConnections())->toBe(['central' => $this->central])
                ->and($handle->getConfig())->not->toHaveKeys(['username', 'password']);
            $builder = $handle->table('trial_records')->where('id', 42);

            return $builder->value('title');
        });
        expect($result)->toBe($letter.' Atlas')->and($handle->getRawPdo())->toBeNull()
            ->and($handle->transactionLevel())->toBe(0);
        expect(fn () => $builder->first())->toThrow(LostConnectionException::class);
        expect(fn () => $handle->select('select 1'))->toThrow(LostConnectionException::class);
    }
    expect($read())->toBe('Central Atlas')->and($this->app['db']->getDefaultConnection())->toBe('central');
});

test('registry corruption never invokes an operation or exposes credentials', function (string $case): void {
    $id = TrialAccess::A;
    $rows = $this->central->table('tenants')->where('id', $id);
    $encrypter = $this->app['encrypter'];
    $ciphertext = $rows->value('runtime_credentials');
    $login = 'cf_u_'.str_replace('-', '', $id);
    $badPair = $encrypter->encryptString(json_encode([$login, 'private-test-value']));
    match ($case) {
        'missing' => $rows->update(['runtime_credentials' => null, 'tenancy_db_name' => null]),
        'ciphertext' => $rows->update(['runtime_credentials' => $ciphertext.'!corrupt']),
        'key' => $this->tenants = new TenantConnections($this->central, $this->servers, new Encrypter(random_bytes(16))),
        'database' => $rows->update(['tenancy_db_name' => 'crownfalcon_test']),
        'login' => $rows->update(['runtime_credentials' => $encrypter->encryptString('["test_app","private-test-value"]')]),
        'password' => $rows->update(['runtime_credentials' => $badPair]),
        'placement' => $this->tenants = new TenantConnections($this->central, new TenantServers([]), $encrypter),
        'unknown' => $id = '00000000-0000-4000-8000-00000000000f',
        'absent database' => $id = '00000000-0000-4000-8000-00000000000c',
        'invalid key' => $id = 'not-a-uuid',
    };
    try {
        $this->tenants->run($id, fn () => $this->fail('Operation was reached'));
        $this->fail('Connection succeeded');
    } catch (RuntimeException $error) {
        expect($error->getMessage())->toBe('Tenant connection unavailable.')
            ->and($error->getPrevious())->toBeNull()
            ->and((string) $error)->not->toContain('private-test-value', $login, $ciphertext);
    }
    expect($this->app['db']->getConnections())->toBe(['central' => $this->central]);
    expect($this->central->selectOne('select 1 as healthy')->healthy)->toBe(1);
})->with(['missing', 'ciphertext', 'key', 'database', 'login', 'password', 'placement', 'unknown', 'absent database', 'invalid key']);

test('a non-central registry and a mismatched live database or server are rejected', function (): void {
    expect(fn () => new TenantConnections(new Connection(null), $this->servers, $this->app['encrypter']))
        ->toThrow(RuntimeException::class, 'Central registry');
    $this->tenants->run(TrialAccess::A, function (TenantDatabase $scope): void {
        $db = $scope->connection;
        expect(fn () => TenantDatabase::verify($db, new TenantNames(TrialAccess::B), 'primary', $this->servers->endpoint('primary')))
            ->toThrow(RuntimeException::class, 'mismatch');
        expect(fn () => TenantDatabase::verify($db, new TenantNames(TrialAccess::A), 'secondary', $this->servers->endpoint('secondary')))
            ->toThrow(RuntimeException::class, 'mismatch');
    });
});

test('partial verification releases the unregistered connection', function (): void {
    $this->app['events']->listen(QueryExecuted::class, function (QueryExecuted $query) use (&$handle): void {
        if (str_contains($query->sql, 'pg_catalog.pg_roles')) {
            $handle = $query->connection;
            throw new RuntimeException('interrupted');
        }
    });
    expect(fn () => $this->tenants->run(TrialAccess::A, fn () => $this->fail('Unverified scope')))
        ->toThrow(RuntimeException::class, 'Tenant connection unavailable.');
    expect($handle->getRawPdo())->toBeNull()->and($handle->transactionLevel())->toBe(0);
});

test('unfinished transactions cannot report success or survive a failed operation', function (bool $fail): void {
    $attempt = function (TenantDatabase $scope) use ($fail, &$handle): void {
        $handle = $scope->connection;
        $handle->beginTransaction();
        $handle->table('trial_records')->where('id', 42)->update(['title' => 'Uncommitted']);
        if ($fail) {
            throw new LogicException('original failure');
        }
    };
    expect(fn () => $this->tenants->run(TrialAccess::A, $attempt))
        ->toThrow(LogicException::class, $fail ? 'original failure' : 'left a transaction open');
    expect($handle->getRawPdo())->toBeNull()->and($handle->transactionLevel())->toBe(0);
    $title = $this->tenants->run(TrialAccess::A, fn (TenantDatabase $scope) => $scope->connection
        ->table('trial_records')->where('id', 42)->value('title'));
    expect($title)->toBe('A Atlas');
})->with([true, false]);

test('a released A builder cannot reconnect while B is active', function (): void {
    $this->tenants->run(TrialAccess::A, function (TenantDatabase $scope) use (&$stale): void {
        $stale = $scope->connection->table('trial_records')->where('id', 42);
        expect($stale->value('title'))->toBe('A Atlas');
    });

    $this->tenants->run(TrialAccess::B, function (TenantDatabase $scope) use ($stale): void {
        expect(fn () => $stale->value('title'))->toThrow(LostConnectionException::class);
        expect($scope->connection->table('trial_records')->where('id', 42)->value('title'))->toBe('B Atlas');
        expect($this->app['db']->getDefaultConnection())->toBe('central');
    });
});
