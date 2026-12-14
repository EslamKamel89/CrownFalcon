# Step 08 — Test translation loading and fallback

Status: instructions only; implementation and verification are pending.

Prerequisite: Step 07 is reviewed and accepted. Scope: [Step 08](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-08--test-translation-loading-and-fallback). Follow the [shared workflow](../../docs/my%20ai%20assisted%20workflow.md). Create only the six package-owned files below. No production code, configuration, dependency, existing test, tracking file, or playground changes are needed.

The checkout implements the duplicate-safe registry builder, strict configuration validation, `CoreServiceProvider::bootingPackage()`, and English/Arabic namespaced catalogues. Existing Core bootstrap/loader coverage remains intact. Step 07 introduced no pluralized strings; there is no pluralization case to add. Locale preferences, request/worker restoration, and rendered direction remain later steps.

## 1. Prepare test locations

Run from the host checkout with the development stack and initialized `.env` available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
mkdir -p plugins/islamdev/core/tests/Unit/Localization/Services plugins/islamdev/core/tests/Feature/Localization plugins/islamdev/core/tests/Fixtures/Localization/lang/vendor/core/pt_BR
```

Inspected versions: Laravel 13.30.1, Pest 5.1.3, Package Tools 1.93.3, Symfony Process supplied by the existing lock, and PHP 8.4 as the application runtime target. Core test autoloading, PHPUnit discovery, and the Core Feature base binding already exist. Unit cases remain framework-free; Feature cases inherit the existing isolated database safety/setup convention. Do not add database-reset traits.

Confirm all temporary generator paths and final destinations below are absent. Generate and relocate immediately:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:class LocalizationProbe --no-interaction
mv app/LocalizationProbe.php plugins/islamdev/core/tests/Helpers/LocalizationProbe.php
docker compose -f docker-compose.yaml exec -T app php artisan make:test LocaleConfigurationTest --pest --unit --no-interaction
mv tests/Unit/LocaleConfigurationTest.php plugins/islamdev/core/tests/Unit/Localization/Services/LocaleConfigurationTest.php
docker compose -f docker-compose.yaml exec -T app php artisan make:test CoreTranslationsTest --pest --no-interaction
mv tests/Feature/CoreTranslationsTest.php plugins/islamdev/core/tests/Feature/Localization/CoreTranslationsTest.php
docker compose -f docker-compose.yaml exec -T app php artisan make:test LocalizationBootstrapTest --pest --no-interaction
mv tests/Feature/LocalizationBootstrapTest.php plugins/islamdev/core/tests/Feature/Localization/LocalizationBootstrapTest.php
```

The executable fixture below is permanent test support, like the existing loader fixture, not a temporary diagnostic. No `playground.php` check is needed because Pest owns the verification.

## 2. Add a third-locale catalogue fixture

The fixture supplies a regional third language through Laravel's supported package-translation override path. It does not replace the `core` namespace registration or modify production catalogue directories. Its intentionally absent `saved` key exercises fallback to the actual Arabic Core catalogue.


**Create** `plugins/islamdev/core/tests/Fixtures/Localization/lang/vendor/core/pt_BR/messages.php` with these complete contents:

```php
<?php

return [
    'welcome' => 'Olá, :application.',
];
```


## 3. Add bounded subprocess support

Each probe owns private caches under `/work/core-localization-*`, supplies deterministic locale defaults, and executes through the unchanged safety bootstrap. Tests clean those caches in `finally`. Cache creation and consumption run in different PHP processes. The child denies database-manager connections before provider registration, making successful translation boot independent of database-backed optional/user/settings state. As with existing loader tests, this guard does not claim to intercept arbitrary direct PDO access.


