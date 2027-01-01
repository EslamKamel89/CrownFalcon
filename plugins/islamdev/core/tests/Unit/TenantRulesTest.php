<?php

declare(strict_types=1);

use IslamDev\Core\Tenancy\TenantNames;
use IslamDev\Core\Tenancy\TenantServers;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\Trial\TrialAccess;

require_once __DIR__.'/../Fixtures/Tenancy/TrialAccess.php';

test('names and runtime credentials agree without booting the application', function (): void {
    $names = new TenantNames(TrialAccess::A);
    expect($names->role)->toBe('cf_u_0000000000004000800000000000000a')
        ->and($names->database)->toBe('cf_t_0000000000004000800000000000000a')
        ->and(TenantNames::normalizeLabel('  East-1 '))->toBe('east-1')
        ->and($names->runtimePassword(json_encode([$names->role, ' keep spaces '])))->toBe(' keep spaces ');
    expect(fn () => new TenantNames(strtoupper(TrialAccess::A)))->toThrow(RuntimeException::class);
    expect(fn () => new TenantNames(TrialAccess::A."\n"))->toThrow(RuntimeException::class);
    expect(fn () => TenantNames::normalizeLabel(' ADMIN '))->toThrow(RuntimeException::class);
});

test('the sealed pair must name precisely the restricted account and a usable password', function (): void {
    $names = new TenantNames(TrialAccess::A);
    $other = new TenantNames(TrialAccess::B);
    foreach ([[$other->role, 'other'], [$names->role], [$names->role, 1], [$names->role, ' '],
        [$names->role, "one\0two"], [$names->role, 'password', 'extra']] as $pair) {
        expect(fn () => $names->runtimePassword(json_encode($pair)))->toThrow(RuntimeException::class);
    }
    expect(fn () => $names->runtimePassword('not json'))->toThrow(JsonException::class);
});

test('placement requires one resolved address and the configured port', function (): void {
    $endpoint = ['host' => 'fixture', 'port' => 5432];
    $ip = '192.0.2.1';
    expect(TenantServers::matchesEndpoint($endpoint, [$ip], $ip, 5432))->toBeTrue();
    foreach ([false, [], ['192.0.2.2'], [$ip, '192.0.2.2']] as $addresses) {
        expect(TenantServers::matchesEndpoint($endpoint, $addresses, $ip, 5432))->toBeFalse();
    }
    expect(TenantServers::matchesEndpoint($endpoint, [$ip], $ip, 5433))->toBeFalse();
});

test('operator credentials cannot contain a null byte', function (string $key): void {
    $servers = new TenantServers(['primary' => ['host' => 'postgres', 'port' => 5432]]);
    $login = ['username' => 'operator', 'password' => 'password'];
    $login[$key] .= "\0tail";
    expect(fn () => $servers->provisioningTarget('primary', ['primary' => $login]))
        ->toThrow(RuntimeException::class, 'Provisioning login unavailable.');
})->with(['username', 'password']);

test('tenant identity, membership and edit permission are independent conditions', function (): void {
    $actor = new TrialAccess(TrialAccess::A, 7, 'fixture');
    $actor->requireTenant(TrialAccess::A);
    TrialAccess::requireAccess(member: true, edit: false, editor: false);
    TrialAccess::requireAccess(member: true, edit: true, editor: true);
    expect(fn () => $actor->requireTenant(TrialAccess::B))->toThrow(AccessDeniedHttpException::class);
    expect(fn () => TrialAccess::requireAccess(member: false, edit: false, editor: true))->toThrow(AccessDeniedHttpException::class);
    expect(fn () => TrialAccess::requireAccess(member: true, edit: true, editor: false))->toThrow(AccessDeniedHttpException::class);
});
