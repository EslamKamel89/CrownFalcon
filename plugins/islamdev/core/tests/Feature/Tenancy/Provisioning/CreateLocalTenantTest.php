<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Stancl\Tenancy\Database\Models\Domain;

it('creates a registered restricted tenant and applies only tenant migrations', function () {
    $path = Probe::migration();
    $label = Probe::label();
    try {
        $tenant = $this->tenantFixtures->create($label);
        $pdo = Probe::connect($tenant);
        expect(Domain::query()->where('domain', $label)->value('tenant_id'))->toBe($tenant->id);
        expect($tenant->id)->toBeUuid();
        expect($pdo->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
        expect($pdo->query('SELECT current_user')->fetchColumn())->toBe($tenant->tenancy_db_username);
        expect((float) $pdo->query("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector")->fetchColumn())->toBe(1.0);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        $query = $pdo->prepare('SELECT count(*) FROM migrations WHERE migration = ?');
        $query->execute([pathinfo($path, PATHINFO_FILENAME)]);
        expect((int) $query->fetchColumn())->toBe(1);
        $query = $pdo->prepare('SELECT to_regclass(?)');
        foreach (['users', 'roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions'] as $table) {
            $query->execute(['public.'.$table]);
            expect($query->fetchColumn())->toBe($table);
        }
        foreach ([
            'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches',
            'tenants', 'domains',
        ] as $table) {
            $query->execute(['public.'.$table]);
            expect($query->fetchColumn())->toBeNull();
        }
        expect(DB::connection('central')->selectOne("SELECT to_regclass('public.step8_probe') AS name")->name)->toBeNull();
        $flags = $pdo->query('SELECT CASE WHEN rolcanlogin AND NOT (rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls) THEN 1 ELSE 0 END FROM pg_roles WHERE rolname = current_user')->fetchColumn();
        expect((int) $flags)->toBe(1);
        $row = DB::connection('central')->table('tenants')->where('id', $tenant->id)->first();
        expect($row->tenancy_db_password)->toBe($tenant->tenancy_db_password);
        $visible = $tenant->fresh()->toArray();
        foreach (['tenancy_db_name', 'tenancy_db_username', 'tenancy_db_password', 'data'] as $hidden) {
            expect(array_key_exists($hidden, $visible))->toBeFalse();
        }
        expect($tenant->toJson())->not->toContain($tenant->tenancy_db_password);
        $before = Probe::snapshot();
        expect(Probe::attempt($label))->toBe(0);
        expect(Probe::snapshot())->toBe($before);
        expect($pdo->query('SELECT value FROM step8_probe WHERE id = 1')->fetchColumn())->toBe('preserve-me');
        Probe::assertCentralAndUnlocked($label);
    } finally {
        unlink($path);
    }
});

it('accepts valid label boundaries', function (string $label) {
    $tenant = $this->tenantFixtures->create($label);
    expect(Domain::query()->where('domain', $label)->value('tenant_id'))->toBe($tenant->id);
    Probe::assertCentralAndUnlocked($label);
})->with(['one letter' => 'a', 'one digit' => '7', 'internal hyphen' => 'a-7', 'maximum length' => str_repeat('a', 63)]);

it('rejects invalid or reserved labels without allocating resources', function (string $label) {
    $before = Probe::snapshot();
    expect(Probe::attempt($label))->toBe(1);
    expect(Artisan::output())->toContain('non-reserved subdomain label');
    expect(Probe::snapshot())->toBe($before);
})->with(['', 'Acme', '-acme', 'acme-', 'a.b', 'a_b', 'a b', 'é', str_repeat('a', 64), 'www', 'admin', 'api', 'mail', 'assets', 'vite']);

it('allows tenant creation in each supported environment', function (string $environment) {
    $original = app('env');
    try {
        app()->instance('env', $environment);
        $tenant = $this->tenantFixtures->create();
        expect(Probe::connect($tenant)->query('SELECT current_database()')->fetchColumn())->toBe($tenant->tenancy_db_name);
    } finally {
        app()->instance('env', $original);
    }
})->with(['local', 'testing']);

it('rejects production without changing resources', function () {
    $before = Probe::snapshot();
    $environment = app('env');
    try {
        app()->instance('env', 'production');
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('only in local/testing');
    } finally {
        app()->instance('env', $environment);
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects creation from an initialized tenant context without switching it', function () {
    $tenant = $this->tenantFixtures->create();
    $before = Probe::snapshot();
    try {
        tenancy()->initialize($tenant);
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('central context');
        expect(tenancy()->tenant->id)->toBe($tenant->id);
    } finally {
        tenancy()->end();
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects a noncentral default connection even without initialized tenancy', function () {
    $before = Probe::snapshot();
    try {
        DB::setDefaultConnection('pgsql');
        expect(Probe::attempt(Probe::label()))->toBe(1);
        expect(Artisan::output())->toContain('central context');
    } finally {
        DB::setDefaultConnection('central');
    }
    expect(Probe::snapshot())->toBe($before);
});

it('rejects invalid provisioning configuration before creating resources', function (string $key, mixed $value) {
    $before = Probe::snapshot();
    $original = config($key);
    $label = Probe::label();
    try {
        config([$key => $value]);
        expect(Probe::attempt($label))->toBe(1);
        expect(Artisan::output())->toContain('failed during configuration');
    } finally {
        config([$key => $original]);
    }
    expect(Probe::snapshot())->toBe($before);
    Probe::assertCentralAndUnlocked($label);
})->with([
    'missing administrator password' => ['tenant_servers.servers.primary.administrator.password', ''],
    'DB URL override' => ['database.connections.central.url', 'pgsql://unused.invalid/unused'],
]);

it('denies cross-tenant and platform connections using tenant credentials', function () {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    foreach ([[$a, $b->tenancy_db_name], [$b, $a->tenancy_db_name], [$a, config('database.connections.central.database')]] as [$tenant, $database]) {
        $message = '';
        try {
            Probe::connect($tenant, $database);
        } catch (PDOException $exception) {
            $message = $exception->getMessage();
        }
        expect($message)->toContain('permission denied for database');
    }
});
it('denies database and role creation using the tenant login', function (string $kind) {
    $tenant = $this->tenantFixtures->create();
    $pdo = Probe::connect($tenant);
    $name = 'step8_denied_'.bin2hex(random_bytes(6));
    $state = null;
    try {
        $pdo->exec('CREATE '.$kind.' "'.$name.'"');
    } catch (PDOException $exception) {
        $state = $exception->getCode();
    } finally {
        DB::connection('provisioning')->unprepared('DROP '.$kind.' IF EXISTS "'.$name.'"');
    }
    expect($state)->toBe('42501');
})->with(['DATABASE', 'ROLE']);
