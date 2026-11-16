<?php

declare(strict_types=1);

use App\Jobs\LocalQueueProbe;
use Tests\Support\QueueProbeJob;

require dirname(__DIR__, 5).'/vendor/autoload.php';

if (class_exists(LocalQueueProbe::class, false) || class_exists(QueueProbeJob::class, false)) {
    throw new RuntimeException('Capture requires a fresh process with no loaded compatibility classes.');
}
$directory = dirname(__DIR__).'/Fixtures/Queues/BeforeCore';
require $directory.'/LocalQueueProbe.php';
require $directory.'/QueueProbeJob.php';
$tenant = '11111111-1111-4111-8111-111111111111';
$jobs = [
    'local' => new LocalQueueProbe('0123456789ab', 1, 'legacy-value', $tenant),
    'test' => new QueueProbeJob('step11_0123456789ab', 1, $tenant),
];
$archive = ['source_revision' => '30b82110d11b4b39142716e5828bd55a7e85f713'];
foreach ($jobs as $kind => $job) {
    $file = $kind === 'local' ? 'LocalQueueProbe.php' : 'QueueProbeJob.php';
    $job->onConnection('tenant')->onQueue('legacy-fixture');
    $archive[$kind] = [
        'class' => $job::class,
        'source_sha256' => hash_file('sha256', $directory.'/'.$file),
        'command' => serialize($job),
    ];
}
echo json_encode($archive, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
