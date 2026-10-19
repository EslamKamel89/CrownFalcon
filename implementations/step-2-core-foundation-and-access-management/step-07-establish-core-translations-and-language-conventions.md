# Step 07 — Establish Core translations and language conventions

Status: instructions only; implementation and verification are pending.

Prerequisite: Steps 01–06 are reviewed and complete. Scope: [Step 07](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-07--establish-core-translations-and-language-conventions) and the [Aureus adoption record](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#aureus-localization-research-and-adoption). Apply the complete files below in order; the developer implements and verifies.

This step adds Aureus-style configuration and package catalogues, with validation of deployment configuration. It does not add a selector, middleware, sessions, user preferences, queue hooks, panel styling, migrations, settings, dependencies, or new tests. Dedicated coverage follows in Step 08 after review.

## 1. Prepare the files

From the host checkout, with the development Docker stack and initialized `.env` available:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
mkdir -p plugins/islamdev/core/resources/lang/en plugins/islamdev/core/resources/lang/ar
```

Inspected installed versions: Laravel 13.30.1, Spatie Package Tools 1.93.3, Filament 5.7.8, Livewire 4.4.3, and Pest 5.1.3. The runtime target is PHP 8.4. Core already has its mandatory provider and Composer namespace; `.env.example` already defines `APP_LOCALE=en` and `APP_FALLBACK_LOCALE=en`. No environment-file, Composer manifest, or lock-file edit is needed.

Confirm `app/LocaleConfiguration.php` and the final class path below do not already exist. Generate the class and relocate it into the existing Localization responsibility:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:class LocaleConfiguration --no-interaction
mv app/LocaleConfiguration.php plugins/islamdev/core/src/Localization/Services/LocaleConfiguration.php
rm plugins/islamdev/core/src/Localization/Services/.gitkeep
rm plugins/islamdev/core/resources/.gitkeep
```

Only the two empty `.gitkeep` files above are deleted. Keep other organizational scaffolds. Complete sections 2–4 before regenerating autoloading or booting the application; intermediate files reference each other.

## 2. Add locale configuration validation

The registry is assembled from a list so repeated identifiers are rejected before PHP can overwrite duplicate associative keys. Its resulting `app.supported_locales` value is the same locale-keyed metadata map used by Aureus. All later consumers read that map; the input list is not another runtime registry. The validator performs no database, session, filesystem, or translation lookup.


**Replace** `plugins/islamdev/core/src/Localization/Services/LocaleConfiguration.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Localization\Services;

use InvalidArgumentException;

final class LocaleConfiguration
{
    /**
     * @param  list<array{locale: string, label: string, native: string, rtl: bool, flag?: string}>  $definitions
     * @return array<string, array{label: string, native: string, rtl: bool, flag?: string}>
     */
    public static function registry(array $definitions): array
    {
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

    public static function validate(mixed $locales, mixed $defaultLocale, mixed $fallbackLocale): void
    {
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

    private static function validateMetadata(string $locale, mixed $metadata): void
    {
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
```


## 3. Configure the supported languages

Keep the existing environment-backed default and fallback values. `rtl` is a strict boolean; display direction will later be derived as `rtl ? 'rtl' : 'ltr'`. Optional `flag` metadata may be added when actual flag assets and a selector exist. Locale directories use Laravel's underscore convention, for example `pt_BR` or `zh_Hant`; HTML language-tag mapping remains Step 13.


**Replace** `config/app.php` with these complete contents:

```php
<?php

use IslamDev\Core\Localization\Services\LocaleConfiguration;

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    'supported_locales' => LocaleConfiguration::registry([
        [
            'locale' => 'en',
            'label' => 'English',
            'native' => 'English',
            'rtl' => false,
        ],
        [
            'locale' => 'ar',
            'label' => 'Arabic',
            'native' => 'العربية',
            'rtl' => true,
        ],
    ]),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache", "array"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
```


## 4. Register Core catalogues and validate each boot

Use the installed Package Tools lifecycle. `bootingPackage()` validates both fresh and cached configuration before resource registration. Keep the shared abstract `PackageServiceProvider` and the single unconditional entry in `bootstrap/providers.php` unchanged.


**Replace** `plugins/islamdev/core/src/CoreServiceProvider.php` with these complete contents:

```php
<?php

namespace IslamDev\Core;

use IslamDev\Core\Localization\Services\LocaleConfiguration;
use Spatie\LaravelPackageTools\Package;

class CoreServiceProvider extends PackageServiceProvider
{
    public const string NAME = 'core';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::NAME)
            ->hasTranslations();
    }

    public function bootingPackage(): void
    {
        $config = $this->app->make('config');

        LocaleConfiguration::validate(
            $config->get('app.supported_locales'),
            $config->get('app.locale'),
            $config->get('app.fallback_locale'),
        );
    }
}
```


## 5. Add Core's initial English and Arabic catalogues

These are the initial shared interface strings and Core validation vocabulary. Add future screen-specific keys under paths matching those screens, such as `filament/pages/profile.php`, only when those screens are introduced. Every shipped key below has both translations. There are no intentionally missing production keys or JSON catalogues.


**Create** `plugins/islamdev/core/resources/lang/en/messages.php` with these complete contents:

```php
<?php

return [
    'welcome' => 'Welcome to :application.',
    'saved' => 'Changes saved successfully.',
];
```


**Create** `plugins/islamdev/core/resources/lang/ar/messages.php` with these complete contents:

```php
<?php

return [
    'welcome' => 'مرحبًا بك في :application.',
    'saved' => 'تم حفظ التغييرات بنجاح.',
];
```


**Create** `plugins/islamdev/core/resources/lang/en/validation.php` with these complete contents:

```php
<?php

return [
    'required' => 'The :attribute field is required.',
    'email' => 'The :attribute field must be a valid email address.',
    'in' => 'The selected :attribute is invalid.',
    'attributes' => [
        'name' => 'name',
        'email' => 'email address',
        'locale' => 'language',
    ],
];
```


**Create** `plugins/islamdev/core/resources/lang/ar/validation.php` with these complete contents:

```php
<?php

return [
    'required' => 'حقل :attribute مطلوب.',
    'email' => 'يجب أن يكون حقل :attribute عنوان بريد إلكتروني صالحًا.',
    'in' => 'قيمة :attribute المحددة غير صالحة.',
    'attributes' => [
        'name' => 'الاسم',
        'email' => 'البريد الإلكتروني',
        'locale' => 'اللغة',
    ],
];
```


Use `__('core::messages.saved')` and `__('core::messages.welcome', ['application' => config('app.name')])` in subsequent Core actions/views. Core validation messages and attributes must be supplied to the validator for the applicable rules, as demonstrated below. Namespaced catalogues do not automatically replace Laravel's global `validation.*` messages. Framework/Filament catalogues remain intact; this step does not claim complete Arabic coverage for third-party UI or every validation rule. Add missing Core rule messages with the actions that need them.

## 6. Regenerate autoloading and format

After all seven PHP files are in place:

```bash
docker compose -f docker-compose.yaml exec -T app composer dump-autoload --dev --optimize --strict-psr --no-interaction
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint config/app.php plugins/islamdev/core/src/CoreServiceProvider.php plugins/islamdev/core/src/Localization/Services/LocaleConfiguration.php plugins/islamdev/core/resources/lang/en/messages.php plugins/islamdev/core/resources/lang/ar/messages.php plugins/islamdev/core/resources/lang/en/validation.php plugins/islamdev/core/resources/lang/ar/validation.php --format agent
git diff --check
```

Expected: autoload and existing Composer scripts succeed; formatting and whitespace checks pass. Explicit paths include new untracked PHP files. Review any unrelated formatter changes separately. No dependency update or asset build is required for these PHP-only catalogues.

## 7. Check startup and translations in an isolated testing project

Keep this host shell open through cleanup. Tests require the existing isolated PostgreSQL/Redis environment, not the host or development databases. Existing Nginx regression requires previously built assets; if they are absent, run `npm ci` and `npm run build` before starting this project.

```bash
core_localization_test_project="crownfalcon-core-localization-$(date +%s)-$$"
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --testsuite=CoreUnit,CoreFeature --fail-on-skipped
```

Expected: the existing eight Core cases pass, including database-denied boot and fresh-process cached boot. No new tests are introduced in this step.

Use `playground.php` for this temporary diagnostic. It runs only in the isolated testing stack because it includes the existing test bootstrap before creating the application. Do not execute this temporary version in the development app container. It checks the actual provider and catalogues; Step 08 will add durable tests.

First preserve your current playground outside the repository. Keep this host shell open until restoration:

```bash
: "${core_localization_test_project:?Set this variable to the isolated testing project started above.}"
core_localization_playground_backup="$(mktemp /tmp/crownfalcon-step07-playground.XXXXXX)"
cp playground.php "$core_localization_playground_backup"
```

**Temporarily replace** `playground.php` with these complete contents:

```php
<?php

use Illuminate\Contracts\Console\Kernel;
use IslamDev\Core\Localization\Services\LocaleConfiguration;

require __DIR__.'/plugins/islamdev/core/tests/bootstrap.php';

$app = require __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$check = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};

$config = $app->make('config');
$translator = $app->make('translator');

if (($argv[1] ?? '') === 'cached') {
    $check($app->configurationIsCached(), 'Expected private cached configuration.');
    $check(array_keys($config->get('app.supported_locales')) === ['en', 'ar'], 'Unexpected cached locale registry.');
    $check($config->get('app.supported_locales.ar.rtl') === true, 'Arabic direction metadata did not survive caching.');
    $check($translator->get('core::messages.saved', [], 'ar') === 'تم حفظ التغييرات بنجاح.', 'Cached Core translation registration failed.');

    echo "Cached configuration and Core translation registration: OK\n";

    return;
}


$check($translator->get('core::messages.saved', [], 'en') === 'Changes saved successfully.', 'English catalogue did not load.');
$check($translator->get('core::messages.saved', [], 'ar') === 'تم حفظ التغييرات بنجاح.', 'Arabic catalogue did not load.');
$check($translator->get('core::messages.welcome', ['application' => 'CrownFalcon'], 'en') === 'Welcome to CrownFalcon.', 'Placeholder replacement failed.');

$originalLocale = $app->getLocale();
$originalFallback = $translator->getFallback();
$originalRegistry = $config->get('app.supported_locales');
$probeFile = 'step07_'.bin2hex(random_bytes(8));
$probeDirectory = $app->basePath('plugins/islamdev/core/resources/lang/fr');
$probePath = $probeDirectory.'/'.$probeFile.'.php';
$createdDirectory = false;

try {
    $app->setLocale('ar');
    $validation = $app->make('validator')->make(
        ['name' => ''],
        ['name' => ['required']],
        ['required' => $translator->get('core::validation.required')],
        $translator->get('core::validation.attributes'),
    );
    $check($validation->fails(), 'Required validation did not fail.');
    $check($validation->errors()->first('name') === 'حقل الاسم مطلوب.', 'Arabic validation message or attribute failed.');

    $locales = $originalRegistry;
    $locales['fr'] = ['label' => 'French', 'native' => 'Français', 'rtl' => false];
    $config->set('app.supported_locales', $locales);
    $config->set('app.fallback_locale', 'ar');
    LocaleConfiguration::validate(
        $locales,
        $config->get('app.locale'),
        $config->get('app.fallback_locale'),
    );

    if (! is_dir($probeDirectory)) {
        $check(mkdir($probeDirectory, 0775, true), 'Could not create temporary French catalogue directory.');
        $createdDirectory = true;
    }

    $check(file_put_contents($probePath, "<?php\nreturn ['message' => 'Bonjour'];\n", LOCK_EX) !== false, 'Could not write temporary catalogue.');
    $translator->setFallback($config->get('app.fallback_locale'));
    $app->setLocale('fr');

    $check($translator->get('core::'.$probeFile.'.message') === 'Bonjour', 'Third-locale resource did not load through the Core namespace.');
    $check($translator->get('core::messages.saved') === 'تم حفظ التغييرات بنجاح.', 'Configured non-English fallback failed for a missing French key.');
    $check($translator->get('core::messages.missing_step07_key') === 'core::messages.missing_step07_key', 'Unknown-key behavior changed.');

    echo "English, Arabic, placeholders, validation, third locale, and Arabic fallback: OK\n";
} finally {
    if (is_file($probePath)) {
        unlink($probePath);
    }

    if ($createdDirectory) {
        rmdir($probeDirectory);
    }

    $config->set('app.supported_locales', $originalRegistry);
    $config->set('app.fallback_locale', $originalFallback);
    $translator->setFallback($originalFallback);
    $app->setLocale($originalLocale);
}
```

The temporary French probe is written only in the testing copy, uses a unique filename, and is removed in `finally`. Runtime configuration and locale are restored afterward. It does not add a French catalogue to the checkout. Namespaced imports must retain their backslashes exactly as shown.

Refresh the testing copy after saving the playground, then execute the file directly:

```bash
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml run --rm tests php playground.php
```

Expected: `English, Arabic, placeholders, validation, third locale, and Arabic fallback: OK` and exit status zero. No inline PHP or shell heredoc is needed. The `cached` argument below reuses this same file in a separate application process. Keep the temporary playground until that check finishes.

Check fail-fast default validation with fresh application boots. These two commands must fail; run them separately and retain their output:

```bash
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=zz tests php artisan about --only=environment --no-interaction
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml run --rm -e APP_FALLBACK_LOCALE=zz tests php artisan about --only=environment --no-interaction
```

Expected: nonzero status and respectively `app.locale must reference an enabled locale in app.supported_locales.` and `app.fallback_locale must reference an enabled locale in app.supported_locales.`. An unrelated database/boot error is not acceptance evidence. The ordinary testing project environment stays unchanged.

## 8. Verify cached configuration, regressions, and cleanup

Use a private configuration-cache path so the unchanged test guard's prohibition on `bootstrap/cache/config.php` remains intact:

```bash
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml run --rm -e APP_CONFIG_CACHE=/work/core-localization-step07-config.php tests php artisan config:cache --no-interaction
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml run --rm -e APP_CONFIG_CACHE=/work/core-localization-step07-config.php tests php playground.php cached
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml run --rm -e APP_CONFIG_CACHE=/work/core-localization-step07-config.php tests php artisan config:clear --no-interaction
```

Expected: the cache command succeeds, a separate process prints `...: OK`, and the private cache is removed. Configuration caches contain resolved arrays, not closures or service objects. As with all Laravel cached configuration, later environment edits take effect after rebuilding that cache.

Restore the original playground before running regressions. Use the same restoration commands if either diagnostic fails; preserve failure output first. This restores the exact version backed up above, including your pre-existing edits, rather than resetting it to Git:

```bash
: "${core_localization_playground_backup:?Use the backup path created above.}"
cp "$core_localization_playground_backup" playground.php && cmp playground.php "$core_localization_playground_backup" && rm "$core_localization_playground_backup" && unset core_localization_playground_backup
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
```

Expected: `cmp` succeeds silently. Keep the backup if restoration fails; remove it only after confirming the files match. The refreshed testing copy now also contains the original playground.

Run existing platform configuration checks, then the complete suite:

```bash
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact tests/Feature/TenantInfrastructure/Platform/ConfigurationContractTest.php tests/Unit/TenantInfrastructure/Platform/TestEnvironmentTest.php --fail-on-skipped
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml run --rm tests php artisan test --compact --fail-on-skipped
git diff --check
git status --short
```

Expected: existing focused/root/full coverage passes without skips. Record actual counts rather than assuming the historical baseline. No browser change is expected; rendered direction and selectors remain later steps.

If code changes after starting this project, refresh its copied source before rerunning checks:

```bash
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
```

On successful verification, delete only this disposable project's containers and volumes:

```bash
docker compose -p "$core_localization_test_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

On failure, retain this project's name, output, and volumes for diagnosis. The cleanup command above destroys only its isolated testing data. Never reset development databases or remove development volumes. A failed private-cache probe can be cleaned with the same private-path `config:clear` command; destroying this project's volumes also removes its cache and any interrupted temporary catalogue.

If malformed locale configuration prevents Artisan from starting, correct the registry/default/fallback first. For a stale default development configuration cache that prevents startup, remove only `bootstrap/cache/config.php` in the development app container with `docker compose -f docker-compose.yaml exec -T app rm -f bootstrap/cache/config.php`, then regenerate autoloading. Do not weaken validation or copy invalid settings into the test guard. No shared deployment or production cache is touched by this guide.

## 9. Review handoff

Provide the complete diff, including all new application files and the two `.gitkeep` deletions (the temporary playground diagnostic must be restored), Composer/Pint results, immediate translation/validation/third-locale output, both expected invalid-environment failures, cached-config output, and focused/full-suite results. Do not send credentials or `.env` contents.

Acceptance requires a validated Aureus-shaped registry, both package-owned catalogues, Core provider registration independent of optional state, working configured fallback, and unchanged existing regression behavior. Step 07 is accepted only after review of implementation and evidence; the pair remains incomplete until Step 08. Do not change progress tracking or generate the next file while implementing this guide.

## Sources and adaptation

Inspected Aureus revision: `44862a7d7d373ca4a37ab887e1c7fe50ff04caf7`.

- [Aureus locale configuration](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/config/app.php): adopt the registry metadata and environment-backed defaults; the duplicate-safe assembly and strict validation fulfill CrownFalcon's approved additional requirements.
- [Aureus shared package provider](https://github.com/aureuserp/aureuserp/blob/44862a7d7d373ca4a37ab887e1c7fe50ff04caf7/plugins/webkul/plugin-manager/src/PackageServiceProvider.php) and [resources documentation](https://devdocs.aureuserp.com/master/plugins/resources.html): adopt package catalogue ownership, namespaces, and `hasTranslations()`; use installed Spatie hooks instead of upstream lifecycle overrides.
- [Laravel 13 localization](https://laravel.com/docs/13.x/localization): environment-backed locale/fallback, PHP catalogue organization, placeholders, and regional directory conventions. [Laravel 13 validation](https://laravel.com/docs/13.x/validation#custom-error-messages): pass applicable custom messages and translated attributes through the validator's supported arguments.
- Installed Package Tools 1.93.3 `PackageServiceProvider::boot()` and `Concerns/PackageServiceProvider/ProcessTranslations.php` were inspected because Boost `search-docs` was unavailable. They confirm `bootingPackage()` precedes translation loading and that `hasTranslations()` loads package PHP/JSON resources and supports application vendor overrides.

Commands here are instructions, not evidence that application changes have been applied or tests have passed.
