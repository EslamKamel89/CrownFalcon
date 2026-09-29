<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;

it('connects to the platform database as its restricted application role', function () {
    $identity = DB::selectOne('SELECT current_database() AS database, current_user AS username');
    expect($identity->database)->toBe('crownfalcon_test')
        ->and($identity->username)->toBe('crownfalcon_test_app');
});

it('applies platform migrations and preserves records when migrations run again', function () {
    foreach (['users', 'sessions', 'cache', 'jobs', 'failed_jobs', 'job_batches', 'tenants', 'domains', 'roles', 'permissions'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
    $user = User::factory()->create();
    try {
        expect(Artisan::call('migrate', ['--database' => 'central', '--no-interaction' => true]))->toBe(0);
        expect(User::find($user->id)?->email)->toBe($user->email);
    } finally {
        $user->delete();
    }
});

it('executes a vector query in the platform database', function () {
    $result = DB::selectOne("SELECT '[1,2,3]'::vector <-> '[1,2,4]'::vector AS distance");

    expect((float) $result->distance)->toBe(1.0);
});

it('denies database and role creation to the platform login', function (string $kind) {
    $name = 'test_denied_' . bin2hex(random_bytes(6));
    $pdo = DB::connection()->getPdo();
    $sqlState = null;
    try {
        $pdo->exec('CREATE ' . $kind . ' "' . $name . '"');
    } catch (PDOException $exception) {
        $sqlState = $exception->getCode();
    } finally {
        DB::connection('provisioning')->unprepared('DROP ' . $kind . ' IF EXISTS "' . $name . '"');
    }
    expect($sqlState)->toBe('42501');
})->with(['DATABASE', 'ROLE']);

it('connects to separate real Redis databases and removes its probe keys', function () {
    $key = 'step7:' . bin2hex(random_bytes(6));
    $connections = ['default', 'cache', 'sessions', 'queue'];
    try {
        foreach ($connections as $connection) {
            Redis::connection($connection)->set($key, $connection);
        }
        foreach ($connections as $connection) {
            expect(Redis::connection($connection)->get($key))->toBe($connection);
        }
    } finally {
        foreach ($connections as $connection) {
            Redis::connection($connection)->del($key);
        }
    }
    foreach ($connections as $connection) {
        expect(Redis::connection($connection)->exists($key))->toBe(0);
    }
});

it('cleans owned tenant resources after successful and exceptional fixture use', function (bool $fail) {
    $tenant = $this->tenantFixtures->create();
    $id = (string)$tenant->getTenantKey();
    $database = $tenant->tenancy_db_name;
    $role = $tenant->tenancy_db_username;
    $caught = false;
    try {
        tenancy()->initialize($tenant);
        expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($database);
        if ($fail) {
            throw new RuntimeException('Intentional fixture consumer failure');
        }
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Intentional fixture consumer failure') {
            throw $exception;
        }
        $caught = true;
    } finally {
        $this->tenantFixtures->cleanup();
    }
    expect($caught)->toBe($fail)
        ->and(tenancy()->initialized)->toBeFalse()
        ->and(DB::getDefaultConnection())->toBe('central');
    expect(DB::connection('central')->table('tenants')->where('id', $id)->exists())->toBeFalse();
    expect(DB::connection('central')->table('domains')->where('tenant_id', $id)->exists())->toBeFalse();
    expect(DB::connection('provisioning')->select('SELECT 1 FROM pg_database WHERE datname = ?', [$database]))->toBe([]);
    expect(DB::connection('provisioning')->select('SELECT 1 FROM pg_roles WHERE rolname = ?', [$role]))->toBe([]);
})->with([false, true]);
