<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use Illuminate\Support\Arr;
use IslamDev\Core\Localization\Services\LocaleConfiguration;

it('loads Core messages and placeholders in each shipped language', function (string $locale, string $saved, string $welcome) {
    $translator = $this->app->make('translator');

    expect($translator->get('core::messages.saved', [], $locale, false))->toBe($saved);
    expect($translator->get('core::messages.welcome', ['application' => 'CrownFalcon'], $locale, false))->toBe($welcome);
})->with([
    'English' => ['en', 'Changes saved successfully.', 'Welcome to CrownFalcon.'],
    'Arabic' => ['ar', 'تم حفظ التغييرات بنجاح.', 'مرحبًا بك في CrownFalcon.'],
]);

it('keeps every shipped Core catalogue key translated without relying on fallback', function () {
    $root = base_path('plugins/islamdev/core/resources/lang');
    $files = $this->app->make('files');
    $relativePaths = static function (string $directory) use ($files): array {
        $paths = array_map(static fn($file): string => $file->getRelativePathname(), $files->allFiles($directory));
        sort($paths);

        return $paths;
    };
    $englishPaths = $relativePaths($root . '/en');

    expect($englishPaths)->not->toBeEmpty();
    expect($relativePaths($root . '/ar'))->toBe($englishPaths);

    foreach ($englishPaths as $path) {
        $english = Arr::dot(require $root . '/en/' . $path);
        $arabic = Arr::dot(require $root . '/ar/' . $path);
        $englishKeys = array_keys($english);
        $arabicKeys = array_keys($arabic);
        sort($englishKeys);
        sort($arabicKeys);

        expect($arabicKeys)->toBe($englishKeys);

        foreach ([$english, $arabic] as $catalogue) {
            foreach ($catalogue as $value) {
                expect($value)->toBeString();
                expect(trim($value))->not->toBeEmpty();
            }
        }
    }
});

it('loads a configured regional third locale and falls back to Arabic for its missing key', function () {
    $config = $this->app->make('config');
    $translator = $this->app->make('translator');
    $originalRegistry = $config->get('app.supported_locales');
    $originalConfigFallback = $config->get('app.fallback_locale');
    $originalFallback = $translator->getFallback();
    $originalLocale = $this->app->getLocale();

    try {
        $registry = $originalRegistry;
        $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
        $config->set('app.supported_locales', $registry);
        $config->set('app.fallback_locale', 'ar');
        LocaleConfiguration::validate($registry, $config->get('app.locale'), $config->get('app.fallback_locale'));
        $translator->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));
        $translator->setFallback($config->get('app.fallback_locale'));
        $this->app->setLocale('pt_BR');

        expect($translator->get('core::messages.welcome', ['application' => 'CrownFalcon']))->toBe('Olá, CrownFalcon.');
        expect($translator->hasForLocale('core::messages.saved', 'pt_BR'))->toBeFalse();
        expect($translator->get('core::messages.saved'))->toBe('تم حفظ التغييرات بنجاح.');
    } finally {
        $config->set('app.supported_locales', $originalRegistry);
        $config->set('app.fallback_locale', $originalConfigFallback);
        $translator->setFallback($originalFallback);
        $this->app->setLocale($originalLocale);
    }
});

it('returns an unresolved Core key when no catalogue supplies it', function () {
    expect($this->app->make('translator')->get('core::messages.absent_step08_key', [], 'ar'))
        ->toBe('core::messages.absent_step08_key');
});

it('uses Core validation messages and attributes for the rules currently supplied', function (string $locale, array $data, string $field, string $expected) {
    $originalLocale = $this->app->getLocale();

    try {
        $this->app->setLocale($locale);
        $translator = $this->app->make('translator');
        $validator = $this->app->make('validator')->make(
            $data,
            ['name' => ['required'], 'email' => ['required', 'email'], 'locale' => ['required', 'in:en,ar']],
            [
                'required' => $translator->get('core::validation.required'),
                'email' => $translator->get('core::validation.email'),
                'in' => $translator->get('core::validation.in'),
            ],
            $translator->get('core::validation.attributes'),
        );

        expect($validator->fails())->toBeTrue();
        expect($validator->errors()->messages())->toBe([$field => [$expected]]);
    } finally {
        $this->app->setLocale($originalLocale);
    }
})->with([
    'English required' => ['en', ['name' => '', 'email' => 'test@example.com', 'locale' => 'en'], 'name', 'The name field is required.'],
    'Arabic required' => ['ar', ['name' => '', 'email' => 'test@example.com', 'locale' => 'ar'], 'name', 'حقل الاسم مطلوب.'],
    'English email' => ['en', ['name' => 'Test', 'email' => 'invalid', 'locale' => 'en'], 'email', 'The email address field must be a valid email address.'],
    'Arabic email' => ['ar', ['name' => 'Test', 'email' => 'invalid', 'locale' => 'ar'], 'email', 'يجب أن يكون حقل البريد الإلكتروني عنوان بريد إلكتروني صالحًا.'],
    'English in' => ['en', ['name' => 'Test', 'email' => 'test@example.com', 'locale' => 'zz'], 'locale', 'The selected language is invalid.'],
    'Arabic in' => ['ar', ['name' => 'Test', 'email' => 'test@example.com', 'locale' => 'zz'], 'locale', 'قيمة اللغة المحددة غير صالحة.'],
]);
