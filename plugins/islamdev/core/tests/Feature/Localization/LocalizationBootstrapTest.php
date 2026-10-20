<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use IslamDev\Core\Tests\Helpers\LocalizationProbe;

it('loads the configured non-English locale and Core catalogue without database access', function () {
    $probe = new LocalizationProbe;

    try {
        $process = $probe->run('inspect');
        $process->mustRun();

        expect(json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toBe([
            'cached' => false,
            'locale' => 'ar',
            'fallback' => 'ar',
            'locales' => ['en', 'ar'],
            'arabic_rtl' => true,
            'saved' => 'تم حفظ التغييرات بنجاح.',
        ]);
    } finally {
        $probe->cleanup();
    }
});

it('uses serialized locale configuration and registers translations in a separate cached process', function () {
    $probe = new LocalizationProbe;

    try {
        $cache = $probe->run('cache');
        $cache->mustRun();
        expect(json_decode($cache->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toBe(['cache_created' => true]);

        $process = $probe->run('inspect', ['APP_LOCALE' => 'en', 'APP_FALLBACK_LOCALE' => 'en']);
        $process->mustRun();

        expect(json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toBe([
            'cached' => true,
            'locale' => 'ar',
            'fallback' => 'ar',
            'locales' => ['en', 'ar'],
            'arabic_rtl' => true,
            'saved' => 'تم حفظ التغييرات بنجاح.',
        ]);
    } finally {
        $probe->cleanup();
    }
});

it('rejects an invalid deployment locale during provider boot', function (array $environment, string $message) {
    $probe = new LocalizationProbe;

    try {
        $process = $probe->run('inspect', $environment);
        $process->run();

        expect($process->isSuccessful())->toBeFalse();
        expect($process->getOutput() . $process->getErrorOutput())->toContain($message);
    } finally {
        $probe->cleanup();
    }
})->with([
    'default' => [['APP_LOCALE' => 'zz'], 'app.locale must reference an enabled locale in app.supported_locales.'],
    'fallback' => [['APP_FALLBACK_LOCALE' => 'zz'], 'app.fallback_locale must reference an enabled locale in app.supported_locales.'],
]);

it('revalidates direction metadata when booting from cached configuration', function () {
    $probe = new LocalizationProbe;

    try {
        $probe->run('cache')->mustRun();
        $mutation = $probe->run('invalidate-cache');
        $mutation->mustRun();
        expect(json_decode($mutation->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toBe(['invalid_cache_created' => true]);

        $process = $probe->run('inspect');
        $process->run();

        expect($process->isSuccessful())->toBeFalse();
        expect($process->getOutput() . $process->getErrorOutput())->toContain('Supported locale ar requires a boolean rtl value.');
    } finally {
        $probe->cleanup();
    }
});
