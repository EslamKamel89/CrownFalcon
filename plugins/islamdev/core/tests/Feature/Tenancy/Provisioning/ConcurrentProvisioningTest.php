<?php

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\Process\Process;

it('serializes competing commands into one tenant without orphan resources', function () {
    $label = Probe::label();
    $before = Probe::snapshot();
    $lock = Probe::connect();
    $lock->prepare('SELECT pg_advisory_lock(73401, hashtext(?))')->execute([$label]);
    $children = [];
    $released = false;
    try {
        foreach ([1, 2] as $number) {
            $child = new Process([PHP_BINARY, 'artisan', 'tenants:create-local', $label, '--no-interaction'], base_path());
            $child->setTimeout(45);
            $child->start();
            $children[] = $child;
        }
        $deadline = microtime(true) + 20;
        $waiting = 0;
        do {
            $waiting = (int) DB::connection('provisioning')->selectOne(
                "SELECT count(*) AS total FROM pg_locks WHERE locktype = 'advisory' AND classid = 73401::oid AND objid = (hashtext(?)::bigint & 4294967295)::oid AND objsubid = 2 AND database = (SELECT oid FROM pg_database WHERE datname = 'crownfalcon_test') AND NOT granted",
                [$label],
            )->total;
            if ($waiting === 2) {
                break;
            }
            foreach ($children as $child) {
                expect($child->isRunning())->toBeTrue($child->getOutput().$child->getErrorOutput());
            }
            usleep(50000);
        } while (microtime(true) < $deadline);
        expect($waiting)->toBe(2);
        $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
        $released = true;
        foreach ($children as $child) {
            expect($child->wait())->toBe(0, $child->getOutput().$child->getErrorOutput());
        }
        $domains = Domain::query()->where('domain', $label)->get();
        expect($domains)->toHaveCount(1);
        $tenant = $domains->first()->tenant;
        $this->tenantFixtures->remember($tenant);
        $after = Probe::snapshot();
        expect(array_values(array_diff($after['databases'], $before['databases'])))->toBe([$tenant->tenancy_db_name]);
        expect(array_values(array_diff($after['roles'], $before['roles'])))->toBe([$tenant->tenancy_db_username]);
        $this->tenantFixtures->cleanup();
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        if (! $released) {
            $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
        }
        foreach ($children as $child) {
            if ($child->isRunning()) {
                $child->stop(2);
            }
        }
        $tenant = Domain::query()->where('domain', $label)->first()?->tenant;
        if ($tenant !== null) {
            $this->tenantFixtures->remember($tenant);
        }
    }
});
