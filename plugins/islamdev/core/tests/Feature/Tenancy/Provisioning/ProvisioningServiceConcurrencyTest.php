<?php

use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\Process\Process;

it('serializes two direct-service processes into one migrated tenant and one reusable result', function () {
    $label = Probe::label();
    $candidates = [Probe::reserve($this->tenantFixtures), Probe::reserve($this->tenantFixtures)];
    $before = Probe::snapshot();
    $tenantCount = DB::connection('central')->table('tenants')->count();
    $domainCount = DB::connection('central')->table('domains')->count();
    $path = Probe::migration();
    $lock = Probe::connect();
    $children = [];
    $released = false;
    $acquired = false;
    $pdo = null;

    try {
        $lock->prepare('SELECT pg_advisory_lock(73401, hashtext(?))')->execute([$label]);
        $acquired = true;
        foreach ($candidates as $candidate) {
            $child = new Process([
                PHP_BINARY,
                base_path('plugins/islamdev/core/tests/Fixtures/Tenancy/provision-service.php'),
                $label,
                $candidate->id,
            ], base_path());
            $child->setTimeout(90);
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
        $results = [];
        foreach ($children as $child) {
            expect($child->wait())->toBe(0, $child->getOutput().$child->getErrorOutput());
            $results[] = json_decode(trim($child->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        }

        $flags = array_column($results, 'created');
        sort($flags);
        expect($flags)->toBe([false, true]);
        expect($results[0]['tenantId'])->toBe($results[1]['tenantId']);
        expect($results[0]['database'])->toBe($results[1]['database']);
        foreach ($results as $result) {
            expect($result['central'])->toBeTrue();
            expect($result['connectionsClosed'])->toBeTrue();
        }
        expect([$candidates[0]->id, $candidates[1]->id])->toContain($results[0]['tenantId']);
        $domains = Domain::query()->where('domain', $label)->get();
        expect($domains)->toHaveCount(1);
        $tenant = $domains->first()->tenant;
        expect($tenant->id)->toBe($results[0]['tenantId']);
        expect(DB::connection('central')->table('tenants')->count())->toBe($tenantCount + 1);
        expect(DB::connection('central')->table('domains')->count())->toBe($domainCount + 1);
        $after = Probe::snapshot();
        expect(array_values(array_diff($after['databases'], $before['databases'])))->toBe([$tenant->tenancy_db_name]);
        expect(array_values(array_diff($after['roles'], $before['roles'])))->toBe([$tenant->tenancy_db_username]);
        $pdo = Probe::connect($tenant);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $statement = $pdo->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
        $statement->execute([pathinfo($path, PATHINFO_FILENAME)]);
        expect((int) $statement->fetchColumn())->toBe(1);
        $history = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $retry = app(TenantProvisioner::class)->provision($label);
        expect($retry->created)->toBeFalse();
        expect($retry->tenantId)->toBe($tenant->id);
        expect(Probe::snapshot())->toBe($after);
        expect($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))->toBe($history);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $pdo = null;
        try {
            foreach ($children as $child) {
                if ($child->isRunning()) {
                    $child->stop(2);
                }
            }
        } finally {
            try {
                if ($acquired && ! $released) {
                    $lock->prepare('SELECT pg_advisory_unlock(73401, hashtext(?))')->execute([$label]);
                }
            } finally {
                $lock = null;
                try {
                    $this->tenantFixtures->cleanup();
                } finally {
                    if (is_file($path)) {
                        unlink($path);
                    }
                }
            }
        }
    }
    expect(Probe::snapshot())->toBe($before);
});
