<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tenancy\Services\TenantProvisioningResult;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Ramsey\Uuid\Uuid;

it('provisions a restricted healthy tenant directly in each application environment', function (string $environment) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $label = Probe::label();
    $path = Probe::migration();
    $originalEnvironment = app('env');
    $pdo = null;

    try {
        Str::createUuidsUsing(fn () => Uuid::fromString($candidate->id));
        app()->instance('env', $environment);

        $result = app(TenantProvisioner::class)->provision($label);

        expect($result)->toBeInstanceOf(TenantProvisioningResult::class);
        expect(get_object_vars($result))->toBe([
            'tenantId' => $candidate->id,
            'database' => $candidate->tenancy_db_name,
            'created' => true,
        ]);
        $tenant = Tenant::query()->findOrFail($result->tenantId);
        $this->assertDatabaseHas('domains', [
            'domain' => $label,
            'tenant_id' => $result->tenantId,
        ], 'central');
        $pdo = Probe::connect($tenant);
        $row = $pdo->query('SELECT current_user, current_database()')->fetch(PDO::FETCH_ASSOC);
        expect($row)->toBe([
            'current_user' => $candidate->tenancy_db_username,
            'current_database' => $candidate->tenancy_db_name,
        ]);
        expect((float) $pdo->query("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector")->fetchColumn())->toBe(1.0);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $query = $pdo->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
        $query->execute([pathinfo($path, PATHINFO_FILENAME)]);
        expect((int) $query->fetchColumn())->toBe(1);
        expect(DB::connection('central')->selectOne("SELECT to_regclass('public.step8_probe') AS name")->name)->toBeNull();

        $permissions = DB::connection('provisioning')->selectOne(<<<'SQL'
            SELECT r.rolname AS owner,
                   CASE WHEN r.rolcanlogin AND NOT (
                       r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls
                   ) THEN 1 ELSE 0 END AS restricted,
                   (SELECT count(*) FROM pg_auth_members m WHERE m.member = r.oid) AS memberships,
                   (SELECT count(*) FROM aclexplode(coalesce(d.datacl, acldefault('d', d.datdba))) a WHERE a.grantee = 0) AS public_grants
            FROM pg_database d JOIN pg_roles r ON r.oid = d.datdba
            WHERE d.datname = ?
            SQL, [$result->database]);
        expect($permissions->owner)->toBe($candidate->tenancy_db_username);
        expect((int) $permissions->restricted)->toBe(1);
        expect((int) $permissions->memberships)->toBe(0);
        expect((int) $permissions->public_grants)->toBe(0);
        expect(getenv('APP_ENV'))->toBe('testing');
        expect(config('database.connections.central.database'))->toBe('crownfalcon_test');
        expect(config('database.connections.provisioning.host'))->toBe('postgres');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $pdo = null;
        app()->instance('env', $originalEnvironment);
        Str::createUuidsNormally();
        if (is_file($path)) {
            unlink($path);
        }
    }
})->with(['local', 'testing', 'production']);

it('returns the same healthy tenant without changing existing resources', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $pdo = Probe::connect($tenant);
    $pdo->exec("CREATE TABLE step26_existing (marker text NOT NULL); INSERT INTO step26_existing VALUES ('preserve-me')");
    $before = Probe::snapshot();
    $history = $pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);

    $result = app(TenantProvisioner::class)->provision($label);

    expect(get_object_vars($result))->toBe([
        'tenantId' => $tenant->id,
        'database' => $tenant->tenancy_db_name,
        'created' => false,
    ]);
    expect(Probe::snapshot())->toBe($before);
    expect($pdo->query('SELECT marker FROM step26_existing')->fetchColumn())->toBe('preserve-me');
    expect($pdo->query('SELECT * FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))->toBe($history);
    Probe::assertCentralAndUnlocked($label);
    $pdo = null;
});

it('rejects invalid input directly without allocating resources', function (string $label) {
    $before = Probe::snapshot();
    $failure = null;

    try {
        app(TenantProvisioner::class)->provision($label);
    } catch (TenantProvisioningFailed $exception) {
        $failure = $exception;
    }

    expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
    expect($failure?->phase)->toBe('input validation');
    expect($failure?->getMessage())->toBe('Use a non-reserved subdomain label, 1–63 lowercase letters, digits, or internal hyphens.');
    expect($failure?->cleanupWarning)->toBeNull();
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'empty' => '',
    'uppercase' => 'Acme',
    'leading hyphen' => '-acme',
    'trailing hyphen' => 'acme-',
    'multiple labels' => 'acme.test',
    'underscore' => 'acme_test',
    'space' => 'acme test',
    'non-ASCII' => 'é',
    'too long' => str_repeat('a', 64),
    'reserved www' => 'www',
    'reserved admin' => 'admin',
    'reserved api' => 'api',
    'reserved mail' => 'mail',
    'reserved assets' => 'assets',
    'reserved vite' => 'vite',
]);

it('rejects initialized tenant entry without changing the callers tenant connection', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    $failure = null;

    try {
        tenancy()->initialize($tenant);
        $pdo = DB::connection('tenant')->getPdo();
        $connection = DB::getDefaultConnection();

        try {
            app(TenantProvisioner::class)->provision(Probe::label());
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }

        expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
        expect($failure?->phase)->toBe('central context');
        expect(tenancy()->initialized)->toBeTrue();
        expect(tenancy()->tenant->id)->toBe($tenant->id);
        expect(DB::getDefaultConnection())->toBe($connection);
        expect(DB::connection('tenant')->getPdo())->toBe($pdo);
        expect($pdo->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
    } finally {
        tenancy()->end();
        DB::purge('tenant');
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects a noncentral default connection without replacing it', function () {
    $before = Probe::snapshot();
    $failure = null;

    try {
        DB::setDefaultConnection('pgsql');

        try {
            app(TenantProvisioner::class)->provision(Probe::label());
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }

        expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
        expect($failure?->phase)->toBe('central context');
        expect(DB::getDefaultConnection())->toBe('pgsql');
        expect(tenancy()->initialized)->toBeFalse();
    } finally {
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('reports invalid configuration directly without exposing its underlying error', function (string $key, string $value) {
    $before = Probe::snapshot();
    $original = config($key);
    $label = Probe::label();
    $failure = null;

    try {
        config([$key => $value]);
        try {
            app(TenantProvisioner::class)->provision($label);
        } catch (TenantProvisioningFailed $exception) {
            $failure = $exception;
        }
    } finally {
        config([$key => $original]);
    }

    expect($failure)->toBeInstanceOf(TenantProvisioningFailed::class);
    expect($failure?->phase)->toBe('configuration');
    expect($failure?->getMessage())->toBe('Tenant creation failed during configuration; existing tenants were not rebuilt.');
    expect($failure?->getPrevious())->toBeNull();
    expect($failure?->cleanupWarning)->toBeNull();
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'missing administrator password' => ['tenant_servers.servers.primary.administrator.password', ''],
    'central URL override' => ['database.connections.central.url', 'pgsql://unused.invalid/unused'],
]);
