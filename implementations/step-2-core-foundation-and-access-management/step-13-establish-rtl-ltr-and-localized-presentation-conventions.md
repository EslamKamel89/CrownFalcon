# Step 13 — Establish RTL/LTR and localized presentation conventions

Status: instructions only; implementation and verification pending.

Prerequisite: Step 12 completed. Scope: [Step 13](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-13--establish-rtlltr-and-localized-presentation-conventions). Follow the [shared workflow](../../docs/my%20ai%20assisted%20workflow.md). Apply this guide manually; it does not advance tracking files. Permanent new coverage belongs to Step 14.

## 1. Scope and preparation

Keep Core ownership, the existing selector's full-page query navigation, and all session/authentication/tenancy boundaries. Add two presentation services and four reusable include partials; replace the provider, selector, and three existing layouts. No dependencies, middleware order, database schema, user preferences, currency policy, testing routes, or existing tests change.

Inspected Laravel 13.30.1, Filament 5.7.8, Livewire 4.4.3, and Tailwind 4. Boost search-docs is unavailable; the installed Application::setLocale, Translator::load/addLines, Number::format, and Filament base layout were inspected. References: [Carbon instance localization](https://carbon.nesbot.com/guide/getting-started/localization.html), [Tailwind logical margins](https://tailwindcss.com/docs/margin).

Aureus reference revision: `8f6e1079fa14ff3178a078c50aea856bfc1d00a5`. Its [trait](https://github.com/aureuserp/aureuserp/blob/8f6e1079fa14ff3178a078c50aea856bfc1d00a5/plugins/webkul/support/src/Traits/HasRtlSupport.php) derives direction from metadata, exposes Blade conveniences, and hooks [document JavaScript](https://github.com/aureuserp/aureuserp/blob/8f6e1079fa14ff3178a078c50aea856bfc1d00a5/plugins/webkul/support/resources/views/rtl/script.blade.php) and [RTL CSS](https://github.com/aureuserp/aureuserp/blob/8f6e1079fa14ff3178a078c50aea856bfc1d00a5/plugins/webkul/support/resources/views/rtl/styles.blade.php) into Filament. CrownFalcon renders attributes server-side and uses Filament's native RTL support. Its [money helper](https://github.com/aureuserp/aureuserp/blob/8f6e1079fa14ff3178a078c50aea856bfc1d00a5/plugins/webkul/support/src/helpers.php) forces English currency display for RTL; do not adopt that as the generic number policy.

Run from the host checkout with the existing development stack running:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php -m
docker compose -f docker-compose.yaml exec -T app php artisan make:class --help --no-interaction
```

Confirm `intl` is present (already built into the project PHP image). Preserve existing changes. Confirm the two new class paths and four new partial paths below do not already exist. Generate classes, move them into the existing Core services directory, then replace their generated contents:

```bash
docker compose -f docker-compose.yaml exec -T app php artisan make:class LocalePresentation --no-interaction
mv app/LocalePresentation.php plugins/islamdev/core/src/Localization/Services/LocalePresentation.php
docker compose -f docker-compose.yaml exec -T app php artisan make:class FilamentLocaleDirection --no-interaction
mv app/FilamentLocaleDirection.php plugins/islamdev/core/src/Localization/Services/FilamentLocaleDirection.php
```

Apply all files before restarting workers or verifying. No new asset pipeline is needed: the selector below uses semantic HTML and native direction, so it works in both the application and Filament without importing application CSS into the panel.


**Create** `plugins/islamdev/core/src/Localization/Services/LocalePresentation.php` with these complete contents:

```php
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

        $formatted = Number::format($value, precision: $precision, locale: $this->locale($locale));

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
```


Numbers use the requested locale's ICU conventions; no forced Western digits. Dates are Gregorian, with localized month names, a four-digit year, and 24-hour time. These methods display instants in `config('app.timezone')` (currently UTC), copying the supplied object. They accept typed date objects, not ambiguous user-entered strings. Date-only domain fields must retain their calendar date and should not be treated as timezone-convertible instants.


**Create** `plugins/islamdev/core/src/Localization/Services/FilamentLocaleDirection.php` with these complete contents:

```php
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
```


Load the original catalogue first: adding a line to an unloaded group would make Laravel consider that group loaded and suppress its other translations. Only direction is overridden. The bridge is refreshed on every locale change, including nested restoration and queue resets; it stores no captured active locale and creates no vendor overrides.


**Replace** `plugins/islamdev/core/src/CoreServiceProvider.php` with these complete contents:

```php
<?php

namespace IslamDev\Core;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Foundation\Events\LocaleUpdated;
use IslamDev\Core\Localization\Services\FilamentLocaleDirection;
use IslamDev\Core\Localization\Services\LocaleConfiguration;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Override;
use Spatie\LaravelPackageTools\Package;

class CoreServiceProvider extends PackageServiceProvider {
    public const string NAME = 'core';

    public function configurePackage(Package $package): void {
        $package->name(self::NAME)->hasTranslations()->hasViews();
    }

    #[Override]
    public function packageRegistered(): void {
        parent::packageRegistered();

        $this->app->singleton(LocaleContext::class, fn(): LocaleContext => new LocaleContext(
            $this->app,
            $this->app->make(LocaleResolver::class),
            config('app.locale'),
        ));
    }

    #[Override]
    public function bootingPackage(): void {
        parent::bootingPackage();

        LocaleConfiguration::validate(
            config('app.supported_locales'),
            config('app.locale'),
            config('app.fallback_locale'),
        );

        $this->app->make(LocaleContext::class);

        $this->app['events']->listen(LocaleUpdated::class, function (LocaleUpdated $event): void {
            $this->app->make(FilamentLocaleDirection::class)->synchronize($event->locale);
        });

        $this->app->make(FilamentLocaleDirection::class)->synchronize($this->app->getLocale());

        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn(): string => view('core::components.presentation-styles')->render(),
        );
    }
}
```


**Create** `plugins/islamdev/core/resources/views/components/presentation-styles.blade.php` with these complete contents:

```blade
<style>
    input[type="email"], input[type="url"], input[type="tel"] {
        direction: ltr;
        text-align: start;
    }
</style>
```

This is the only shared CSS adjustment: technical inputs retain LTR text in every document direction. The same partial is registered once for Filament and included once in each application layout. Other layout behavior stays native.

**Create** `plugins/islamdev/core/resources/views/components/document-attributes.blade.php` with these complete contents:

```blade
@inject('presentation', 'IslamDev\Core\Localization\Services\LocalePresentation')
lang="{{ $presentation->languageTag() }}" dir="{{ $presentation->direction() }}"
```


**Create** `plugins/islamdev/core/resources/views/components/localized-number.blade.php` with these complete contents:

```blade
@inject('presentation', 'IslamDev\Core\Localization\Services\LocalePresentation')
<bdi>{{ $presentation->number($value, $precision ?? 2, $locale ?? null) }}</bdi>
```


**Create** `plugins/islamdev/core/resources/views/components/localized-date.blade.php` with these complete contents:

```blade
@inject('presentation', 'IslamDev\Core\Localization\Services\LocalePresentation')
<time datetime="{{ $value->format(DateTimeInterface::ATOM) }}"><bdi>{{ ($withTime ?? false) ? $presentation->dateTime($value, $locale ?? null) : $presentation->date($value, $locale ?? null) }}</bdi></time>
```


**Replace** `plugins/islamdev/core/resources/views/components/language-switcher.blade.php` with these complete contents:

```blade
@inject('presentation', 'IslamDev\Core\Localization\Services\LocalePresentation')
@php
    $locales = config('app.supported_locales');
    $currentLocale = app()->getLocale();
@endphp

<nav wire:ignore aria-label="{{ __('core::messages.language') }}">
    <span>{{ __('core::messages.language') }}</span>
    <ul>
        @foreach ($locales as $code => $metadata)
            <li>
                <a
                    href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}"
                    lang="{{ $presentation->languageTag($code) }}"
                    dir="{{ $presentation->direction($code) }}"
                    @if ($currentLocale === $code) aria-current="true" @endif
                ><bdi>{{ $metadata['native'] }}</bdi></a>
            </li>
        @endforeach
    </ul>
