<?php

declare(strict_types=1);

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Parser\MarkdownParser;

$headingIds = static function (MarkdownParser $parser, string $source): array {
    $ids = [];
    foreach ($parser->parse($source)->iterator() as $node) {
        if (! $node instanceof Heading) {
            continue;
        }

        $text = '';
        foreach ($node->iterator() as $child) {
            if ($child instanceof StringContainerInterface) {
                $text .= $child->getLiteral();
            }
        }
        $slug = preg_replace('/[^\w -]/u', '', mb_strtolower(trim($text)));
        $ids[] = str_replace(' ', '-', $slug);
    }

    return $ids;
};

$brokenLinks = static function (string $document, string $markdown) use ($headingIds): array {
    $environment = new Environment;
    $environment->addExtension(new CommonMarkCoreExtension);
    $parser = new MarkdownParser($environment);
    $tree = $parser->parse($markdown);
    $errors = [];
    $headings = [];

    foreach ($tree->iterator() as $node) {
        if (! $node instanceof Link) {
            continue;
        }
        $url = $node->getUrl();
        if (parse_url($url, PHP_URL_SCHEME) !== null || str_starts_with($url, '//')) {
            continue;
        }

        $path = rawurldecode(parse_url($url, PHP_URL_PATH) ?? '');
        if (str_contains('/'.$path, '/docs/')) {
            continue;
        }

        $target = $path === '' ? $document : dirname($document).'/'.$path;
        if ($url === '' || ! file_exists($target)) {
            $errors[] = $url;

            continue;
        }

        $fragment = rawurldecode(parse_url($url, PHP_URL_FRAGMENT) ?? '');
        if ($fragment === '' || ! str_ends_with($target, '.md')) {
            continue;
        }
        if (! isset($headings[$target])) {
            $source = $target === $document ? $markdown : file_get_contents($target);
            $headings[$target] = $headingIds($parser, $source);
        }
        if (! in_array($fragment, $headings[$target], true)) {
            $errors[] = $url;
        }
    }

    return $errors;
};

test('command guide links resolve', function () use ($brokenLinks): void {
    $root = dirname(__DIR__, 5);
    foreach ([$root.'/commands.md', $root.'/tests/commands.md'] as $document) {
        expect($brokenLinks($document, file_get_contents($document)))->toBe([]);
    }
});

test('broken links report missing paths and headings while ignoring examples', function () use ($brokenLinks): void {
    $markdown = <<<'MD'
# First — Example
[valid](#first--example) [missing](missing.md) [wrong](#absent)
[external](https://example.com) [encoded](commands%2Emd)
~~~
# Absent
[example](example.md)
~~~
MD;

    expect($brokenLinks(dirname(__DIR__, 5).'/commands.md', $markdown))->toBe(['missing.md', '#absent']);
});
