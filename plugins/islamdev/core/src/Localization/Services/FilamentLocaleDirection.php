<?php

namespace IslamDev\Core\Localization\Services;

use Illuminate\Translation\Translator;

final class FilamentLocaleDirection {

    public function __construct(
        private Translator $translator,
        private LocalePresentation $presentation,
    ) {
    }
    public function synchronize(string $locale): void {
        $locale = $this->presentation->locale($locale);
        $this->translator->load('filament-panels', 'layout', $locale);
        $this->translator->addLines(
            ['layout.direction' => $this->presentation->direction($locale)],
            $locale,
            'filament-panels',
        );
    }
}
