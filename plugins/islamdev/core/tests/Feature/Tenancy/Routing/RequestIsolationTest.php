<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use IslamDev\Core\Tenancy\Services\TenantDatabaseUnavailable;
use IslamDev\Core\Tests\Helpers\RequestProbe as Probe;

it('isolates consecutive A B and platform requests in the same application', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $table = Probe::table();
    Probe::routes($table);
    $ids = [$a->id, $b->id];
    sort($ids);
    try {
        Probe::seed($table, 'central');
        Probe::seed($table, 'tenant-a', $a);
        Probe::seed($table, 'tenant-b', $b);
        foreach ([[$a, 'tenant-a'], [$b, 'tenant-b'], [null, 'central'], [$a, 'tenant-a']] as [$tenant, $marker]) {
            $this->getJson(Probe::url('/__step9/context', $tenant))
                ->assertOk()
                ->assertJsonPath('tenant', $tenant?->id)
                ->assertJsonPath('database', $tenant?->tenancy_db_name ?? config('database.connections.central.database'))
                ->assertJsonPath('marker', $marker)
                ->assertJsonPath('user_connection', $tenant === null ? 'central' : 'tenant')
                ->assertJsonPath('registry_connection', 'central')
                ->assertJsonPath('domain_connection', 'central')
                ->assertJsonPath('registry_ids', $ids);
            Probe::assertCentral();
        }
    } finally {
        Probe::dropCentralTable($table);
    }
});

it('restores central context after a tenant controller throws', function () {
    $tenant = $this->tenantFixtures->create();
    $table = Probe::table();
    Probe::routes($table);
    Exceptions::fake();
    try {
        Probe::seed($table, 'central');
        $this->getJson(Probe::url('/__step9/throw', $tenant))->assertInternalServerError();
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Intentional Step 9 controller failure');
        Probe::assertCentral();
        $this->getJson(Probe::url('/__step9/context'))->assertOk()->assertJsonPath('marker', 'central');
        Probe::assertCentral();
    } finally {
        Probe::dropCentralTable($table);
    }
});

it('fails before the controller on broken tenant credentials and recovers for the next request', function (string $password) {
    $broken = $this->tenantFixtures->create();
    $healthy = $this->tenantFixtures->create();
    $original = $broken->tenancy_db_password;
    $table = Probe::table();
    Probe::routes($table);
    Exceptions::fake();
    try {
        Probe::seed($table, 'central');
        Probe::seed($table, 'healthy', $healthy);
        DB::connection('central')->table('tenants')->where('id', $broken->id)->update(['tenancy_db_password' => $password]);
        config(['step9.controller_entered' => false]);
        $this->getJson(Probe::url('/__step9/context', $broken))->assertInternalServerError();
        expect(config('step9.controller_entered'))->toBeFalse();
        Exceptions::assertReported(TenantDatabaseUnavailable::class);
        Probe::assertCentral();
        $this->getJson(Probe::url('/__step9/context', $healthy))->assertOk()->assertJsonPath('marker', 'healthy');
        Probe::assertCentral();
        $this->getJson(Probe::url('/__step9/context'))->assertOk()->assertJsonPath('marker', 'central');
        Probe::assertCentral();
    } finally {
        DB::connection('central')->table('tenants')->where('id', $broken->id)->update(['tenancy_db_password' => $original]);
        Probe::dropCentralTable($table);
    }
})->with(['missing password' => '', 'invalid password' => 'step9-wrong-password']);
