<?php

use Livewire\Livewire;
use Tests\Support\RequestProbe as Probe;

it('serves the platform home and guest login only on the platform domain', function () {
    $this->get(Probe::url())->assertOk();
    $this->get(Probe::url('/admin/login'))->assertOk();
    $this->get(Probe::url('/up'))->assertOk();
    $this->get(Probe::url('/admin'))->assertRedirect();
    Probe::assertCentral();
});
it('serves dynamically registered tenant home pages with their own identities', function () {
    $a = $this->tenantFixtures->create();
    $this->get(Probe::url('/', $a))->assertOk()->assertSee($a->id);
    Probe::assertCentral();
    $b = $this->tenantFixtures->create();
    $this->get(Probe::url('/', $b))->assertOk()->assertSee($b->id)->assertDontSee($a->id);
    Probe::assertCentral();
});

it('returns 404 for an unregistered subdomain', function () {
    $host = 'unknown-' . bin2hex(random_bytes(6)) . '.' . config('domains.platform');
    $this->get('http://' . $host . '/')->assertNotFound();
    Probe::assertCentral();
});

it('rejects hosts outside the single-level platform boundary', function (string $prefix) {
    $host = $prefix . config('domains.platform');
    $this->get('http://' . $host . '/')->assertNotFound();
    Probe::assertCentral();
})->with(['nested' => 'a.b.', 'leading hyphen' => '-bad.', 'trailing hyphen' => 'bad-.', 'too long' => str_repeat('a', 64) . '.', 'unrelated' => 'unrelated-']);


it('blocks platform and package endpoints before tenant dispatch', function () {
    $tenant = $this->tenantFixtures->create();
    foreach ([['GET', '/admin'], ['GET', '/admin/login'], ['POST', '/admin/login'], ['GET', '/up'], ['POST', Livewire::getUpdateUri()]] as [$method, $path]) {
        $this->call($method, Probe::url($path, $tenant))->assertNotFound();
        Probe::assertCentral();
    }
});

it('rejects unknown tenant paths and unsupported home methods', function () {
    $tenant = $this->tenantFixtures->create();
    $this->get(Probe::url('/does-not-exist', $tenant))->assertNotFound();
    Probe::assertCentral();
    $this->post(Probe::url('/', $tenant))->assertMethodNotAllowed();
    Probe::assertCentral();
});
