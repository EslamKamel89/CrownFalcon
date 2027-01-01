<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use IslamDev\Core\Tenancy\TenantRegistry;
use IslamDev\Core\Tenancy\TenantServers;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    $this->db = $this->app['db']->connection('central');
    $this->endpoints = [
        'primary' => ['host' => 'postgres', 'port' => 5432],
        'secondary' => ['host' => 'postgres-secondary', 'port' => 5432],
    ];
    $this->app['config']->set('tenant_servers', $this->endpoints);
    $this->registry = $this->app->make(TenantRegistry::class);
    $this->id = '550e8400-e29b-41d4-a716-446655440000';
});

test('explicit placement seals the runtime login and returns only safe metadata', function (): void {
    $password = bin2hex(random_bytes(32));
    $receipt = $this->registry->register(strtoupper($this->id), ' Acme ', 'secondary', $password);
    expect($receipt)->toBe(['id' => $this->id, 'domain' => 'acme', 'server_id' => 'secondary']);
    expect(serialize($receipt))->not->toContain($password, 'cf_u_', 'cf_t_');
    $record = $this->db->table('tenants')->where('id', $this->id)->first();
    expect(json_encode($record))->not->toContain($password, 'cf_u_');
    expect($record->server_id)->toBe('secondary');
    expect($record->tenancy_db_name)->toBe('cf_t_550e8400e29b41d4a716446655440000');
    $pair = $this->app['encrypter']->decryptString($record->runtime_credentials);
    expect(json_decode($pair, true))->toBe(['cf_u_550e8400e29b41d4a716446655440000', $password]);
    expect($this->app['db']->getDefaultConnection())->toBe('central');
});

test('duplicate labels and conflicting assignments leave the original registration intact', function (): void {
    $this->registry->register($this->id, 'acme', 'primary', 'secret');
    $other = '550e8400-e29b-41d4-a716-446655440001';
    foreach ([[$other, 'ACME'], [strtoupper($this->id), 'other']] as [$id, $label]) {
        try {
            $this->registry->register($id, $label, 'secondary', 'private-value');
            $this->fail('Duplicate registration succeeded');
        } catch (RuntimeException $error) {
            expect($error->getMessage())->toBe('Tenant registration failed.');
            expect($error->getPrevious())->toBeNull();
            expect((string) $error)->not->toContain('private-value', 'cf_u_', 'cf_t_');
        }
    }
    expect($this->db->table('tenants')->where('id', $other)->exists())->toBeFalse();
    expect($this->db->table('tenants')->where('id', $this->id)->value('server_id'))->toBe('primary');
});

test('the database prevents direct identity or server changes', function (string $field, string $value): void {
    $this->registry->register($this->id, 'acme', 'primary', 'secret');
    expect(fn () => $this->db->transaction(fn () => $this->db->table('tenants')
        ->where('id', $this->id)->update([$field => $value])))->toThrow(QueryException::class, 'immutable');
    expect($this->db->table('tenants')->where('id', $this->id)->value('server_id'))->toBe('primary');
})->with([['server_id', 'secondary'], ['id', '550e8400-e29b-41d4-a716-446655440001']]);

test('invalid or reserved labels fail closed', function (string $label): void {
    expect(fn () => $this->registry->register($this->id, $label, 'primary', 'secret'))
        ->toThrow(RuntimeException::class, 'Invalid or reserved');
    expect($this->db->table('tenants')->where('id', $this->id)->exists())->toBeFalse();
})->with(['www', ' Admin ', 'api', 'mail', 'assets', 'vite', '-bad', 'bad-', 'two.parts', '', str_repeat('a', 64)]);

test('unknown or ambiguous destinations cannot fall back to primary', function (): void {
    expect(fn () => $this->registry->register($this->id, 'acme', 'unknown', 'secret'))->toThrow(RuntimeException::class);
    expect(fn () => (new TenantServers([]))->endpoint('primary'))->toThrow(RuntimeException::class);
    $servers = new TenantServers(['primary' => $this->endpoints['primary'], 'alias' => $this->endpoints['primary']]);
    expect(fn () => $servers->endpoint('primary'))->toThrow(RuntimeException::class, 'Ambiguous');
    expect($this->db->table('tenants')->where('id', $this->id)->exists())->toBeFalse();
});

test('a non-central connection cannot own the registry', function (): void {
    $other = new Connection(null, config: ['name' => 'tenant']);
    $servers = new TenantServers($this->endpoints);

    expect(fn () => new TenantRegistry($other, $servers, $this->app['encrypter']))
        ->toThrow(RuntimeException::class, 'Central registry connection required.');
});

test('an invalid secondary endpoint cannot reserve a tenant or domain', function (?string $host, int|string $port): void {
    $this->endpoints['secondary'] = ['host' => $host, 'port' => $port];
    $this->app['config']->set('tenant_servers', $this->endpoints);
    $registry = $this->app->make(TenantRegistry::class);

    expect(fn () => $registry->register($this->id, 'acme', 'secondary', 'secret'))
        ->toThrow(RuntimeException::class);
    expect($this->db->table('tenants')->where('id', $this->id)->exists())->toBeFalse();
    expect($this->db->table('domains')->where('domain', 'acme')->exists())->toBeFalse();
})->with([
    'disabled' => [null, 5432],
    'invalid host' => ['bad host', 5432],
    'absolute alias' => ['postgres.', 5432],
    'case-insensitive duplicate' => ['POSTGRES', '5432'],
    'invalid port' => ['postgres-secondary', 'wrong'],
    'zero port' => ['postgres-secondary', 0],
    'out of range' => ['postgres-secondary', 65536],
]);

