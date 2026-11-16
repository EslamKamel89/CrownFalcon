<?php

use Illuminate\Support\Facades\Artisan;
use IslamDev\Core\Tenancy\Services\TenantProvisioner;
use IslamDev\Core\Tenancy\Services\TenantProvisioningFailed;
use IslamDev\Core\Tenancy\Services\TenantProvisioningResult;
use IslamDev\Core\Tests\Helpers\ProvisioningProbe as Probe;
use Mockery\MockInterface;

it('delegates the exact subdomain once and displays the service success result', function (string $environment, bool $created, string $message) {
    $label = 'step26-command';
    $result = new TenantProvisioningResult(
        'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'cf_t_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
        $created,
    );
    $before = Probe::snapshot();
    $originalEnvironment = app('env');
    $this->mock(TenantProvisioner::class, function (MockInterface $mock) use ($label, $result): void {
        $mock->shouldReceive('provision')->once()->with($label)->andReturn($result);
    });

    try {
        app()->instance('env', $environment);

        $this->artisan('tenants:create-local', ['subdomain' => $label])
            ->expectsOutput($message)
            ->assertExitCode(0);
    } finally {
        app()->instance('env', $originalEnvironment);
    }
    expect(Probe::snapshot())->toBe($before);
})->with([
    'local created' => ['local', true, 'Created step26-command: cf_t_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa. Browser access remains disabled until Step 4.'],
    'testing created' => ['testing', true, 'Created step26-command: cf_t_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa. Browser access remains disabled until Step 4.'],
    'local existing' => ['local', false, 'Tenant step26-command already exists and is healthy; no data changed.'],
    'testing existing' => ['testing', false, 'Tenant step26-command already exists and is healthy; no data changed.'],
]);

it('passes unmodified invalid input to the service and displays its rejection', function () {
    $label = 'Acme';
    $message = 'Use a non-reserved subdomain label, 1–63 lowercase letters, digits, or internal hyphens.';
    $before = Probe::snapshot();
    $this->mock(TenantProvisioner::class, function (MockInterface $mock) use ($label, $message): void {
        $mock->shouldReceive('provision')->once()->with($label)
            ->andThrow(new TenantProvisioningFailed('input validation', $message));
    });

    $this->artisan('tenants:create-local', ['subdomain' => $label])
        ->expectsOutput($message)
        ->assertExitCode(1);

    expect(Probe::snapshot())->toBe($before);
});

it('displays the service failure and cleanup warning with a failure exit code', function () {
    $label = 'step26-command';
    $message = 'Tenant creation failed during tenant migrations; existing tenants were not rebuilt.';
    $warning = 'Cleanup incomplete. Inspect database cf_t_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa and role cf_u_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa; do not retry by deleting unrelated resources.';
    $before = Probe::snapshot();
    $this->mock(TenantProvisioner::class, function (MockInterface $mock) use ($label, $message, $warning): void {
        $mock->shouldReceive('provision')->once()->with($label)
            ->andThrow(new TenantProvisioningFailed('tenant migrations', $message, $warning));
    });

    $this->artisan('tenants:create-local', ['subdomain' => $label])
        ->expectsOutput($message)
        ->expectsOutput($warning)
        ->assertExitCode(1);

    expect(Probe::snapshot())->toBe($before);
});

it('rejects unsupported environments before calling the service', function (string $environment) {
    $before = Probe::snapshot();
    $originalEnvironment = app('env');
    $this->mock(TenantProvisioner::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('provision');
    });

    try {
        app()->instance('env', $environment);

        expect(Artisan::call('tenants:create-local', ['subdomain' => 'step26-command']))->toBe(1);
        expect(Artisan::output())->toContain('Tenant creation is allowed only in local/testing environments.');
    } finally {
        app()->instance('env', $originalEnvironment);
    }
    expect(Probe::snapshot())->toBe($before);
})->with(['production', 'staging']);
