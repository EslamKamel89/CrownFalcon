<?php

declare(strict_types=1);

use IslamDev\Core\Tenancy\TenantProvisioner;

test('provisioning rejects unsafe inputs before database access', function (string $id, string $label, string $server, string $user, string $error): void {
    $provisioner = $this->app->make(TenantProvisioner::class);
    $provisioningLogins = ['primary' => ['username' => $user, 'password' => 'unused']];
    expect(fn () => $provisioner->provision($id, $label, $server, provisioningLogins: $provisioningLogins))->toThrow(RuntimeException::class, $error);
    $this->assertNoDatabaseConnections();
})->with([
    ['00000000-0000-4000-8000-00000000000A', 'example', 'primary', 'operator', 'Invalid tenant UUID'],
    ['00000000-0000-4000-8000-000000000001', 'example', 'primary', "operator\0extra", 'login unavailable'],
    ['unsafe', 'example', 'primary', 'operator', 'Invalid tenant UUID'],
    ['00000000-0000-4000-8000-000000000001', 'admin', 'primary', 'operator', 'reserved'],
    ['00000000-0000-4000-8000-000000000001', 'a.b', 'primary', 'operator', 'reserved'],
    ['00000000-0000-4000-8000-000000000001', 'example', 'unknown', 'operator', 'server is unavailable'],
    ['00000000-0000-4000-8000-000000000001', 'example', 'secondary', 'operator', 'login unavailable'],
    ['00000000-0000-4000-8000-000000000001', 'example', 'primary', 'cf_u_test', 'login unavailable'],
]);
