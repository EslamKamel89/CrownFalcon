<?php

declare(strict_types=1);

use Symfony\Component\VarDumper\Dumper\CliDumper;

test('pr logs a labeled value and its caller and returns the same object', function (): void {
    $value = (object) ['company' => 'Falcon Demo'];
    $log = storage_path('logs/laravel.log');
    $offset = is_file($log) ? filesize($log) : 0;

    expect(pr($value, 'Selected company'))->toBe($value);

    $entry = file_get_contents($log, offset: $offset);
    expect($entry)->toContain(
        '[pr] Selected company',
        'Type:   stdClass',
        'Source: '.__FILE__.':',
        "\n\nValue:\n    ",
        'Falcon Demo',
    );
});

test('prd prints the value and caller without interrupting execution', function (): void {
    $value = (object) ['company' => 'Falcon Demo'];

    $previous = CliDumper::$defaultOutput;
    $stream = fopen('php://memory', 'w+');
    CliDumper::$defaultOutput = $stream;

    try {
        $result = prd($value, 'Selected company');
        rewind($stream);
        $output = stream_get_contents($stream);
    } finally {
        CliDumper::$defaultOutput = $previous;
        fclose($stream);
    }

    expect($result)->toBe($value);
    expect($output)->toContain('Selected company', 'stdClass', __FILE__.':', 'Falcon Demo');
});
