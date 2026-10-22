<?php

namespace IslamDev\Core\Localization\Services;

use Closure;
use Illuminate\Contracts\Foundation\Application;

final class LocaleContext {
    public function __construct(
        private Application $application,
        private LocaleResolver $resolver,
        private readonly string $applicationDefault,
    ) {
    }

    public function defaultLocale(): string {
        return $this->applicationDefault;
    }

    public function scopeDefault(mixed $scopeLocale = null): string {
        return $this->resolver->resolve(
            supportedLocales: config('app.supported_locales'),
            defaultLocale: $this->applicationDefault,
            scopeLocale: $scopeLocale,
        );
    }

    public function reset(): void {
        $this->application->setLocale($this->scopeDefault());
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function run(mixed $locale, Closure $callback, mixed $scopeLocale = null): mixed {
        $resolved = $this->resolver->resolve(
            supportedLocales: config('app.supported_locales'),
            defaultLocale: $this->applicationDefault,
            queryLocale: $locale,
            scopeLocale: $scopeLocale,
        );
        $previous = $this->application->getLocale();

        try {
            $this->application->setLocale($resolved);

            return $callback();
        } finally {
            $this->application->setLocale($previous);
        }
    }
}
