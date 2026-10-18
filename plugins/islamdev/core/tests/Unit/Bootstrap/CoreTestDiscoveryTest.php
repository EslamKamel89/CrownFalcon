<?php

namespace IslamDev\Core\Tests\Unit\Bootstrap;

use DOMDocument;
use IslamDev\Core\Tests\TestCase as CoreTestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

it('discovers package and root tests once through the normal runner', function () {
    expect($this)->not->toBeInstanceOf(CoreTestCase::class);

    $root = dirname(__DIR__, 6);
    $listing = tempnam('/work', 'core-discovery-');

    if ($listing === false) {
        throw new RuntimeException('Could not create the private discovery listing.');
    }

    try {
        $process = new Process(
            [PHP_BINARY, $root.'/vendor/bin/pest', '--list-tests-xml', $listing],
            $root,
        );
        $process->setTimeout(30);
        $process->mustRun();

        $document = new DOMDocument;

        if (! $document->load($listing, LIBXML_NONET)) {
            throw new RuntimeException('The test discovery listing is not valid XML.');
        }

        $counts = [
            'loader' => 0,
            'application' => 0,
            'discovery' => 0,
            'root_feature' => 0,
        ];

        foreach ($document->getElementsByTagName('testClass') as $class) {
            $name = $class->getAttribute('name');
            $methodCount = $class->getElementsByTagName('testMethod')->length;

            if (str_ends_with($name, '\\CoreServiceProviderTest')) {
                $counts['loader'] += $methodCount;
            }

            if (str_ends_with($name, '\\CoreApplicationTest')) {
                $counts['application'] += $methodCount;
            }

            if (str_ends_with($name, '\\CoreTestDiscoveryTest')) {
                $counts['discovery'] += $methodCount;
            }

            if ($name === 'Tests\\Feature\\ExampleTest') {
                $counts['root_feature'] += $methodCount;
            }
        }

        expect($counts)->toBe([
            'loader' => 4,
            'application' => 1,
            'discovery' => 1,
            'root_feature' => 1,
        ]);

        $ids = [];

        foreach ($document->getElementsByTagName('testMethod') as $method) {
            $ids[] = $method->getAttribute('id');
        }

        expect($ids)->toHaveCount(count(array_unique($ids)));
    } finally {
        if (is_file($listing) && ! unlink($listing)) {
            throw new RuntimeException('Could not remove the private discovery listing.');
        }
    }
});
