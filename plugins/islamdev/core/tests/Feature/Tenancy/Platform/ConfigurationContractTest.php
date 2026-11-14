<?php

it('uses the required infrastructure backends from the inherited configuration', function () {
    expect(config('cache.default'))->toBe('redis');
    expect(config('cache.stores.redis.connection'))->toBe('cache');
    expect(config('cache.stores.redis.lock_connection'))->toBe('cache');
    expect(config('session.driver'))->toBe('redis');
    expect(config('session.connection'))->toBe('sessions');
    expect(config('session.store'))->toBe('sessions');
    expect(config('session.domain'))->toBeNull();
    expect(config('queue.default'))->toBe('central');
    expect(config('queue.connections.central.driver'))->toBe('redis');
    expect(config('queue.connections.central.central'))->toBeTrue();
    expect(config('queue.connections.tenant.driver'))->toBe('redis');
    expect(config('queue.connections.central.connection'))->toBe('queue');
    expect(config('queue.connections.tenant.connection'))->toBe('queue');
    expect(config('tenancy.redis.prefixed_connections'))->not->toContain('queue');
    expect(config('database.redis.options.persistent'))->toBeFalse();
});