**Replace** `plugins/islamdev/core/tests/Helpers/LocalizationProbe.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Symfony\Component\Process\Process;

final class LocalizationProbe
{
    private string $directory;

    public function __construct()
    {
        $this->directory = '/work/core-localization-'.bin2hex(random_bytes(12));

        if (! mkdir($this->directory, 0700)) {
            throw new RuntimeException('Could not create private localization caches.');
        }
    }

    /** @param array<string, string> $environment */
    public function run(string $mode, array $environment = []): Process
    {
        $process = new Process(
            [PHP_BINARY, base_path('plugins/islamdev/core/tests/Helpers/localization-boot.php'), $mode],
            base_path(),
            array_replace([
                'APP_LOCALE' => 'ar',
                'APP_FALLBACK_LOCALE' => 'ar',
            ], $environment, [
                'APP_CONFIG_CACHE' => $this->directory.'/config.php',
                'APP_SERVICES_CACHE' => $this->directory.'/services.php',
                'APP_PACKAGES_CACHE' => $this->directory.'/packages.php',
                'APP_ROUTES_CACHE' => $this->directory.'/routes.php',
                'APP_EVENTS_CACHE' => $this->directory.'/events.php',
            ]),
        );
        $process->setTimeout(30);

        return $process;
    }

    public function cleanup(): void
    {
        if (! (new Filesystem)->deleteDirectory($this->directory)) {
            throw new RuntimeException('Could not remove private localization caches.');
        }
    }
}
```


**Create** `plugins/islamdev/core/tests/Helpers/localization-boot.php` with these complete contents:

```php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;

require dirname(__DIR__).'/bootstrap.php';

$mode = $argv[1] ?? '';
$cachePath = getenv('APP_CONFIG_CACHE');

if (! in_array($mode, ['inspect', 'cache', 'invalidate-cache'], true)
    || ! is_string($cachePath)
    || preg_match('#\A/work/core-localization-[a-f0-9]{24}/config\.php\z#', $cachePath) !== 1
    || ! is_dir(dirname($cachePath))) {
    throw new RuntimeException('Invalid localization probe mode or private cache path.');
}

if ($mode === 'invalidate-cache') {
    if (! is_file($cachePath)) {
        throw new RuntimeException('Expected private cached configuration.');
    }

    $configuration = require $cachePath;
    $configuration['app']['supported_locales']['ar']['rtl'] = 'rtl';

    if (file_put_contents($cachePath, '<?php return '.var_export($configuration, true).';', LOCK_EX) === false) {
        throw new RuntimeException('Could not write invalid private cache fixture.');
    }

    echo json_encode(['invalid_cache_created' => true], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

$app = require dirname(__DIR__, 5).'/bootstrap/app.php';

$app->beforeBootstrapping(RegisterProviders::class, function (Application $application): void {
    $guard = function (DatabaseManager $database) use ($application): void {
        $drivers = array_unique(array_column($application->make('config')->get('database.connections'), 'driver'));

        foreach ($drivers as $driver) {
            $database->extend($driver, function (array $configuration, string $name): never {
                throw new RuntimeException("Localization boot attempted database access through {$name}.");
            });
        }
    };

    $application->resolving('db', $guard);

    if ($application->resolved('db')) {
        $guard($application->make('db'));
    }
});

$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if ($mode === 'cache') {
    if ($kernel->call('config:cache', ['--no-interaction' => true]) !== 0 || ! is_file($cachePath)) {
        throw new RuntimeException('Private localization configuration cache failed: '.$kernel->output());
    }

    echo json_encode(['cache_created' => true], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

$config = $app->make('config');
$translator = $app->make('translator');

echo json_encode([
    'cached' => $app->configurationIsCached(),
    'locale' => $app->getLocale(),
    'fallback' => $translator->getFallback(),
    'locales' => array_keys($config->get('app.supported_locales')),
    'arabic_rtl' => $config->get('app.supported_locales.ar.rtl'),
    'saved' => $translator->get('core::messages.saved'),
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL;
```


## 4. Cover configuration decisions without booting Laravel

The valid case uses a regional identifier and a non-Arabic RTL language. Metadata and input datasets cover the validator's decision branches. Configuration errors remain developer-facing exceptions, not translated interface messages.


**Replace** `plugins/islamdev/core/tests/Unit/Localization/Services/LocaleConfigurationTest.php` with these complete contents:

