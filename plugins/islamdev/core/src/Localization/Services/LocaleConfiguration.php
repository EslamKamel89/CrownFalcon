<?php

namespace IslamDev\Core\Localization\Services;

use InvalidArgumentException;

final class LocaleConfiguration {
    /**
     * @param  list<array{locale: string, label: string, native: string, rtl: bool, flag?: string}>  $definitions
     * @return array<string, array{label: string, native: string, rtl: bool, flag?: string}>
     */
    public static function registry(array $definitions): array {
        if ($definitions === [] || ! array_is_list($definitions)) {
            throw new InvalidArgumentException('Supported locale definitions must be a non-empty list.');
        }

        $locales = [];

        foreach ($definitions as $definition) {
            if (! is_array($definition) || ! isset($definition['locale']) || ! is_string($definition['locale'])) {
                throw new InvalidArgumentException('Every supported locale definition must have a string locale identifier.');
            }

            $locale = $definition['locale'];
            unset($definition['locale']);

            self::validateMetadata($locale, $definition);

            if (array_key_exists($locale, $locales)) {
                throw new InvalidArgumentException("Duplicate supported locale identifier: {$locale}.");
            }

            $locales[$locale] = $definition;
        }

        return $locales;
    }

    public static function validate(mixed $locales, mixed $defaultLocale, mixed $fallbackLocale): void {
        if (! is_array($locales) || $locales === []) {
            throw new InvalidArgumentException('app.supported_locales must be a non-empty locale registry.');
        }

        foreach ($locales as $locale => $metadata) {
            if (! is_string($locale)) {
                throw new InvalidArgumentException('Supported locale identifiers must be strings.');
            }

            self::validateMetadata($locale, $metadata);
        }

        foreach (['app.locale' => $defaultLocale, 'app.fallback_locale' => $fallbackLocale] as $name => $locale) {
            if (! is_string($locale) || ! array_key_exists($locale, $locales)) {
                throw new InvalidArgumentException("{$name} must reference an enabled locale in app.supported_locales.");
            }
        }
    }

    private static function validateMetadata(string $locale, mixed $metadata): void {
        if (preg_match('/\A[a-z]{2,3}(?:_[A-Za-z0-9]{2,8})*\z/', $locale) !== 1) {
            throw new InvalidArgumentException('Supported locale identifiers must use language codes with optional underscore-separated regional or script subtags.');
        }

        if (! is_array($metadata)) {
            throw new InvalidArgumentException("Metadata for supported locale {$locale} must be an array.");
        }

        foreach (['label', 'native'] as $field) {
            if (! isset($metadata[$field]) || ! is_string($metadata[$field]) || trim($metadata[$field]) === '') {
                throw new InvalidArgumentException("Supported locale {$locale} requires a non-empty {$field} string.");
            }
        }

        if (! array_key_exists('rtl', $metadata) || ! is_bool($metadata['rtl'])) {
            throw new InvalidArgumentException("Supported locale {$locale} requires a boolean rtl value.");
        }

        if (array_key_exists('flag', $metadata) && (! is_string($metadata['flag']) || trim($metadata['flag']) === '')) {
            throw new InvalidArgumentException("The optional flag for supported locale {$locale} must be a non-empty string.");
        }
    }
}
