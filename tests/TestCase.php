<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Check for connections left open after boot or an HTTP request.
     *
     * @return void Fails the test if a database connection exists.
     */
    protected function assertNoDatabaseConnections(): void
    {
        $this->assertSame([], $this->app['db']->getConnections());
    }
}
