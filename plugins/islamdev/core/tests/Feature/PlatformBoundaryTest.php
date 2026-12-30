<?php

declare(strict_types=1);

use Composer\InstalledVersions;

test('the platform has no registered admin routes', function (): void {
    foreach ($this->app['router']->getRoutes() as $route) {
        expect($route->uri())->not->toMatch('#^admin(?:/|$)#');
    }

    $this->assertNoDatabaseConnections();
});

test('platform boot has no obsolete packages or open database connections', function (): void {
    foreach (['stancl/tenancy', 'spatie/laravel-permission', 'nwidart/laravel-modules'] as $package) {
        expect(InstalledVersions::isInstalled($package))->toBeFalse();
    }

    $this->assertNoDatabaseConnections();
});

test('login and Livewire submissions are blocked before authentication', function (): void {
    $this->post('/admin/login')->assertForbidden();
    $this->postJson(route('default-livewire.update'), [], ['X-Livewire' => 'true'])->assertForbidden();
    $this->assertGuest('web');
    $this->assertNoDatabaseConnections();
});

test('admin paths are closed before session or database access', function (string $path): void {
    $this->get($path)->assertForbidden();
    $this->assertNoDatabaseConnections();
})->with(['/admin', '/admin/users', '/admin/login']);

test('foreign hosts are denied before panel or database access', function (string $path): void {
    $this->get('http://other.invalid'.$path)->assertNotFound()->assertContent('Not Found');
    $this->assertNoDatabaseConnections();
})->with(['/', '/admin/login', '/admin', '/workspace']);
