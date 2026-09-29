<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;

abstract class TestCase extends BaseTestCase
{
    protected TenantFixtures $tenantFixtures;

    protected function setUp(): void
    {
        require __DIR__.'/bootstrap.php';
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('central', DB::getDefaultConnection());
        $this->assertSame('postgres-test', config('database.connections.central.host'));
        $this->assertSame('crownfalcon_test', config('database.connections.central.database'));
        $this->assertEmpty(config('database.connections.central.url'));
        $this->assertSame('postgres-test', config('database.connections.provisioning.host'));
        foreach (['default', 'cache', 'sessions', 'queue'] as $connection) {
            $this->assertSame('redis-test', config("database.redis.{$connection}.host"));
        }
        $this->tenantFixtures = new TenantFixtures;
        $this->withoutVite();
        $this->assertSame(0, Artisan::call('migrate', [
            '--database' => 'central',
            '--no-interaction' => true,
        ]), Artisan::output());
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->tenantFixtures)) {
                $this->tenantFixtures->cleanup();
            }
        } finally {
            parent::tearDown();
        }
    }
}
