<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\CreatingDomain;
use Tests\Support\ProvisioningProbe as Probe;

it('refuses inconsistent credentials without rebuilding an existing tenant', function (string $column, string $badValue) {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $original = $tenant->getAttribute($column);
    $pdo = Probe::connect($tenant);
    $pdo->exec("CREATE TABLE step8_existing (value text); INSERT INTO step8_existing VALUES ('keep')");
    try {
        DB::connection('central')->table('tenants')->where('id', $tenant->id)->update([$column => $badValue]);
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('existing tenant health check');
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_existing')->fetchColumn())->toBe('keep');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        DB::connection('central')->table('tenants')->where('id', $tenant->id)->update([$column => $original]);
    }
    expect(Probe::attempt($label))->toBe(0);
})->with([
    'missing password' => ['tenancy_db_password', ''],
    'incorrect password' => ['tenancy_db_password', 'incorrect-password'],
    'database mismatch' => ['tenancy_db_name', 'wrong_database'],
    'username mismatch' => ['tenancy_db_username', 'wrong_role'],
]);

it('refuses unsafe role privileges without silently repairing them', function (string $flag, string $column) {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $role = $tenant->tenancy_db_username;
    $admin = DB::connection('provisioning');
    $admin->unprepared('ALTER ROLE "' . $role . '" ' . $flag);
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        expect((int) $admin->selectOne('SELECT CASE WHEN ' . $column . ' THEN 1 ELSE 0 END AS flag FROM pg_roles WHERE rolname = ?', [$role])->flag)->toBe(1);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('ALTER ROLE "' . $role . '" NO' . $flag);
    }
    expect(Probe::attempt($label))->toBe(0);
})->with([
    'superuser' => ['SUPERUSER', 'rolsuper'],
    'create database' => ['CREATEDB', 'rolcreatedb'],
    'create role' => ['CREATEROLE', 'rolcreaterole'],
    'replication' => ['REPLICATION', 'rolreplication'],
    'bypass RLS' => ['BYPASSRLS', 'rolbypassrls'],
]);

it('refuses public database access without changing existing grants', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $database = $tenant->tenancy_db_name;
    $admin = DB::connection('provisioning');
    $admin->unprepared('GRANT CONNECT ON DATABASE "' . $database . '" TO PUBLIC');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        $grant = $admin->selectOne("SELECT count(*) AS total FROM pg_database d, LATERAL aclexplode(d.datacl) a WHERE d.datname = ? AND a.grantee = 0 AND a.privilege_type = 'CONNECT'", [$database]);
        expect((int) $grant->total)->toBe(1);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('REVOKE ALL ON DATABASE "' . $database . '" FROM PUBLIC');
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses inherited role membership without deleting it', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $other = $this->tenantFixtures->create();
    $role = $tenant->tenancy_db_username;
    $parent = $other->tenancy_db_username;
    $admin = DB::connection('provisioning');
    $admin->unprepared('GRANT "' . $parent . '" TO "' . $role . '"');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        $members = $admin->selectOne('SELECT count(*) AS total FROM pg_auth_members WHERE member = (SELECT oid FROM pg_roles WHERE rolname = ?) AND roleid = (SELECT oid FROM pg_roles WHERE rolname = ?)', [$role, $parent]);
        expect((int) $members->total)->toBe(1);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('REVOKE "' . $parent . '" FROM "' . $role . '"');
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses incorrect database ownership without rebuilding the database', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $admin = DB::connection('provisioning');
    $admin->unprepared('ALTER DATABASE "' . $tenant->tenancy_db_name . '" OWNER TO postgres');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        $owner = $admin->selectOne('SELECT pg_get_userbyid(datdba) AS name FROM pg_database WHERE datname = ?', [$tenant->tenancy_db_name]);
        expect($owner->name)->toBe('postgres');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->unprepared('ALTER DATABASE "' . $tenant->tenancy_db_name . '" OWNER TO "' . $tenant->tenancy_db_username . '"');
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses an existing tenant without vector rather than repairing it', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $c = config('database.connections.provisioning');
    $admin = new PDO("pgsql:host={$c['host']};port={$c['port']};dbname={$tenant->tenancy_db_name};sslmode={$c['sslmode']}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $admin->exec('DROP EXTENSION vector');
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Probe::snapshot())->toBe($before);
        expect((int) $admin->query("SELECT count(*) FROM pg_extension WHERE extname = 'vector'")->fetchColumn())->toBe(0);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $admin->exec('CREATE EXTENSION vector');
        $admin = null;
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('refuses a missing existing database without recreating it', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    DB::connection('provisioning')->unprepared('DROP DATABASE "' . $tenant->tenancy_db_name . '"');
    $before = Probe::snapshot();
    expect(Probe::attempt($label))->toBe(1);
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
});