```php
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

    expect(fn () => LocaleConfiguration::registry([$definition, $definition]))
        ->toThrow(InvalidArgumentException::class, 'Duplicate supported locale identifier: en.');
});

it('rejects invalid registry definitions', function (array $definitions, string $message) {
    expect(fn () => LocaleConfiguration::registry($definitions))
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
    expect(fn () => LocaleConfiguration::validate($registry, 'en', 'en'))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'null registry' => [null, 'app.supported_locales must be a non-empty locale registry.'],
    'string registry' => ['en', 'app.supported_locales must be a non-empty locale registry.'],
    'empty registry' => [[], 'app.supported_locales must be a non-empty locale registry.'],
    'numeric identifier' => [[0 => []], 'Supported locale identifiers must be strings.'],
]);

it('rejects invalid locale metadata', function (string $locale, mixed $metadata, string $message) {
    expect(fn () => LocaleConfiguration::validate([$locale => $metadata], $locale, $locale))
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
        $cases['missing '.$field] = ['en', $missing, $message];

        foreach (['null' => null, 'empty' => '', 'whitespace' => ' ', 'integer' => 7] as $name => $value) {
            $cases[$name.' '.$field] = ['en', array_replace($valid, [$field => $value]), $message];
        }
    }

    $missingRtl = $valid;
    unset($missingRtl['rtl']);
    $cases['missing rtl'] = ['en', $missingRtl, 'Supported locale en requires a boolean rtl value.'];

    foreach (['string' => 'false', 'integer' => 0, 'null' => null] as $name => $value) {
        $cases[$name.' rtl'] = ['en', array_replace($valid, ['rtl' => $value]), 'Supported locale en requires a boolean rtl value.'];
    }

    foreach (['empty' => '', 'whitespace' => ' ', 'integer' => 7, 'null' => null] as $name => $value) {
        $cases[$name.' flag'] = ['en', array_replace($valid, ['flag' => $value]), 'The optional flag for supported locale en must be a non-empty string.'];
    }

    return $cases;
});

it('rejects defaults and fallbacks that do not name enabled locales', function (mixed $default, mixed $fallback, string $message) {
    $registry = ['en' => ['label' => 'English', 'native' => 'English', 'rtl' => false]];

    expect(fn () => LocaleConfiguration::validate($registry, $default, $fallback))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'unknown default' => ['zz', 'en', 'app.locale must reference an enabled locale in app.supported_locales.'],
    'null default' => [null, 'en', 'app.locale must reference an enabled locale in app.supported_locales.'],
    'unknown fallback' => ['en', 'zz', 'app.fallback_locale must reference an enabled locale in app.supported_locales.'],
    'null fallback' => ['en', null, 'app.fallback_locale must reference an enabled locale in app.supported_locales.'],
]);
```


## 5. Exercise actual Core translation resources and validation

Use the actual provider namespace; never register `core` in these tests to compensate for a missing production `hasTranslations()`. The third-locale fixture is an additional application translation path, not a replacement namespace. Each Feature case receives a fresh application through the existing base. The cases that change translator/configuration state restore it explicitly.


**Replace** `plugins/islamdev/core/tests/Feature/Localization/CoreTranslationsTest.php` with these complete contents:

```php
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
        $paths = array_map(static fn ($file): string => $file->getRelativePathname(), $files->allFiles($directory));
        sort($paths);

        return $paths;
    };
    $englishPaths = $relativePaths($root.'/en');

    expect($englishPaths)->not->toBeEmpty();
    expect($relativePaths($root.'/ar'))->toBe($englishPaths);

    foreach ($englishPaths as $path) {
        $english = Arr::dot(require $root.'/en/'.$path);
        $arabic = Arr::dot(require $root.'/ar/'.$path);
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
```


## 6. Verify provider wiring in fresh processes and cached configuration

Unit cases own the configuration rejection matrix. These integration cases prove the provider actually enforces defaults/fallbacks during startup and revalidates a deliberately malformed private cached registry. The invalid cache is disposable test input; the shared configuration cache is never written. The internal fresh application used by `config:cache` does not inherit the outer database guard; only successful inspection processes are claimed to be guarded.


**Replace** `plugins/islamdev/core/tests/Feature/Localization/LocalizationBootstrapTest.php` with these complete contents:

```php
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
        expect($process->getOutput().$process->getErrorOutput())->toContain($message);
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
        expect($process->getOutput().$process->getErrorOutput())->toContain('Supported locale ar requires a boolean rtl value.');
    } finally {
        $probe->cleanup();
    }
});
```


## 7. Format and run the focused cases

Regenerate the autoloader after all helper/test files have been saved, then format the changed PHP, including initially untracked files:

