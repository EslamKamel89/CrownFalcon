<?php

use Symfony\Component\Yaml\Yaml;

it('keeps the isolated testing stack aligned with development runtime settings', function () {
    $root = dirname(__DIR__, 4);
    $development = Yaml::parseFile($root.'/docker-compose.yaml')['services'];
    $testing = Yaml::parseFile($root.'/docker-compose.testing.yaml')['services'];
    $services = array_keys($testing);
    sort($services);
    expect($services)->toBe(['app', 'nginx', 'postgres', 'postgres-secondary', 'redis', 'tests', 'worker-central', 'worker-tenant']);
    foreach (['postgres', 'redis', 'nginx'] as $name) {
        expect($testing[$name]['image'])->toBe($development[$name]['image']);
    }
    foreach (['app', 'postgres', 'redis'] as $name) {
        expect($testing[$name]['healthcheck'])->toBe($development[$name]['healthcheck']);
    }
    expect($testing['app']['build'])->toBe($development['app']['build']);
    expect($testing['redis']['command'])->toBe($development['redis']['command']);
    foreach (['worker-central', 'worker-tenant'] as $name) {
        foreach (['command', 'user', 'init', 'restart', 'stop_grace_period', 'depends_on'] as $key) {
            expect($testing[$name][$key])->toBe($development[$name][$key]);
        }
        expect($testing[$name]['image'])->toBe($testing['app']['image']);
    }
    expect($testing['tests']['image'])->toBe($testing['app']['image']);
    foreach ($testing as $service) {
        expect($service['ports'] ?? [])->toBeEmpty();
        expect($service['container_name'] ?? null)->toBeNull();
    }
});