it('refuses pending migrations on an existing tenant without applying them', function () {
    $label = Probe::label();
    $tenant = $this->tenantFixtures->create($label);
    $path = Probe::migration();
    try {
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('existing tenant health check');
        expect(Probe::snapshot())->toBe($before);
        expect(Probe::connect($tenant)->query("SELECT to_regclass('public.step8_probe')")->fetchColumn())->toBeNull();
        Probe::assertCentralAndUnlocked($label);
    } finally {
        unlink($path);
    }
    expect(Probe::attempt($label))->toBe(0);
});

it('preserves a preexisting conflicting resource and removes only its new resources', function (string $kind) {
    $candidate = Probe::reserve($this->tenantFixtures);
    $name = $kind === 'ROLE' ? $candidate->tenancy_db_username : $candidate->tenancy_db_name;
    DB::connection('provisioning')->unprepared('CREATE ' . $kind . ' "' . $name . '"');
    $before = Probe::snapshot();
    $label = Probe::label();
    expect(Probe::attempt($label, $candidate))->toBe(1);
    expect(Artisan::output())->toContain($kind === 'ROLE' ? 'role creation' : 'database creation');
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with(['ROLE', 'DATABASE']);

it('cleans new resources if vector setup fails after its SQL executes', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $before = Probe::snapshot();
    $label = Probe::label();
    $entered = false;
    $fail = true;
    DB::listen(function (\Illuminate\Database\Events\QueryExecuted $event) use (&$entered, &$fail): void {
        if ($fail && $event->connectionName === 'provisioning_tenant' && str_contains($event->sql, 'CREATE EXTENSION')) {
            $entered = true;
            throw new RuntimeException('Intentional vector setup failure');
        }
    });
    try {
        expect(Probe::attempt($label, $candidate))->toBe(1);
        expect($entered)->toBeTrue();
        expect(Artisan::output())->toContain('vector setup');
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $fail = false;
    }
    $this->tenantFixtures->create($label);
});

it('rolls back resources after a real tenant migration throws', function () {
    $survivor = $this->tenantFixtures->create();
    $pdo = Probe::connect($survivor);
    $pdo->exec("CREATE TABLE step8_survivor (value text); INSERT INTO step8_survivor VALUES ('keep')");
    $candidate = Probe::reserve($this->tenantFixtures);
    $before = Probe::snapshot();
    $label = Probe::label();
    $path = Probe::migration();
    try {
        config(['step8.fail_migration' => true, 'step8.migration_entered' => false]);
        expect(Probe::attempt($label, $candidate))->toBe(1);
        expect(config('step8.migration_entered'))->toBeTrue();
        expect(Artisan::output())->toContain('tenant migrations');
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_survivor')->fetchColumn())->toBe('keep');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        config(['step8.fail_migration' => false]);
        unlink($path);
    }
    $this->tenantFixtures->create($label);
    Probe::assertCentralAndUnlocked($label);
});

it('rolls back the tenant registry and database when domain registration fails', function () {
    $candidate = Probe::reserve($this->tenantFixtures);
    $before = Probe::snapshot();
    $label = Probe::label();
    $entered = false;
    $fail = true;
    Event::listen(CreatingDomain::class, function () use (&$entered, &$fail): void {
        if ($fail) {
            $entered = true;
            throw new RuntimeException('Intentional domain registration failure');
        }
    });
    try {
        expect(Probe::attempt($label, $candidate))->toBe(1);
        expect($entered)->toBeTrue();
        expect(Artisan::output())->toContain('registry write');
        expect(Probe::snapshot())->toBe($before);
        Probe::assertCentralAndUnlocked($label);
    } finally {
        $fail = false;
    }
    $this->tenantFixtures->create($label);
});