```bash
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --dev --optimize --strict-psr --no-interaction
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint plugins/islamdev/core/tests/Helpers/LocalizationProbe.php plugins/islamdev/core/tests/Helpers/localization-boot.php plugins/islamdev/core/tests/Unit/Localization plugins/islamdev/core/tests/Feature/Localization plugins/islamdev/core/tests/Fixtures/Localization --format agent
git diff --check
```

Expected: namespace/autoload checks and existing Composer scripts pass, and formatting succeeds. Preserve unrelated developer edits. Root test discovery and existing loader expectations do not need to change: the existing discovery test counts its named classes, not the total number of tests.

Run serially in a fresh isolated project, with the host shell kept open through cleanup. If existing infrastructure assets are absent, run `npm ci` and `npm run build` first.

```bash
core_translation_test_project="crownfalcon-core-translations-$(date +%s)-$$"
: "${core_translation_test_project:?Testing project must be set}"
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Unit/Localization/Services/LocaleConfigurationTest.php --fail-on-skipped
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/Localization/CoreTranslationsTest.php --fail-on-skipped
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Feature/Localization/LocalizationBootstrapTest.php --fail-on-skipped
```

Expected: each focused file passes without skips. Capture actual dataset/test/assertion counts. Failed-boot scenarios are passing tests only when they reject the intended configuration with its expected message; a missing class, syntax error, or unrelated database failure must not be accepted instead.

Rerun a test after any change to it. Containers use copied source, so refresh after saving fixes:

```bash
: "${core_translation_test_project:?Testing project must be set}"
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact plugins/islamdev/core/tests/Unit/Localization plugins/islamdev/core/tests/Feature/Localization --fail-on-skipped
```

Do not run these tests on the host or against development data, disable safety checks, or add skips to make them pass. No temporary PHP commands or playground replacement are required.

## 8. Run regression and clean up

After the new focused files pass, run the existing Core suites and then the complete suite:

```bash
: "${core_translation_test_project:?Testing project must be set}"
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreUnit,CoreFeature --fail-on-skipped
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
git diff --check
git status --short
```

Expected: new tests, the existing eight Core cases, and all root regression pass without skips. Keep actual results; historical suite counts are not expected current measurements. No manual browser check is required because this step adds no visible UI.

After success, remove only this disposable project's containers and volumes:

```bash
: "${core_translation_test_project:?Testing project must be set}"
docker compose -p "$core_translation_test_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

Each probe cleans its own unique cache directory in `finally`, including expected failure paths. If a process is forcibly interrupted, retain the project name/output for diagnosis; eventual removal of this project's volumes removes abandoned probe caches. The cleanup command destroys isolated testing data only. Never remove development volumes or reset development databases.

## 9. Provide review evidence

Send the complete six-file diff, Composer/Pint output, the three focused results, the existing Core regression result, and complete suite output. Include subprocess stdout/stderr if a failure needs diagnosis; omit secrets and environment-file contents.

Acceptance requires meaningful production catalogue loading through the actual provider, both shipped languages, placeholders, applicable validation rules/attributes, matching non-empty Core catalogue keys, third regional locale support, non-English fallback, explicit registry rejection behavior, fresh-process cached boot, and validation of malformed cached metadata. No production catalogue is deliberately made incomplete. No pluralization, preference-resolution, worker-isolation, or visual-direction capability is claimed by these tests.

Wait for review and passing evidence before marking the Steps 07–08 pair complete or generating Step 09. Do not update tracking while applying this file.

## Sources and limits

- Aureus localization reference remains revision `44862a7d7d373ca4a37ab887e1c7fe50ff04caf7`; see the [recorded findings](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#aureus-localization-research-and-adoption) and [official resource organization](https://devdocs.aureuserp.com/master/plugins/resources.html). Tests protect CrownFalcon's actual adaptation rather than importing ERP installation helpers.
- [Pest datasets](https://pestphp.com/docs/datasets), [expectations](https://pestphp.com/docs/expectations), and [exceptions](https://pestphp.com/docs/exceptions) were consulted for the installed Pest 5 style.
- [Laravel 13 localization](https://laravel.com/docs/13.x/localization) describes fallback and package overrides. Installed `TranslationServiceProvider`, `FileLoader::addPath()`, `Translator`, and `ConfigCacheCommand` were inspected to confirm the APIs and fresh-application cache behavior because Boost `search-docs` is unavailable.

This guide creates instructions only. Its expected results are not evidence that the proposed tests were applied or executed.
