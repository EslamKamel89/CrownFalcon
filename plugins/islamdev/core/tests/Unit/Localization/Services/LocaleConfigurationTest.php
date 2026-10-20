<?php

namespace IslamDev\Core\Tests\Unit\Localization\Services;

use InvalidArgumentException;
use IslamDev\Core\Localization\Services\LocaleConfiguration;

it('builds an extensible registry with regional and non-Arabic RTL locales', function () {
    $definitions = [
        ['locale' => 'en', 'label' => 'English', 'native' => 'English', 'rtl' => false],
        ['locale' => 'pt_BR', 'label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false, 'flag' => 'br'],
        ['locale' => 'fa', 'label' => 'Persian', 'native' => 'فارسی', 'rtl' => true],
    ];

    $registry = LocaleConfiguration::registry($definitions);
    LocaleConfiguration::validate($registry, 'pt_BR', 'fa');

    expect($registry)->toBe([
        'en' => ['label' => 'English', 'native' => 'English', 'rtl' => false],
        'pt_BR' => ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false, 'flag' => 'br'],
        'fa' => ['label' => 'Persian', 'native' => 'فارسی', 'rtl' => true],
    ]);
});

it('rejects repeated identifiers before the registry can overwrite them', function () {
    $definition = ['locale' => 'en', 'label' => 'English', 'native' => 'English', 'rtl' => false];

    expect(fn() => LocaleConfiguration::registry([$definition, $definition]))
        ->toThrow(InvalidArgumentException::class, 'Duplicate supported locale identifier: en.');
});

it('rejects invalid registry definitions', function (array $definitions, string $message) {
    expect(fn() => LocaleConfiguration::registry($definitions))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'empty list' => [[], 'Supported locale definitions must be a non-empty list.'],
    'associative input' => [['en' => []], 'Supported locale definitions must be a non-empty list.'],
    'non-array entry' => [[null], 'Every supported locale definition must have a string locale identifier.'],
    'missing identifier' => [[[]], 'Every supported locale definition must have a string locale identifier.'],
    'non-string identifier' => [[['locale' => 7]], 'Every supported locale definition must have a string locale identifier.'],
    'invalid entry metadata' => [[['locale' => 'en', 'label' => 'English', 'native' => 'English', 'rtl' => 'false']], 'Supported locale en requires a boolean rtl value.'],
]);

it('rejects invalid registry containers', function (mixed $registry, string $message) {
    expect(fn() => LocaleConfiguration::validate($registry, 'en', 'en'))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'null registry' => [null, 'app.supported_locales must be a non-empty locale registry.'],
    'string registry' => ['en', 'app.supported_locales must be a non-empty locale registry.'],
    'empty registry' => [[], 'app.supported_locales must be a non-empty locale registry.'],
    'numeric identifier' => [[0 => []], 'Supported locale identifiers must be strings.'],
]);

it('rejects invalid locale metadata', function (string $locale, mixed $metadata, string $message) {
    expect(fn() => LocaleConfiguration::validate([$locale => $metadata], $locale, $locale))
        ->toThrow(InvalidArgumentException::class, $message);
})->with(function (): array {
    $valid = ['label' => 'English', 'native' => 'English', 'rtl' => false];
    $cases = [
        'unsafe identifier' => ['../en', $valid, 'Supported locale identifiers must use language codes with optional underscore-separated regional or script subtags.'],
        'hyphenated identifier' => ['pt-BR', $valid, 'Supported locale identifiers must use language codes with optional underscore-separated regional or script subtags.'],
        'non-array metadata' => ['en', null, 'Metadata for supported locale en must be an array.'],
    ];

    foreach (['label', 'native'] as $field) {
        $missing = $valid;
        unset($missing[$field]);
        $message = "Supported locale en requires a non-empty {$field} string.";
        $cases['missing ' . $field] = ['en', $missing, $message];

        foreach (['null' => null, 'empty' => '', 'whitespace' => ' ', 'integer' => 7] as $name => $value) {
            $cases[$name . ' ' . $field] = ['en', array_replace($valid, [$field => $value]), $message];
        }
    }

    $missingRtl = $valid;
    unset($missingRtl['rtl']);
    $cases['missing rtl'] = ['en', $missingRtl, 'Supported locale en requires a boolean rtl value.'];

    foreach (['string' => 'false', 'integer' => 0, 'null' => null] as $name => $value) {
        $cases[$name . ' rtl'] = ['en', array_replace($valid, ['rtl' => $value]), 'Supported locale en requires a boolean rtl value.'];
    }

    foreach (['empty' => '', 'whitespace' => ' ', 'integer' => 7, 'null' => null] as $name => $value) {
        $cases[$name . ' flag'] = ['en', array_replace($valid, ['flag' => $value]), 'The optional flag for supported locale en must be a non-empty string.'];
    }

    return $cases;
});

it('rejects defaults and fallbacks that do not name enabled locales', function (mixed $default, mixed $fallback, string $message) {
    $registry = ['en' => ['label' => 'English', 'native' => 'English', 'rtl' => false]];

    expect(fn() => LocaleConfiguration::validate($registry, $default, $fallback))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'unknown default' => ['zz', 'en', 'app.locale must reference an enabled locale in app.supported_locales.'],
    'null default' => [null, 'en', 'app.locale must reference an enabled locale in app.supported_locales.'],
    'unknown fallback' => ['en', 'zz', 'app.fallback_locale must reference an enabled locale in app.supported_locales.'],
    'null fallback' => ['en', null, 'app.fallback_locale must reference an enabled locale in app.supported_locales.'],
]);
