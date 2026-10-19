<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\Localization\Services\LocaleConfiguration;

// require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/plugins/islamdev/core/tests/bootstrap.php';

$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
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
$probeFile = 'step07_' . bin2hex(random_bytes(8));
$probeDirectory = $app->basePath('plugins/islamdev/core/resources/lang/fr');
$probePath = $probeDirectory . '/' . $probeFile . '.php';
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

    $check($translator->get('core::' . $probeFile . '.message') === 'Bonjour', 'Third-locale resource did not load through the Core namespace.');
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
//

/*
* main app run command
docker-compose exec app php playground.php
* test environment
docker compose -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -f docker-compose.testing.yaml run --rm tests php playground.php
docker compose -f docker-compose.testing.yaml down --volumes --remove-orphans
* tail the logs for the main app
docker-compose exec app tail -f storage/logs/laravel.log

*/
