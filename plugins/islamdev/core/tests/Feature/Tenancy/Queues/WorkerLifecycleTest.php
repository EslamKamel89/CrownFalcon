<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use IslamDev\Core\Tests\Helpers\QueueProbe;

it('processes pending platform and tenant jobs after Compose workers restart', function () {
    $enabled = '/work/step11-workers-enabled';
    $paused = static fn (): bool => is_file('/work/worker-central-paused')
        && is_file('/work/worker-tenant-paused');
    QueueProbe::waitUntil($paused, 'Compose workers did not reach their test startup gate.');
    $tenant = $this->tenantFixtures->create();
    $probe = new QueueProbe([$tenant], defaultQueues: true);
    try {
        foreach (['central', 'tenant'] as $connection) {
            expect(config('queue.connections.'.$connection.'.retry_after'))->toBeGreaterThan(60);
            $probe->dispatch($tenant, $connection, 1);
            expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(1);
        }
        touch($enabled);
        QueueProbe::waitUntil(fn (): bool => count($probe->rows()) === 1 && count($probe->rows($tenant)) === 1, 'Compose workers did not process initial jobs.');
        $centralWorker = $probe->rows()[0]['worker'];
        $tenantWorker = $probe->rows($tenant)[0]['worker'];
        unlink($enabled);
        expect(Artisan::call('queue:restart'))->toBe(0);
        QueueProbe::waitUntil($paused, 'Compose did not restart both workers after queue:restart.');
        $probe->dispatch($tenant, 'central', 2);
        $probe->dispatch($tenant, 'tenant', 2);
        foreach (['central', 'tenant'] as $connection) {
            expect(Queue::connection($connection)->size($probe->queues[$connection]))->toBe(1);
        }
        touch($enabled);
        QueueProbe::waitUntil(fn (): bool => count($probe->rows()) === 2 && count($probe->rows($tenant)) === 2, 'Restarted workers did not process pending jobs.');
        expect($probe->rows()[1]['worker'])->not->toBe($centralWorker);
        expect($probe->rows($tenant)[1]['worker'])->not->toBe($tenantWorker);
        foreach (['central', 'tenant'] as $connection) {
            QueueProbe::waitUntil(fn (): bool => Queue::connection($connection)->size($probe->queues[$connection]) === 0, 'Worker did not acknowledge its jobs.');
        }
        expect($probe->failed())->toHaveCount(0);
    } finally {
        if (is_file($enabled)) {
            unlink($enabled);
        }
        // A distinct token also makes immediate repeated restarts reliable.
        Cache::forever('illuminate:queue:restart', 'test-stop-'.bin2hex(random_bytes(12)));
        QueueProbe::waitUntil($paused, 'Workers did not stop before fixture cleanup.');
        $probe->cleanup();
    }
});
