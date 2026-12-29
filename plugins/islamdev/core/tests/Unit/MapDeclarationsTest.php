<?php

declare(strict_types=1);

use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

$member = static function (Stmt\ClassMethod|Stmt\Property $node): array {
    $visibility = 'public';
    if ($node->isProtected()) {
        $visibility = 'protected';
    } elseif ($node->isPrivate()) {
        $visibility = 'private';
    }

    return array_filter(['visibility' => $visibility, 'static' => $node->isStatic()]);
};

$signature = static function (Stmt\ClassMethod|Stmt\Function_ $method) use ($member): array {
    $printer = new Standard;
    $signature = ['name' => $method->name->name] + ($method instanceof Stmt\ClassMethod ? $member($method) : []);
    foreach ($method->params as $param) {
        $input = ['name' => $param->var->name];
        if ($param->type !== null) {
            $input['type'] = $printer->prettyPrint([$param->type]);
        }
        $signature['parameters'][] = $input;
    }
    if ($method->returnType !== null) {
        $signature['returns'] = $printer->prettyPrint([$method->returnType]);
    }

    return $signature;
};

$classMetadata = static function (Stmt\Class_ $class) use ($member, $signature): array {
    $printer = new Standard;
    $data = array_filter([
        'name' => $class->name?->name ?? 'anonymous',
        'kind' => 'class',
        'abstract' => $class->isAbstract(),
        'final' => $class->isFinal(),
        'extends' => $class->extends?->toString(),
    ]);
    foreach ($class->getTraitUses() as $use) {
        foreach ($use->traits as $trait) {
            $data['traits'][] = $trait->toString();
        }
    }
    foreach ($class->getProperties() as $property) {
        foreach ($property->props as $item) {
            $field = ['name' => $item->name->name] + $member($property);
            if ($property->type !== null) {
                $field['type'] = $printer->prettyPrint([$property->type]);
            }
            $data['properties'][] = $field;
        }
    }
    foreach ($class->getMethods() as $method) {
        $data['methods'][] = $signature($method);
    }

    return $data;
};

$phpDeclarations = static function (string $source) use ($classMetadata, $signature): array {
    $nodes = (new ParserFactory)->createForHostVersion()->parse($source);
    $finder = new NodeFinder;
    $metadata = [];
    $namespace = $finder->findFirstInstanceOf($nodes, Stmt\Namespace_::class);
    if ($namespace !== null) {
        $metadata['namespace'] = $namespace->name->toString();
    }
    foreach ($finder->findInstanceOf($nodes, Stmt\Class_::class) as $class) {
        $metadata['classes'][] = $classMetadata($class);
    }

    foreach ($finder->findInstanceOf($nodes, Stmt\Function_::class) as $function) {
        $metadata['functions'][] = $signature($function);
    }

    return $metadata;
};

test('mapped PHP declarations match source without loading application files', function () use ($phpDeclarations): void {
    $root = dirname(__DIR__, 5);
    $map = json_decode(file_get_contents($root.'/CODEBASE_MAP.json'), true, flags: JSON_THROW_ON_ERROR);

    foreach ($map as $path => $entry) {
        if (str_starts_with($path, 'docs/') || ! str_ends_with($path, '.php') || str_ends_with($path, '.blade.php')) {
            continue;
        }

        unset($entry['summary']);
        $actual = $phpDeclarations(file_get_contents($root.'/'.$path));
        expect([$path => $entry])->toBe([$path => $actual]);
    }
});

test('a stale method signature is detectable without executing the source', function () use ($phpDeclarations): void {
    $source = '<?php throw new Exception; class Example { protected function run(int $id): void {} }';
    $actual = $phpDeclarations($source);
    expect($actual['classes'][0]['methods'][0])->toBe([
        'name' => 'run',
        'visibility' => 'protected',
        'parameters' => [['name' => 'id', 'type' => 'int']],
        'returns' => 'void',
    ]);
});

test('mapped JavaScript function signatures match their declarations', function (): void {
    $root = dirname(__DIR__, 5);
    $map = json_decode(file_get_contents($root.'/CODEBASE_MAP.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($map as $path => $entry) {
        if (str_starts_with($path, 'docs/') || ! str_ends_with($path, '.js')) {
            continue;
        }

        preg_match_all('/^(async )?function (\w+)\s*\(([^)]*)\)/m', file_get_contents($root.'/'.$path), $matches, PREG_SET_ORDER);
        $functions = [];
        foreach ($matches as $match) {
            $function = ['name' => $match[2]];
            if ($match[1] !== '') {
                $function['async'] = true;
            }
            if (trim($match[3]) !== '') {
                foreach (explode(',', $match[3]) as $name) {
                    $function['parameters'][] = ['name' => trim($name)];
                }
            }
            $functions[] = $function;
        }
        expect($entry['functions'] ?? [])->toBe($functions);
    }
});