</nav>
```


**Replace** `resources/views/layouts/app.blade.php` with these complete contents:

```blade
<!DOCTYPE html>
<html @include('core::components.document-attributes')>

<head>
    <meta charset="utf-8">
    @include('core::components.presentation-styles')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ $title ?? config('app.name') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @livewireStyles
</head>

<body>
    {{ $slot }}

    @livewireScripts
</body>

</html>
```


**Replace** `resources/views/tenant/home.blade.php` with these complete contents:

```blade
<!DOCTYPE html>
<html @include('core::components.document-attributes')>

<head>
    <meta charset="utf-8">
    @include('core::components.presentation-styles')
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $label }} — CrownFalcon</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <main>
        @include('core::components.language-switcher')
        <h1><bdi>{{ $label }}</bdi></h1>
        <p>{{ __('core::messages.tenant_id', ['id' => '']) }} <bdi dir="ltr">{{ $tenantId }}</bdi></p>
        <p>{{ __('core::messages.tenant_connected') }}</p>
    </main>
</body>

</html>
```


**Replace** `plugins/islamdev/core/resources/views/localization/platform-home.blade.php` with these complete contents:

```blade
<!DOCTYPE html>
<html @include('core::components.document-attributes')>

<head>
    <meta charset="utf-8">
    @include('core::components.presentation-styles')
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
</head>

