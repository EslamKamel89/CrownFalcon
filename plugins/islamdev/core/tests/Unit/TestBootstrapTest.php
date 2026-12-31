<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

test('the example environment declares each tenant server password once and leaves it empty', function (): void {
    $example = file_get_contents(dirname(__DIR__, 5).'/.env.example');

    foreach (['PRIMARY_POSTGRES_PASSWORD', 'SECONDARY_POSTGRES_PASSWORD'] as $key) {
        $count = preg_match_all("/^[ \\t]*{$key}[ \\t]*=(.*)$/m", $example, $matches);

        expect($count)->toBe(1, "Expected a single {$key} placeholder.");
        expect(trim($matches[1][0]) === '')->toBeTrue("Remove the value of {$key} before sharing.");
    }
});

test('test discovery refuses unsafe settings before Laravel boots', function (string $key, string $value, string $reason): void {
    $process = new Process(
        [PHP_BINARY, 'vendor/bin/pest', '--list-test-ids', '--testsuite=Core'],
        dirname(__DIR__, 5),
        [$key => $value],
    );

    $process->run();

    expect($process->isSuccessful())->toBeFalse();
    expect($process->getOutput().$process->getErrorOutput())->toContain($reason);
})->with([
    ['CF_TEST_PROJECT', 'development', 'clean disposable project'],
    ['DB_HOST', 'development', 'Unsafe test environment: DB_HOST'],
    ['TENANT_DB_PRIMARY_HOST', 'development', 'Unsafe test environment: TENANT_DB_PRIMARY_HOST'],
    ['TENANT_DB_SECONDARY_HOST', 'postgres', 'Unsafe test environment: TENANT_DB_SECONDARY_HOST'],
    ['DB_URL', 'pgsql://example.invalid', 'Unsafe test environment: DB_URL'],
    ['APP_CONFIG_CACHE', '/tmp/other.php', 'Unsafe test environment: APP_CONFIG_CACHE'],
]);

test('Core discovers its feature and unit tests and the host owns no tests', function (): void {
    $root = dirname(__DIR__, 5);
    $process = new Process([PHP_BINARY, 'vendor/bin/pest', '--list-test-ids', '--testsuite=Core'], $root);
    $process->mustRun();

    expect($process->getOutput())->toContain(
        'CoreBootTest::', 'CoreServiceProviderTest::', 'PlatformBoundaryTest::',
        'CoreUnitIsolationTest::', 'TestBootstrapTest::', 'CodebaseMapTest::',
        'MapDeclarationsTest::', 'CommandLinksTest::',
        'Feature\ExampleTest::', 'Unit\ExampleTest::',
    );

    $files = new RecursiveDirectoryIterator($root.'/tests', FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($files) as $file) {
        expect($file->getPathname())->not->toEndWith('Test.php');
    }
});
