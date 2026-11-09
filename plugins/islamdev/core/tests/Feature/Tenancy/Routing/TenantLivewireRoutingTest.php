<?php

use IslamDev\Core\Tests\Helpers\RequestProbe as Probe;
use Livewire\Livewire;

function tenantLivewireSnapshot(string $html): string
{
    expect(preg_match('/wire:snapshot="([^"]+)"/', $html, $matches))->toBe(1);

    return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function tenantLivewirePayload(string $snapshot): array
{
    return ['components' => [[
        'snapshot' => $snapshot,
        'updates' => [],
        'calls' => [['path' => '', 'method' => 'increment', 'params' => []]],
    ]]];
}

it('executes Livewire actions in A B and platform contexts and restores central state', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();

    foreach ([$a, $b, null] as $tenant) {
        $initial = $this->getJson(Probe::url('/test/livewire', $tenant))->assertOk();
        $snapshot = tenantLivewireSnapshot($initial->json('html'));
        $response = $this->postJson(
            Probe::url(Livewire::getUpdateUri(), $tenant),
            tenantLivewirePayload($snapshot),
            ['X-Livewire' => 'true'],
        )->assertOk();
        $updated = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);

        expect($updated['data']['tenantId'])->toBe($tenant?->id ?? 'central');
        expect($updated['data']['databaseName'])->toBe($tenant?->tenancy_db_name ?? config('database.connections.central.database'));
        expect($updated['data']['count'])->toBe(1);
        Probe::assertCentral();
    }
});

it('rejects snapshots replayed between tenants or between platform and tenant', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();

    foreach ([[$a, $b], [$a, null], [null, $a]] as [$source, $target]) {
        $initial = $this->getJson(Probe::url('/test/livewire', $source))->assertOk();
        $snapshot = tenantLivewireSnapshot($initial->json('html'));

        $this->postJson(
            Probe::url(Livewire::getUpdateUri(), $target),
            tenantLivewirePayload($snapshot),
            ['X-Livewire' => 'true'],
        )->assertForbidden();
        Probe::assertCentral();
    }
});

it('keeps Livewire unavailable for unknown tenants and invalid hosts', function (): void {
    foreach (['unknown-'.bin2hex(random_bytes(6)).'.', 'a.b.', '-invalid.'] as $prefix) {
        $url = 'http://'.$prefix.config('domains.platform').Livewire::getUpdateUri();

        $this->postJson($url, ['components' => []], ['X-Livewire' => 'true'])->assertNotFound();
        Probe::assertCentral();
    }
});