<body>
    <main>
        @include('core::components.language-switcher')
        <h1>{{ __('core::messages.platform_home') }}</h1>
        <p>{{ __('core::messages.welcome', ['application' => config('app.name')]) }}</p>
    </main>
</body>

</html>
```


## 2. Shared presentation conventions

Use the document-attributes partial on every future application document. Filament already emits its document attributes and now reads the synchronized metadata direction; do not publish its layout or add a second JavaScript direction source. Existing panel hooks continue using the same real selector. Future panels must retain Core's provider and locale middleware.

Use these partials wherever actual numeric or timestamp data is displayed; do not add sample amounts or dates to production home pages. Pass all values explicitly:

```blade
@include('core::components.localized-number', ['value' => $amount, 'precision' => 2])
@include('core::components.localized-date', ['value' => $createdAt, 'withTime' => true])
```

For Filament numeric/date columns, use `formatStateUsing()` calling the same service with the raw numeric value or model-cast date; keep sorting/filtering and persisted state on the original values. Do not pass already-formatted text into the formatter. No management resource exists yet to modify here.

- Navigation, forms, and tables inherit document direction. Use `text-start`, `ps-*`, `pe-*`, `ms-*`, `me-*`, and `gap-*` in application Tailwind templates. A normal flex row follows document direction; avoid adding `flex-row-reverse` solely for RTL. Use Filament's native components and logical alignment before adding CSS overrides. If package templates later use Tailwind utilities, add their paths to the relevant build's source scanning then; this step adds none.
- Mirror only directional arrows/back-next affordances, using metadata direction. Do not mirror logos, status icons, or every SVG.
- Wrap free-text names in `<bdi>`; wrap machine identifiers, emails, URLs, telephone values, and technical snippets in `<bdi dir="ltr">`. Set `dir="ltr"` on technical input controls; ordinary prose controls inherit document direction. Prefer `text-align: start` to physical right/left alignment.
- Translate UI labels, actions, and validation using functional Core keys. Existing Filament login labels/actions use its catalogue. Core-specific validation uses `core::validation` messages and attributes; do not replace Laravel's entire validation catalogue. Keep user content escaped. Do not insert unescaped translated HTML to solve bidirectional text.
- Forms submit canonical values: numeric controls use validated machine decimals, dates use explicit validated `Y-m-d` or offset-bearing timestamps as appropriate. Localized display strings must never be stored or parsed implicitly. Preserve database timestamps and queue/scheduling semantics.
- Keep browser focus order in DOM order and test it with the keyboard. Use locally available font fallbacks; do not add Aureus's remote Cairo font or impose Arabic typography on every RTL language.

## 3. Immediate verification

Run formatting and clear compiled views on the development stack. Rebuild the existing assets only if absent or stale; there are no CSS/JS source changes in this step.

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app php artisan view:clear --no-interaction
npm run build
```

Use the isolated test stack, not development databases. Keep this shell through cleanup. The project variable must match the fixed test stack name:

```bash
locale_step13_project=crownfalcon-tests
docker compose -p "$locale_step13_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$locale_step13_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$locale_step13_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact --testsuite=CoreUnit,CoreFeature --fail-on-skipped
docker compose -p "$locale_step13_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact tests/Feature/TenantInfrastructure/Routing tests/Feature/TenantInfrastructure/Isolation tests/Feature/TenantInfrastructure/Queues --fail-on-skipped
```

Expected: existing Core and tenant regressions pass, including the real reused-worker lifecycle cases. The tests service uses the copied checkout initialized at stack startup; after changing source during verification, run the following before rerunning:

