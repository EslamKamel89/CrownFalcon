<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Tests\TestCase;

uses(TestCase::class);

test('platform boot has no obsolete packages or open database connections', function (): void {
    foreach (['stancl/tenancy', 'spatie/laravel-permission', 'nwidart/laravel-modules'] as $package) {
        expect(InstalledVersions::isInstalled($package))->toBeFalse();
    }

    expect($this->app['db']->getConnections())->toBe([]);
});

test('only the platform renders the login form and no credentials are processed', function (): void {
    $page = $this->get('/admin/login')->assertOk()->assertSee('wire:model="data.password"', false);
    $snapshot = $page->getContent();
    expect(preg_match('/wire:snapshot="([^"]+)"/', $snapshot, $matches))->toBe(1);
    $this->post('/admin/login')->assertForbidden();
    $this->postJson(route('default-livewire.update'), [
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES),
            'updates' => ['data.email' => 'guest@example.test', 'data.password' => 'unused'],
            'calls' => [['method' => 'authenticate', 'params' => [], 'path' => '']],
        ]],
    ], ['X-Livewire' => 'true'])->assertForbidden();
    $this->assertGuest('web');
    expect($this->app['db']->getConnections())->toBe([]);
});

test('protected panel routes are closed before session or database access', function (string $path): void {
    $this->get($path)->assertForbidden();
    expect($this->app['db']->getConnections())->toBe([]);
})->with(['/admin', '/admin/users', '/filament/exports/1/download']);

test('foreign hosts are denied before panel or database access', function (string $path): void {
    $this->get('http://other.invalid'.$path)->assertNotFound()->assertContent('Not Found');
    expect($this->app['db']->getConnections())->toBe([]);
})->with(['/', '/admin/login', '/admin', '/workspace']);