test('an unencodable password leaves no registration or credential in the error', function (): void {
    try {
        $this->registry->register($this->id, 'acme', 'primary', "private-value\xFF");
        $this->fail('Invalid credentials were stored');
    } catch (RuntimeException $error) {
        expect($error->getMessage())->toBe('Tenant registration failed.');
        expect($error->getPrevious())->toBeNull();
        expect((string) $error)->not->toContain('private-value');
    }

    expect($this->db->table('tenants')->where('id', $this->id)->exists())->toBeFalse();
    expect($this->db->table('domains')->where('domain', 'acme')->exists())->toBeFalse();
});

test('operator credentials remain isolated from runtime endpoints and serialization', function (): void {
    $servers = new TenantServers($this->endpoints);
    $logins = ['primary' => ['username' => 'provisioner', 'password' => 'operator-secret']];
    $target = $servers->provisioningTarget('primary', $logins);
    expect($target->endpoint)->toBe($this->endpoints['primary']);
    $login = $target->login;
    expect($login->getValue())->toBe($logins['primary']);
    expect(json_encode($login))->toBe('{}');
    expect(fn () => serialize($login))->toThrow(Exception::class);
    expect($servers->endpoint('primary'))->toBe($this->endpoints['primary']);
    expect(serialize($servers))->not->toContain('operator-secret', 'provisioner');
    expect(fn () => $servers->provisioningTarget('secondary', $logins))->toThrow(RuntimeException::class, 'Provisioning login unavailable.');
    $logins['primary']['username'] = 'cf_u_tenant';
    expect(fn () => $servers->provisioningTarget('primary', $logins))->toThrow(RuntimeException::class, 'Provisioning login unavailable.');
});

test('invalid identities and blank runtime secrets cannot reserve a domain', function (): void {
    expect(fn () => $this->registry->register($this->id, 'acme', 'primary', "prefix\0secret"))->toThrow(RuntimeException::class);
    expect(fn () => $this->registry->register('invalid', 'acme', 'primary', 'secret'))->toThrow(RuntimeException::class);
    expect(fn () => $this->registry->register($this->id, 'acme', 'primary', ' '))->toThrow(RuntimeException::class);
    expect($this->db->table('domains')->where('domain', 'acme')->exists())->toBeFalse();
});

test('central migrations create UUID links and encrypted storage without plaintext columns', function (): void {
    $schema = $this->db->getSchemaBuilder();
    expect($schema->getColumnType('tenants', 'id'))->toBe('uuid');
    expect($schema->getColumnType('domains', 'tenant_id'))->toBe('uuid');
    expect($schema->getColumnListing('tenants'))
        ->toContain('server_id', 'tenancy_db_name', 'runtime_credentials')
        ->not->toContain('tenancy_db_username', 'tenancy_db_password');
});

test('the registry rejects invalid direct writes', function (array $values, string $error): void {
    $row = $values + ['id' => $this->id, 'server_id' => 'primary'];

    expect(fn () => $this->db->transaction(fn () => $this->db->table('tenants')->insert($row)))
        ->toThrow(QueryException::class, $error);
    expect($this->db->table('tenants')->where('id', $this->id)->exists())->toBeFalse();
})->with([
    'missing placement' => [['server_id' => null], '23502'],
    'invalid server ID' => [['server_id' => 'Primary!'], 'tenants_server_id_check'],
    'database without login' => [['tenancy_db_name' => 'cf_t_example'], 'tenants_check'],
    'login without database' => [['runtime_credentials' => 'opaque'], 'tenants_check'],
]);

test('domain constraints reject direct writes outside the label policy', function (string $domain): void {
    $this->db->table('tenants')->insert(['id' => $this->id, 'server_id' => 'secondary']);
    $row = ['tenant_id' => $this->id, 'domain' => $domain];

    expect(fn () => $this->db->transaction(fn () => $this->db->table('domains')->insert($row)))
        ->toThrow(QueryException::class, 'domains_domain_check');
})->with(['Admin', 'admin', 'two.parts', '-acme', 'acme-']);

test('domain mappings require a registered tenant and follow its deletion', function (): void {
    $row = ['tenant_id' => $this->id, 'domain' => 'acme'];
    expect(fn () => $this->db->transaction(fn () => $this->db->table('domains')->insert($row)))
        ->toThrow(QueryException::class, '23503');

    $this->registry->register($this->id, 'acme', 'secondary', 'secret');
    expect($this->db->table('domains')->where($row)->exists())->toBeTrue();
    $this->db->table('tenants')->where('id', $this->id)->delete();
    expect($this->db->table('domains')->where($row)->exists())->toBeFalse();
});