```bash
docker compose -p "$locale_step13_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
```

 Do not interpret stale-copy passes as evidence for revised code.

Run this immediate presentation check in a fresh isolated tests container. It uses no database fixtures, performs no persisted writes, and restores its temporary registry in `finally`. This is an inline check for behavior not yet covered by permanent Step 14 tests:

```bash
docker compose -p "$locale_step13_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan tinker --execute '
$p = app(\IslamDev\Core\Localization\Services\LocalePresentation::class);
$c = app(\IslamDev\Core\Localization\Services\LocaleContext::class);
$registry = config("app.supported_locales");
$check = function (bool $ok): void { if (! $ok) { throw new \RuntimeException("Step 13 check failed."); } };
try {
    $date = new \DateTimeImmutable("2026-10-25T15:30:00+02:00");
    $before = $date->format(DATE_ATOM);
    foreach (["en" => "ltr", "ar" => "rtl"] as $locale => $direction) {
        $c->run($locale, function () use ($p, $check, $direction, $date): void {
            $check($p->direction() === $direction);
            $check(__("filament-panels::layout.direction") === $direction);
            $check(__("filament-panels::layout.actions.logout.label") !== "filament-panels::layout.actions.logout.label");
            $check(str_contains(view("core::components.document-attributes")->render(), "dir=\"".$direction."\""));
            $check($p->number(1234.5) !== "");
            $check(str_contains($p->dateTime($date), "13:30"));
            $check(str_contains(view("core::components.localized-number", ["value" => 1234.5])->render(), "<bdi>"));
            $check(str_contains(view("core::components.localized-date", ["value" => $date])->render(), "<time"));
        });
    }
    $extra = $registry;
    $extra["fa"] = ["label" => "Persian", "native" => "فارسی", "rtl" => true];
    $extra["pt_BR"] = ["label" => "Portuguese (Brazil)", "native" => "Português (Brasil)", "rtl" => false];
    config(["app.supported_locales" => $extra]);
    $c->run("fa", function () use ($p, $check): void {
        $check($p->direction() === "rtl");
        $check(__("filament-panels::layout.direction") === "rtl");
    });
    $check($p->languageTag("pt_BR") === "pt-BR");
    $check($date->format(DATE_ATOM) === $before);
    $check(app()->getLocale() === "en");
    $check(app("translator")->getLocale() === "en");
    echo "Presentation, catalogue preservation, third RTL locale, regional tag, immutable date, and restoration: OK\n";
} finally {
    config(["app.supported_locales" => $registry]);
    $c->reset();
}
'
```

Also inspect the printed English/Arabic number and date results interactively if desired using `$p->number(1234.5)` and `$p->dateTime($date)` inside each locale callback; separators and glyphs follow the installed ICU data. Do not assert byte-identical locale output across arbitrary ICU versions.

In the existing local browser, visit platform home, a provisioned tenant home, and `/admin/login`, selecting English and Arabic with the real links. Inspect page source: server HTML must contain the correct language and direction before JavaScript runs. Check query parameters survive, Arabic email input remains readable LTR, submit a blank login form and check localized labels/errors, tab through controls, and check the selector's native labels in both directions. After login, verify the topbar selector preserves authentication and stays on the same platform host/path. Tenant selection must retain its tenant host and data scope. No tenant administration panel or management table is introduced here; broader navigation/table and third-locale fixtures belong to Step 14.

Request the full existing suite before handoff:

```bash
docker compose -p "$locale_step13_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact --fail-on-skipped
git diff --check
git status --short
```

If a browser page does not update, clear compiled views and refresh; restart long-lived development workers after the PHP changes. If a direction check fails, inspect registry metadata and the bridge before adding CSS. If other Filament labels become unresolved, confirm `load()` precedes `addLines()` and the namespace argument is `filament-panels`. If number formatting fails, confirm `intl` is enabled rather than adding a dependency. Keep existing locale restoration and scope checks intact.

After collecting evidence, the following removes only the isolated test stack and its disposable volumes (never use the development Compose file for this cleanup):

```bash
docker compose -p "$locale_step13_project" -f docker-compose.testing.yaml down --volumes --remove-orphans
```

Provide the implementation diff, formatting results, inline presentation check output, focused/full-suite results, and browser observations. Step 13 remains pending until review and verification are accepted; Step 14 is not generated or completed by this guide.
