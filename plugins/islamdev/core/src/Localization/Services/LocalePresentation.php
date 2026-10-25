<?php

namespace IslamDev\Core\Localization\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Number;
use InvalidArgumentException;
use RuntimeException;

final class LocalePresentation {
    public function __construct(
        private LocaleResolver $resolver,
        private LocaleContext $locales,
    ) {
    }

    public function locale(?string $locale = null): string {
        return $this->resolver->resolve(
            supportedLocales: config('app.supported_locales'),
            defaultLocale: $this->locales->defaultLocale(),
            queryLocale: $locale ?? app()->getLocale(),
        );
    }

    public function languageTag(?string $locale = null): string {
        return str_replace('_', '-', $this->locale($locale));
    }

    public function direction(?string $locale = null): string {
        return config('app.supported_locales')[$this->locale($locale)]['rtl'] ? 'rtl' : 'ltr';
    }

    public function number(int|float $value, int $precision = 2, ?string $locale = null): string {
        if ($precision < 0 || $precision > 20 || ! is_finite((float) $value)) {
            throw new InvalidArgumentException('Display numbers require a finite value and precision between 0 and 20.');
        }

        $formatted = Number::format(number: $value, precision: $precision, locale: $this->locale($locale));

        if ($formatted === false) {
            throw new RuntimeException('The number could not be formatted.');
        }

        return $formatted;
    }

    public function date(DateTimeInterface $value, ?string $locale = null): string {
        return $this->displayDate($value, $locale)->translatedFormat('j F Y');
    }

    public function dateTime(DateTimeInterface $value, ?string $locale = null): string {
        return $this->displayDate($value, $locale)->translatedFormat('j F Y H:i');
    }

    private function displayDate(DateTimeInterface $value, ?string $locale): CarbonImmutable {
        return CarbonImmutable::instance($value)
            ->setTimezone(config('app.timezone'))
            ->locale($this->locale($locale));
    }
}
