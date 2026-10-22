<?php

namespace IslamDev\Core\Tests\Unit\Localization\Services;

use InvalidArgumentException;
use IslamDev\Core\Localization\Services\LocaleResolver;

/**
 * @return array<string, array{label: string, native: string, rtl: bool}>
 */
function step10LocaleRegistry(): array {
    return [
        'en' => ['label' => 'English', 'native' => 'English', 'rtl' => false],
        'ar' => ['label' => 'Arabic', 'native' => 'العربية', 'rtl' => true],
        'pt_BR' => ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false],
        'fa' => ['label' => 'Persian', 'native' => 'فارسی', 'rtl' => true],
    ];
}

it('resolves the first supported preference using the shared precedence contract', function (
    mixed $query,
    mixed $session,
    mixed $user,
    mixed $scope,
    string $default,
    string $expected,
): void {
    $locale = (new LocaleResolver)->resolve(step10LocaleRegistry(), $default, $query, $session, $user, $scope);

    expect($locale)->toBe($expected);
})->with([
    'query before all persisted choices' => ['pt_BR', 'ar', 'fa', 'en', 'en', 'pt_BR'],
    'session before user and scope' => [null, 'ar', 'fa', 'pt_BR', 'en', 'ar'],
    'user before scope' => [null, null, 'fa', 'pt_BR', 'en', 'fa'],
    'scope before application' => [null, null, null, 'pt_BR', 'en', 'pt_BR'],
    'non-English application default' => [null, null, null, null, 'ar', 'ar'],
    'skip stale query' => ['zz', 'ar', 'fa', 'en', 'en', 'ar'],
    'skip stale session' => [null, 'zz', 'fa', 'en', 'en', 'fa'],
    'skip stale user' => [null, null, 'zz', 'pt_BR', 'en', 'pt_BR'],
    'skip stale scope' => [null, null, null, 'zz', 'ar', 'ar'],
]);

it('accepts only exact string registry keys', function (mixed $candidate): void {
    expect((new LocaleResolver)->supported($candidate, step10LocaleRegistry()))->toBeNull();
})->with([
    'missing' => [null],
    'array' => [['ar']],
    'integer' => [1],
    'boolean' => [true],
    'empty' => [''],
    'wrong case' => ['AR'],
    'whitespace' => [' ar '],
    'hyphen instead of configured underscore' => ['pt-BR'],
    'unsupported' => ['zz'],
]);

it('skips a preference after its locale has been disabled', function (): void {
    $registry = step10LocaleRegistry();
    unset($registry['pt_BR']);

    expect((new LocaleResolver)->resolve($registry, 'en', 'pt_BR', 'pt_BR', 'ar'))->toBe('ar');
});

it('rejects an invalid application default even when a supported preference exists', function (): void {
    expect(fn(): string => (new LocaleResolver)->resolve(step10LocaleRegistry(), 'zz', 'ar'))
        ->toThrow(InvalidArgumentException::class, 'The application default must reference an enabled locale.');
});
