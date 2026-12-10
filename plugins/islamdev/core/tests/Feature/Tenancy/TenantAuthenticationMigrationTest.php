<?php

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe;
use IslamDev\Core\Tests\Helpers\TenantFixtures;

function step48Provision(TenantFixtures $fixtures, string $server): Tenant
{
    $result = app(TenantProvisioner::class)->provision(ProvisioningProbe::label(), $server);
    $tenant = Tenant::query()->findOrFail($result->tenantId);
    $fixtures->remember($tenant);

    expect($result->created)->toBeTrue();
    expect($tenant->serverId())->toBe($server);

    return $tenant;
}

function step48Within(Tenant $tenant, Closure $callback): mixed
{
    tenancy()->initialize($tenant);

    try {
        return $callback();
    } finally {
        tenancy()->end();
    }
}

it('provisions independent user schemas and stores matching identities with distinct preferences', function (): void {
    $primary = step48Provision($this->tenantFixtures, 'primary');
    $secondary = step48Provision($this->tenantFixtures, 'secondary');
    $originalLocales = config('app.supported_locales');
    $central = DB::connection('central');
    $central->beginTransaction();

    try {
        config(['app.supported_locales' => [
            ...$originalLocales,
            'pt_BR' => ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false],
        ]]);
        $centralUser = User::factory()->create(['name' => 'Central account']);
        $id = $centralUser->getKey();
        $email = $centralUser->email;

        expect($centralUser->fresh()->language)->toBeNull();
        $centralUser->language = 'en';
        $centralUser->save();

        foreach ([
            [$primary, 'Primary account', 'ar', 'postgres'],
            [$secondary, 'Secondary account', 'pt_BR', 'postgres-secondary'],
        ] as [$tenant, $name, $language, $host]) {
            step48Within($tenant, function () use ($tenant, $name, $language, $host, $id, $email): void {
                expect(DB::connection('tenant')->getConfig('host'))->toBe($host);
                expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe($tenant->tenancy_db_name);
                expect(Schema::getTableListing('public', false))->toBe(['migrations', 'model_has_permissions', 'model_has_roles', 'permissions', 'role_has_permissions', 'roles', 'users']);
                expect(DB::table('migrations')->orderBy('id')->pluck('migration')->all())->toBe([
                    '2026_12_01_000001_create_tenant_users_table',
                    '2026_12_01_000002_add_language_to_tenant_users_table',
                    '2026_12_10_000001_create_tenant_permission_tables',
                ]);

                $user = User::factory()->create(['id' => $id, 'email' => $email, 'name' => $name]);
                expect($user::class)->toBe(User::class);
                expect($user->getConnectionName())->toBe('tenant');
                expect($user->fresh()->language)->toBeNull();

                $user->language = $language;
                $user->save();
            });
        }

        foreach ([[$primary, 'Primary account', 'ar'], [$secondary, 'Secondary account', 'pt_BR']] as [$tenant, $name, $language]) {
            step48Within($tenant, function () use ($id, $email, $name, $language): void {
                $user = User::query()->findOrFail($id);
                expect($user->only(['email', 'name', 'language']))->toBe([
                    'email' => $email,
                    'name' => $name,
                    'language' => $language,
                ]);
            });
        }

        step48Within($secondary, function () use ($id): void {
            $user = User::query()->findOrFail($id);

            expect(fn () => $user->language = 'not_enabled')->toThrow(ValidationException::class);
            expect($user->refresh()->language)->toBe('pt_BR');

            $user->language = null;
            $user->save();

            expect($user->fresh()->language)->toBeNull();
        });

        expect(DB::getDefaultConnection())->toBe('central');
        expect(User::query()->findOrFail($id)->only(['email', 'name', 'language']))->toBe([
            'email' => $email,
            'name' => 'Central account',
            'language' => 'en',
        ]);
        step48Within($primary, function () use ($id): void {
            expect(User::query()->findOrFail($id)->language)->toBe('ar');
        });
    } finally {
        try {
            $central->rollBack();
        } finally {
            config(['app.supported_locales' => $originalLocales]);
        }
    }
});

it('upgrades an existing assigned tenant repeatedly while preserving its data and pre-preference user', function (string $server): void {
    $tenant = step48Provision($this->tenantFixtures, $server);
    $options = [
        '--tenants' => [(string) $tenant->getTenantKey()],
        '--force' => true,
        '--no-interaction' => true,
    ];

    step48Within($tenant, function (): void {
        expect(User::query()->count())->toBe(0);
        Schema::create('step48_existing_data', function (Blueprint $table): void {
            $table->string('marker');
        });
        DB::table('step48_existing_data')->insert(['marker' => 'preserve-me']);
    });

    expect(Artisan::call('tenants:rollback', $options))->toBe(Command::SUCCESS);
    step48Within($tenant, function (): void {
        expect(Schema::getTableListing('public', false))->toBe(['migrations', 'step48_existing_data']);
        expect(DB::table('migrations')->count())->toBe(0);
    });

    expect(Artisan::call('tenants:migrate', $options))->toBe(Command::SUCCESS);
    step48Within($tenant, function (): void {
        expect(Schema::hasColumn('users', 'language'))->toBeTrue();
        expect(DB::table('step48_existing_data')->value('marker'))->toBe('preserve-me');
    });

    expect(Artisan::call('tenants:rollback', [...$options, '--step' => 2]))->toBe(Command::SUCCESS);
    $historical = step48Within($tenant, function (): array {
        expect(Schema::hasColumn('users', 'language'))->toBeFalse();

        $user = User::factory()->create();

        return $user->fresh()->getAttributes();
    });

    expect(Artisan::call('tenants:migrate', $options))->toBe(Command::SUCCESS);
    $history = step48Within($tenant, function () use ($historical): array {
        expect(Schema::getTableListing('public', false))->toBe(['migrations', 'model_has_permissions', 'model_has_roles', 'permissions', 'role_has_permissions', 'roles', 'step48_existing_data', 'users']);
        expect(DB::table('step48_existing_data')->value('marker'))->toBe('preserve-me');
        $user = User::query()->findOrFail($historical['id']);
        expect($user->getAttributes())->toBe([...$historical, 'language' => null]);

        $history = DB::table('migrations')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        expect(array_column($history, 'migration'))->toBe([
            '2026_12_01_000001_create_tenant_users_table',
            '2026_12_01_000002_add_language_to_tenant_users_table',
            '2026_12_10_000001_create_tenant_permission_tables',
        ]);

        return $history;
    });

    expect(Artisan::call('tenants:migrate', $options))->toBe(Command::SUCCESS);
    step48Within($tenant, function () use ($historical, $history): void {
        expect(DB::table('migrations')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all())->toBe($history);
        expect(DB::table('step48_existing_data')->value('marker'))->toBe('preserve-me');
        expect(User::query()->findOrFail($historical['id'])->getAttributes())->toBe([...$historical, 'language' => null]);
    });
    expect(tenancy()->initialized)->toBeFalse();
    expect(DB::getDefaultConnection())->toBe('central');
})->with(['primary', 'secondary']);
