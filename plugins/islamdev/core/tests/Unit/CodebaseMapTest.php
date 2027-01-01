<?php

declare(strict_types=1);

$validPath = static function (string $path): bool {
    if ($path === '' || str_contains($path, '\\') || str_contains($path, "\0")) {
        return false;
    }

    foreach (explode('/', $path) as $segment) {
        if (in_array($segment, ['', '.', '..'], true)) {
            return false;
        }
    }

    return true;
};

$entryError = static function (string $root, string $path, mixed $metadata) use ($validPath): ?string {
    if (! $validPath($path)) {
        return 'Invalid path';
    }

    if (! is_file($root.'/'.$path)) {
        return 'Missing file';
    }

    if (! $metadata instanceof stdClass) {
        return 'Expected metadata object';
    }

    if (! is_string($metadata->summary ?? null) || trim($metadata->summary) === '') {
        return 'Expected nonblank summary';
    }

    return null;
};

test('the codebase map describes existing repository files', function () use ($entryError): void {
    $root = dirname(__DIR__, 5);
    $map = json_decode(file_get_contents($root.'/CODEBASE_MAP.json'), flags: JSON_THROW_ON_ERROR);

    expect($map)->toBeInstanceOf(stdClass::class);
    expect((array) $map)->not->toBeEmpty();

    $errors = [];
    foreach ($map as $path => $metadata) {
        if (str_starts_with($path, 'docs/')) {
            continue;
        }

        $error = $entryError($root, $path, $metadata);
        if ($error !== null) {
            $errors[$path] = $error;
        }
    }

    expect($errors)->toBe([]);
});

test('invalid map entries explain the failure', function (string $path, mixed $metadata, string $reason) use ($entryError): void {
    expect($entryError(dirname(__DIR__, 5), $path, $metadata))->toBe($reason);
})->with([
    'parent traversal' => ['../composer.json', null, 'Invalid path'],
    'absolute path' => ['/composer.json', null, 'Invalid path'],
    'backslash' => ['tests\\TestCase.php', null, 'Invalid path'],
    'directory' => ['tests', null, 'Missing file'],
    'missing file' => ['composer.json/missing', null, 'Missing file'],
    'array metadata' => ['composer.json', [], 'Expected metadata object'],
    'absent summary' => ['composer.json', new stdClass, 'Expected nonblank summary'],
    'numeric summary' => ['composer.json', (object) ['summary' => 1], 'Expected nonblank summary'],
    'blank summary' => ['composer.json', (object) ['summary' => '  '], 'Expected nonblank summary'],
]);

$duplicateKey = static function (string $json): ?string {
    json_decode($json, flags: JSON_THROW_ON_ERROR);

    // Consume entire strings so braces and colons inside summaries never count as structure.
    preg_match_all('/"(?:[^"\\\\]++|\\\\.)*+"\s*:?|[{}]/', $json, $tokens);
    $objects = [];

    foreach ($tokens[0] as $token) {
        if ($token === '{') {
            $objects[] = [];
        } elseif ($token === '}') {
            array_pop($objects);
        } elseif (str_ends_with($token, ':')) {
            $key = json_decode(substr($token, 0, -1), flags: JSON_THROW_ON_ERROR);
            $current = array_key_last($objects);
            if (isset($objects[$current][$key])) {
                return $key;
            }
            $objects[$current][$key] = true;
        }
    }

    return null;
};

test('map keys are unique within each object', function () use ($duplicateKey): void {
    expect($duplicateKey(file_get_contents(dirname(__DIR__, 5).'/CODEBASE_MAP.json')))->toBeNull();
});

test('duplicate detection compares decoded keys in the same object', function (string $json, ?string $key) use ($duplicateKey): void {
    expect($duplicateKey($json))->toBe($key);
})->with([
    ['{"a":{}, "\u0061":{}}', 'a'],
    ['{"a":{"summary":"one","summary":"two"}}', 'summary'],
    ['{"a":{"summary":"} \"a\": {"},"b":{"summary":"two"}}', null],
    ['{"a":{},"a":{}}', 'a'],
]);

test('invalid JSON cannot pass duplicate detection', function () use ($duplicateKey): void {
    expect(fn () => $duplicateKey('{"a":'))->toThrow(JsonException::class);
});

test('every application and test PHP file has a map entry', function (): void {
    $root = dirname(__DIR__, 5);
    $map = json_decode(file_get_contents($root.'/CODEBASE_MAP.json'), true, flags: JSON_THROW_ON_ERROR);
    $missing = [];

    foreach (['app', 'tests', 'plugins/islamdev/core'] as $directory) {
        $files = new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($files) as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if ($file->getExtension() === 'php' && ! isset($map[$path])) {
                $missing[] = $path;
            }
        }
    }

    expect($missing)->toBe([]);
});
