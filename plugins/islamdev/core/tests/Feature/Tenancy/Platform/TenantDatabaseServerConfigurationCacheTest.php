<?php

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

it('keeps cached server settings across environment changes and rejects invalid resolution without fallback', function () {
    require base_path('tests/bootstrap.php');
    $workspace = '/work/step30-'.bin2hex(random_bytes(8));
    expect(mkdir($workspace, 0700))->toBeTrue();
    $cache = $workspace.'/config.php';
    $environment = [
        'APP_CONFIG_CACHE' => $cache,
        'TENANT_DB_DEFAULT_SERVER' => 'primary',
        'TENANT_DB_PRIMARY_ADMIN_DATABASE' => 'postgres',
        'TENANT_DB_PRIMARY_ADMIN_USERNAME' => 'step30-cached-admin',
        'TENANT_DB_PRIMARY_ADMIN_PASSWORD' => 'step30-cached-password',
    ];
    $changed = [
        'TENANT_DB_DEFAULT_SERVER' => 'removed-default',
        'TENANT_DB_PRIMARY_ADMIN_USERNAME' => 'step30-runtime-admin',
        'TENANT_DB_PRIMARY_ADMIN_PASSWORD' => 'step30-runtime-password',
    ];
    $database = config('database');
    $registry = config('tenant_servers');
    $connections = DB::getConnections();
    $run = static function (string $mode, array $overrides = []) use ($environment): array {
        $child = new Process([
            PHP_BINARY,
            base_path('plugins/islamdev/core/tests/Fixtures/Tenancy/resolve-server.php'),
            $mode,
        ], base_path(), array_replace($environment, $overrides));
        $child->setTimeout(60);
        try {
            expect($child->run())->toBe(0, $child->getOutput().$child->getErrorOutput());

            return json_decode(trim($child->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            if ($child->isRunning()) {
                $child->stop(2);
            }
        }
    };

    try {
        $expected = [
            'cached' => false,
            'id' => 'primary',
            'host' => 'postgres',
            'port' => 5432,
            'tenantCredentialKeysAbsent' => true,
            'cachedCredentials' => true,
            'runtimeCredentials' => false,
            'legacyCredentials' => false,
            'unchanged' => true,
        ];
        expect($run('resolve'))->toBe($expected);
        expect($run('build'))->toBe(['built' => true]);
        expect(is_file($cache))->toBeTrue();
        expect(is_file(base_path('bootstrap/cache/config.php')))->toBeFalse();

        $expected['cached'] = true;
        expect($run('resolve', $changed))->toBe($expected);
        expect($run('unknown', $changed))->toBe([
            'cached' => true,
            'error' => 'Tenant database server is not configured.',
            'previous' => false,
            'unchanged' => true,
        ]);
        expect($run('invalid', $changed))->toBe([
            'cached' => true,
            'error' => 'Invalid tenant database server configuration.',
            'previous' => false,
            'unchanged' => true,
        ]);

        expect(unlink($cache))->toBeTrue();
        expect($run('resolve', $changed))->toBe([
            'cached' => false,
            'error' => 'Invalid tenant database server configuration.',
            'previous' => false,
            'unchanged' => true,
        ]);
        $expected['cached'] = false;
        $expected['cachedCredentials'] = false;
        $expected['runtimeCredentials'] = true;
        expect($run('resolve', array_replace($changed, ['TENANT_DB_DEFAULT_SERVER' => 'primary'])))->toBe($expected);
        expect($run('resolve', ['TENANT_DB_PRIMARY_ADMIN_PASSWORD' => '']))->toBe([
            'cached' => false,
            'error' => 'Invalid tenant database server configuration.',
            'previous' => false,
            'unchanged' => true,
        ]);
        $expected['runtimeCredentials'] = false;
        $expected['legacyCredentials'] = true;
        expect($run('resolve', [
            'TENANT_DB_PRIMARY_ADMIN_USERNAME' => false,
            'TENANT_DB_PRIMARY_ADMIN_PASSWORD' => false,
        ]))->toBe($expected);
        expect(config('database'))->toBe($database);
        expect(config('tenant_servers'))->toBe($registry);
        expect(DB::getConnections())->toBe($connections);
        expect(is_file(base_path('bootstrap/cache/config.php')))->toBeFalse();
    } finally {
        if (is_file($cache)) {
            expect(unlink($cache))->toBeTrue();
        }
        expect(rmdir($workspace))->toBeTrue();
    }
    expect(is_dir($workspace))->toBeFalse();
});
