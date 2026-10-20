<?php

namespace IslamDev\Core\Localization\Services;

use InvalidArgumentException;

final class LocaleResolver {
    /**
     * @param  array<string, array{label: string, native: string, rtl: bool, flag?: string}>  $supportedLocales
     */
    public function supported(mixed $candidate, array $supportedLocales): ?string {
        return is_string($candidate) && array_key_exists($candidate, $supportedLocales)
            ? $candidate
            : null;
    }
    /**
     * @param  array<string, array{label: string, native: string, rtl: bool, flag?: string}>  $supportedLocales
     */
    public function resolve(
        array $supportedLocales,
        string $defaultLocale,
        mixed $queryLocale = null,
        mixed $sessionLocale = null,
        mixed $userLocale = null,
        mixed $scopeLocale = null,
    ): string {
        if ($this->supported($defaultLocale, $supportedLocales) === null) {
            throw new InvalidArgumentException('The application default must reference an enabled locale.');
        }
        return $this->supported($queryLocale, $supportedLocales)
            ?? $this->supported($sessionLocale, $supportedLocales)
            ?? $this->supported($userLocale, $supportedLocales)
            ?? $this->supported($scopeLocale, $supportedLocales)
            ?? $defaultLocale;
    }
}
