# Step 14 — Test localized presentation and direction

Status: instructions only; implementation and verification pending.

Prerequisite: Step 13 accepted and developer-confirmed checks passed. Scope: [Step 14](../../docs/features/step-2-core-foundation-and-access-management/implementation.md#step-14--test-localized-presentation-and-direction). Follow the [shared workflow](../../docs/my%20ai%20assisted%20workflow.md).

## 1. Preparation and scope

Use the existing Pest/HTTP stack, `StateProbe`, real shared Core partials, and `/test/locale`. Add one Feature test and two test-only translation files; extend the existing fixture and testing routes. No production service/view changes, test dependencies, committed Docker changes, new base directories, playground probes, or tracking-file edits. Existing Step 10 and Step 12 tests remain intact.

Inspected Laravel 13.30.1, Filament 5.7.8, Pest 5.1.3, and the current Step 13 services and views. Boost search-docs is unavailable; syntax references are [Pest expectations](https://pestphp.com/docs/expectations), [Laravel HTTP assertions](https://laravel.com/docs/13.x/http-tests), and [validation](https://laravel.com/docs/13.x/validation), plus installed framework/package sources. Aureus revision `8f6e1079fa14ff3178a078c50aea856bfc1d00a5` remains the Step 13 reference; its [RTL trait](https://github.com/aureuserp/aureuserp/blob/8f6e1079fa14ff3178a078c50aea856bfc1d00a5/plugins/webkul/support/src/Traits/HasRtlSupport.php) motivates registry-driven direction. These tests exercise CrownFalcon's server-rendered attributes and native Filament bridge instead of copying Aureus's JavaScript/CSS implementation.

Current tenant home intentionally differs from the Step 13 guide: it uses shared document attributes but omits technical-input styles and `bdi` wrappers around its label/identifier. Do not silently modify it in this testing step. Manually inspect its mixed-language output and report any readability defect before accepting the pair. Fixture markup demonstrates the shared conventions; it cannot prove every production page applies them.

Run from the host checkout with the development stack available. Confirm the new test and translation paths below are absent; preserve existing changes:

```bash
cd /Users/eslamkamel/Documents/my_projects/livewire/CrownFalcon
git status --short
docker compose -f docker-compose.yaml exec -T app composer show --direct
docker compose -f docker-compose.yaml exec -T app php artisan make:test --help --no-interaction
docker compose -f docker-compose.yaml exec -T app php artisan make:test LocalePresentationTest --pest --no-interaction
mv tests/Feature/LocalePresentationTest.php plugins/islamdev/core/tests/Feature/Localization/LocalePresentationTest.php
mkdir -p plugins/islamdev/core/tests/Fixtures/Localization/lang/en plugins/islamdev/core/tests/Fixtures/Localization/lang/ar
```

## 2. Extend the stable test fixture

The testing route will continue to supply all original view data and names. Added validation is fixture-only: it returns rendered 422 responses without writing records. Canonical decimal/date strings are validated without localization or conversion. Namespace registration and connection-name inspection cause no database queries, preserving Step 10's no-preference-table-read check.


**Create** `plugins/islamdev/core/tests/Fixtures/Localization/lang/en/presentation.php` with these complete contents:

```php
<?php

return [
    'navigation' => 'Presentation examples',
    'form' => 'Example form',
    'table' => 'Example table',
    'validate' => 'Validate',
    'amount' => 'Amount',
    'date' => 'Date',
    'name' => 'Name',
    'next' => 'Next',
];
```


**Create** `plugins/islamdev/core/tests/Fixtures/Localization/lang/ar/presentation.php` with these complete contents:

```php
<?php

return [
    'navigation' => 'أمثلة العرض',
    'form' => 'نموذج تجريبي',
    'table' => 'جدول تجريبي',
    'validate' => 'تحقق',
    'amount' => 'المبلغ',
    'date' => 'التاريخ',
    'name' => 'الاسم',
    'next' => 'التالي',
];
```


**Replace** `routes/testing.php` with these complete contents:

```php
<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\ScopeSessions;
use Tests\Support\LivewireContextProbe;

if (app()->environment('testing')) {
    Livewire::component('testing.context-probe', LivewireContextProbe::class);
    $livewireProbe = function (): JsonResponse {
        return response()->json([
            'html' => Livewire::mount('testing.context-probe'),
            'csrf_token' => csrf_token(),
        ]);
    };

    $localePage = function (Request $request): Response {
        app('translator')->addNamespace(
            'core-presentation-fixture',
            base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'),
        );
        view()->addNamespace(
            'core-presentation-fixture',
            base_path('plugins/islamdev/core/tests/Fixtures/Localization'),
        );
        $errors = [];
        $validated = [];
        $status = 200;

        if ($request->isMethod('POST')) {
            $validator = Validator::make(
                $request->only(['name', 'email', 'amount', 'date']),
                [
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'email'],
                    'amount' => ['required', 'decimal:2'],
                    'date' => ['required', 'date_format:Y-m-d'],
                ],
                [
                    'required' => __('core::validation.required'),
                    'email' => __('core::validation.email'),
                ],
                __('core::validation.attributes'),
            );
            if ($validator->fails()) {
                $errors = $validator->errors()->messages();
                $status = 422;
            } else {
                $validated = $validator->validated();
            }
        }

        $formValues = [];
        foreach (['name' => '', 'email' => '', 'amount' => '1234.50', 'date' => '2026-10-25'] as $key => $default) {
            $value = $request->input($key, $default);
            $formValues[$key] = is_string($value) ? $value : '';
        }
        $sampleName = $request->query('sampleName', 'CrownFalcon العربية');
        $connection = DB::getDefaultConnection();

        return response()->view(
            'core-presentation-fixture::locale-page',
            [
                'resolvedLocale' => app()->getLocale(),
                'sessionLocale' => $request->session()->get('locale'),
                'sessionId' => $request->session()->getId(),
                'sessionOwner' => $request->session()->get('_tenant_id'),
                'scopeTenantId' => tenancy()->initialized ? tenant()->getTenantKey() : null,
                'scopeDatabase' => config("database.connections.{$connection}.database"),
                'authenticatedUserId' => $request->user()?->getAuthIdentifier(),
                'sampleAmount' => 1234.5,
                'sampleDate' => new DateTimeImmutable('2026-10-25T15:30:00+02:00'),
                'sampleName' => is_string($sampleName) ? $sampleName : '',
                'formValues' => $formValues,
                'validationErrors' => $errors,
                'validatedInput' => $validated,
            ],
            $status,
        );
    };

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->match(['GET', 'POST'], '/test/locale', $localePage)
        ->name('test.platform.locale');

    Route::domain(config('domains.platform'))
        ->middleware('web')
        ->get('/test/livewire', $livewireProbe)
        ->name('test.platform.livewire');

    Route::domain('{tenant}.' . config('domains.platform'))
        ->middleware([
            'web',
            ScopeSessions::class,
        ])
        ->where(['tenant' => '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'])
        ->prefix('test')
        ->name('test.')
        ->group(function () use ($livewireProbe, $localePage): void {
            Route::match(['GET', 'POST'], '/locale', $localePage)->name('locale');
            Route::get('/livewire', $livewireProbe)->name('livewire');
            Route::get('/ping', function () {
                return 'pong';
            })->name('ping');
            Route::get('/context', function () {
                return response()->json([
                    'tenant_id' => tenancy()->tenant->getTenantKey(),
                    'database' => DB::connection('tenant')
                        ->selectOne('SELECT current_database() AS name')->name,

                ]);
            })->name('context');
        });
}
```


**Replace** `plugins/islamdev/core/tests/Fixtures/Localization/locale-page.blade.php` with these complete contents:

```blade
@inject('presentation', 'IslamDev\Core\Localization\Services\LocalePresentation')
<!DOCTYPE html>
<html @include('core::components.document-attributes')>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Core locale test fixture</title>
    @include('core::components.presentation-styles')
    <style>
        body { font-family: system-ui, sans-serif; margin: 1rem; text-align: start; }
        nav ul { display: flex; flex-wrap: wrap; gap: 1rem; padding-inline-start: 1rem; }
        form { display: grid; gap: .75rem; max-inline-size: 30rem; }
        input, button { font: inherit; padding: .5rem; }
        table { border-collapse: collapse; margin-block: 1rem; }
        th, td { border: 1px solid; padding: .5rem; text-align: start; }
        :focus-visible { outline: 3px solid #2563eb; outline-offset: 3px; }
    </style>
</head>
<body>
    <main>
        <section id="locale-selector">
            @include('core::components.language-switcher')
        </section>
        <output id="active-locale">{{ $resolvedLocale }}</output>
        <p id="localized-message">{{ __('core::messages.welcome', ['application' => 'CrownFalcon']) }}</p>
        <nav aria-label="{{ __('core-presentation-fixture::presentation.navigation') }}">
            <ul>
                <li><a href="#example-form">{{ __('core-presentation-fixture::presentation.form') }}</a></li>
                <li><a href="#example-table">{{ __('core-presentation-fixture::presentation.table') }}</a></li>
            </ul>
        </nav>
        <h1 id="example-form">{{ __('core-presentation-fixture::presentation.form') }}</h1>
        <form method="POST" action="{{ request()->fullUrl() }}" novalidate>
            @csrf
            <label for="example-name">{{ __('core::validation.attributes.name') }}</label>
            <input id="example-name" name="name" value="{{ $formValues['name'] }}">
            <label for="example-email">{{ __('core::validation.attributes.email') }}</label>
            <input id="example-email" type="email" name="email" dir="ltr" value="{{ $formValues['email'] }}">
            <label for="example-amount">{{ __('core-presentation-fixture::presentation.amount') }}</label>
            <input id="example-amount" type="number" name="amount" step="0.01" dir="ltr" value="{{ $formValues['amount'] }}">
            <label for="example-date">{{ __('core-presentation-fixture::presentation.date') }}</label>
            <input id="example-date" type="date" name="date" dir="ltr" value="{{ $formValues['date'] }}">
            @foreach ($validationErrors as $field => $messages)
                <p role="alert" id="error-{{ $field }}">{{ $messages[0] }}</p>
            @endforeach
            <button id="example-submit" type="submit">{{ __('core-presentation-fixture::presentation.validate') }}</button>
        </form>
        <table id="example-table">
            <caption>{{ __('core-presentation-fixture::presentation.table') }}</caption>
            <thead>
                <tr>
                    <th scope="col">{{ __('core-presentation-fixture::presentation.name') }}</th>
                    <th scope="col">{{ __('core-presentation-fixture::presentation.amount') }}</th>
                    <th scope="col">{{ __('core-presentation-fixture::presentation.date') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td id="mixed-name"><bdi>{{ $sampleName }}</bdi> <bdi dir="ltr">CF-2026-001</bdi></td>
                    <td id="display-amount">@include('core::components.localized-number', ['value' => $sampleAmount])</td>
                    <td id="display-date">@include('core::components.localized-date', ['value' => $sampleDate, 'withTime' => true])</td>
                </tr>
            </tbody>
        </table>
        <a href="#example-table">
            {{ __('core-presentation-fixture::presentation.next') }}
            <span aria-hidden="true">{{ $presentation->direction() === 'rtl' ? '←' : '→' }}</span>
        </a>
    </main>
</body>
</html>
```


The extra stylesheet and navigation/table markup belong only to the stable fixture. Tests target real Core partial output and observable data; they do not assert illustrative fixture CSS or arrow implementation. The form has `novalidate` so manual submission exercises server validation. Namespace registration remains inside the existing testing-only guard. No production catalogue keys are added.

## 3. Add presentation coverage

The file below intentionally uses the existing framework-backed Feature base, not unit tests that bootstrap Laravel manually. Expected numbers and dates are fixed values, not computed using the formatter under test. Arabic decimal glyphs vary with ICU data: normalize only equivalent Arabic digits/separators and directional marks, while asserting the numeric display value and precision. Portuguese supplies an unambiguous separator contrast that catches ignored locale arguments. No production dates, currencies, or financial amounts are introduced.


**Create** `plugins/islamdev/core/tests/Feature/Localization/LocalePresentationTest.php` with these complete contents:

```php
<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use App\Models\User;
use Carbon\Carbon;
use DateTimeInterface;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocalePresentation;
use RuntimeException;
use Tests\Support\RequestProbe;
use Tests\Support\StateProbe;

function step14Document(string $html): DOMXPath {
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

function step14Element(DOMXPath $document, string $expression): DOMElement {
    $nodes = $document->query($expression);
    expect($nodes)->not->toBeFalse();
    expect($nodes->length)->toBe(1);
    $element = $nodes->item(0);
    expect($element)->toBeInstanceOf(DOMElement::class);

    return $element;
}

function step14Text(DOMXPath $document, string $expression): string {
    return trim(step14Element($document, $expression)->textContent);
}

function step14Neutral(): void {
    expect(app()->getLocale())->toBe('en');
    expect(config('app.locale'))->toBe('en');
    expect(app('translator')->getLocale())->toBe('en');
    expect(__('filament-panels::layout.direction'))->toBe('ltr');
    RequestProbe::assertCentral();
}

it('renders document metadata translated text and actual formatting partials', function (
    string $locale,
    string $direction,
    string $welcome,
    string $action,
    string $date,
): void {
    $probe = new StateProbe([]);
    $timezone = config('app.timezone');
    config(['app.timezone' => 'UTC']);

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=' . $locale);
        $document = step14Document($response->getContent());
        $html = step14Element($document, '/html');
        expect($html->getAttribute('lang'))->toBe($locale);
        expect($html->getAttribute('dir'))->toBe($direction);
        expect(step14Text($document, '//*[@id="localized-message"]'))->toBe($welcome);
        expect(step14Text($document, '//*[@id="example-submit"]'))->toBe($action);
        expect(step14Text($document, '//*[@id="display-date"]//time/bdi'))->toBe($date);
        expect(step14Element($document, '//*[@id="display-date"]//time')->getAttribute('datetime'))
            ->toBe('2026-10-25T15:30:00+02:00');
        expect(step14Text($document, '//*[@id="display-amount"]/bdi'))->not->toBe('');
        $response->assertViewHas('sampleAmount', 1234.5);
        $response->assertViewHas('sampleDate', fn(DateTimeInterface $value): bool => $value->format(DATE_ATOM) === '2026-10-25T15:30:00+02:00');
        step14Neutral();
    } finally {
        config(['app.timezone' => $timezone]);
        $probe->cleanup();
    }
})->with([
    'English' => ['en', 'ltr', 'Welcome to CrownFalcon.', 'Validate', '25 October 2026 13:30'],
    'Arabic' => ['ar', 'rtl', 'مرحبًا بك في CrownFalcon.', 'تحقق', '25 أكتوبر 2026 13:30'],
]);

it('uses regional tags and a non-Arabic RTL registry entry even with fallback catalogues', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    $registry['fa'] = ['label' => 'Persian', 'native' => 'فارسی', 'rtl' => true];
    config(['app.supported_locales' => $registry]);
    $probe = new StateProbe([]);

    try {
        $regional = $probe->visit($this, path: '/test/locale?lang=pt_BR');
        $document = step14Document($regional->getContent());
        expect(step14Element($document, '/html')->getAttribute('lang'))->toBe('pt-BR');
        expect(step14Element($document, '/html')->getAttribute('dir'))->toBe('ltr');
        expect(step14Text($document, '//*[@id="display-amount"]/bdi'))->toBe('1.234,50');
        expect(step14Text($document, '//*[@id="active-locale"]'))->toBe('pt_BR');
        $option = step14Element($document, '//*[@id="locale-selector"]//a[@lang="fa"]');
        expect($option->getAttribute('dir'))->toBe('rtl');
        expect(trim($option->textContent))->toBe('فارسی');

        $persian = $probe->visit($this, path: '/test/locale?lang=fa');
        $persianDocument = step14Document($persian->getContent());
        expect(step14Element($persianDocument, '/html')->getAttribute('dir'))->toBe('rtl');
        expect(step14Text($persianDocument, '//*[@id="localized-message"]'))->toBe('Welcome to CrownFalcon.');
        step14Neutral();
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        $probe->cleanup();
    }
});

it('renders Filament login direction from metadata while preserving unrelated translated labels', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['fa'] = ['label' => 'Persian', 'native' => 'فارسی', 'rtl' => true];
    config(['app.supported_locales' => $registry]);
    $probe = new StateProbe([]);

    try {
        $english = $probe->visit($this, path: '/admin/login?lang=en');
        $english->assertSee('Email address')->assertSee('Sign in');
        expect(step14Element(step14Document($english->getContent()), '/html')->getAttribute('dir'))->toBe('ltr');
        $arabic = $probe->visit($this, path: '/admin/login?lang=ar');
        $arabic->assertSee('البريد الإلكتروني')->assertSee('تسجيل الدخول');
        expect(step14Element(step14Document($arabic->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        $persian = $probe->visit($this, path: '/admin/login?lang=fa');
        $document = step14Document($persian->getContent());
        expect(step14Element($document, '/html')->getAttribute('lang'))->toBe('fa');
        expect(step14Element($document, '/html')->getAttribute('dir'))->toBe('rtl');
        $registry['fa']['rtl'] = false;
        config(['app.supported_locales' => $registry]);
        $overridden = $probe->visit($this, path: '/admin/login?lang=fa');
        expect(step14Element(step14Document($overridden->getContent()), '/html')->getAttribute('dir'))->toBe('ltr');
        step14Neutral();
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        $probe->cleanup();
    }
});

it('formats explicit locales and restores the enclosing locale after display', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    $presentation = app(LocalePresentation::class);

    try {
        app(LocaleContext::class)->run('ar', function () use ($presentation): void {
            expect($presentation->number(1234.5, 2, 'en'))->toBe('1,234.50');
            expect($presentation->number(1234.5, 2, 'pt_BR'))->toBe('1.234,50');
            expect($presentation->number(12, 0, 'en'))->toBe('12');
            expect($presentation->number(12.5, 3, 'en'))->toBe('12.500');
            expect($presentation->number(-12.5, 2, 'en'))->toBe('-12.50');
            expect($presentation->number(1, 20, 'en'))->toBe('1.00000000000000000000');
            $arabic = strtr($presentation->number(1234.5), [
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                '٫' => '.', '٬' => ',',
            ]);
            expect(preg_replace('/[\x{061C}\x{200E}\x{200F}]/u', '', $arabic))->toBe('1,234.50');
            expect(app()->getLocale())->toBe('ar');
            expect(__('filament-panels::layout.direction'))->toBe('rtl');
        });
        unset($registry['pt_BR']);
        config(['app.supported_locales' => $registry]);
        expect($presentation->number(1234.5, 2, 'pt_BR'))->toBe('1,234.50');
        step14Neutral();
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
    }
});

it('rejects display values outside the numeric presentation contract', function (int|float $value, int $precision): void {
    expect(fn(): string => app(LocalePresentation::class)->number($value, $precision))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'negative precision' => [1, -1],
    'excessive precision' => [1, 21],
    'positive infinity' => [INF, 2],
    'negative infinity' => [-INF, 2],
    'not a number' => [NAN, 2],
]);

it('uses the application timezone and preserves the callers mutable date and local settings', function (): void {
    $timezone = config('app.timezone');
    $source = Carbon::parse('2026-10-25T00:30:00+02:00')->locale('fr');
    $snapshot = [$source->format('Y-m-d\TH:i:s.uP'), $source->getTimezone()->getName(), $source->locale()];
    $presentation = app(LocalePresentation::class);

    try {
        config(['app.timezone' => 'UTC']);
        expect($presentation->date($source, 'en'))->toBe('24 October 2026');
        expect($presentation->dateTime($source, 'ar'))->toBe('24 أكتوبر 2026 22:30');
        config(['app.timezone' => 'Asia/Dubai']);
        expect($presentation->dateTime($source, 'en'))->toBe('25 October 2026 02:30');
        expect([$source->format('Y-m-d\TH:i:s.uP'), $source->getTimezone()->getName(), $source->locale()])->toBe($snapshot);
        step14Neutral();
    } finally {
        config(['app.timezone' => $timezone]);
    }
});

it('restores Filament direction after a nested localized callback throws', function (): void {
    $context = app(LocaleContext::class);

    $context->run('ar', function () use ($context): void {
        expect(__('filament-panels::layout.direction'))->toBe('rtl');
        expect(fn() => $context->run('en', function (): never {
            expect(__('filament-panels::layout.direction'))->toBe('ltr');
            throw new RuntimeException('step14-nested');
        }))->toThrow(RuntimeException::class, 'step14-nested');
        expect(__('filament-panels::layout.direction'))->toBe('rtl');
        expect(__('filament-panels::layout.actions.logout.label'))->toBe('تسجيل الخروج');
    });
    expect(__('filament-panels::layout.actions.logout.label'))->toBe('Sign out');
    step14Neutral();
});

it('renders translated server validation without accepting invalid form values', function (
    string $locale,
    string $nameError,
    string $emailError,
): void {
    $probe = new StateProbe([]);

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=' . $locale, method: 'POST', data: [
            'name' => '', 'email' => 'invalid', 'amount' => '1234.50', 'date' => '2026-10-25',
        ]);
        $response->assertUnprocessable()->assertViewHas('validatedInput', []);
        $document = step14Document($response->getContent());
        expect(step14Text($document, '//*[@id="error-name"]'))->toBe($nameError);
        expect(step14Text($document, '//*[@id="error-email"]'))->toBe($emailError);
        step14Neutral();
    } finally {
        $probe->cleanup();
    }
})->with([
    'English validation' => ['en', 'The name field is required.', 'The email address field must be a valid email address.'],
    'Arabic validation' => ['ar', 'حقل الاسم مطلوب.', 'يجب أن يكون حقل البريد الإلكتروني عنوان بريد إلكتروني صالحًا.'],
]);

it('keeps valid machine decimals and dates unchanged under an Arabic interface', function (): void {
    $probe = new StateProbe([]);
    $payload = ['name' => 'CrownFalcon', 'email' => 'example@example.test', 'amount' => '1234.50', 'date' => '2026-10-25'];

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=ar', method: 'POST', data: $payload);
        $response->assertOk()->assertViewHas('validatedInput', $payload);
        $document = step14Document($response->getContent());
        expect(step14Element($document, '//*[@id="example-amount"]')->getAttribute('value'))->toBe('1234.50');
        expect(step14Element($document, '//*[@id="example-date"]')->getAttribute('value'))->toBe('2026-10-25');
        step14Neutral();
    } finally {
        $probe->cleanup();
    }
});

it('follows the real selector link without losing authentication or changing the user record', function (): void {
    $probe = new StateProbe([]);
    $user = User::factory()->create(['password' => 'step14-password']);

    try {
        $guest = $probe->visit($this);
        $login = $probe->visit($this, path: '/__step10/login', cookies: $probe->cookies($guest), method: 'POST', data: [
            'email' => $user->email, 'password' => 'step14-password',
        ]);
        $login->assertOk()->assertJsonPath('user', $user->id);
        $before = $user->fresh()->getAttributes();
        $page = $probe->visit($this, path: '/test/locale?lang=en&marker=keep', cookies: $probe->cookies($login));
        $link = step14Element(step14Document($page->getContent()), '//*[@id="locale-selector"]//a[@lang="ar"]');
        $url = $link->getAttribute('href');
        expect(parse_url($url, PHP_URL_HOST))->toBe(parse_url(RequestProbe::url(), PHP_URL_HOST));
        expect(parse_url($url, PHP_URL_PATH))->toBe('/test/locale');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        expect($query['lang'])->toBe('ar');
        expect($query['marker'])->toBe('keep');
        $path = parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY);

        $selected = $probe->visit($this, path: $path, cookies: $probe->cookies($page));
        $selected->assertViewHas('authenticatedUserId', $user->id)->assertViewHas('sessionLocale', 'ar');
        expect(step14Element(step14Document($selected->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        expect($user->fresh()->getAttributes())->toBe($before);
        step14Neutral();
    } finally {
        $probe->cleanup();
        $user->delete();
    }
});

it('keeps tenant direction and database scope when switching and revisiting the selector', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);

    try {
        $first = $probe->visit($this, $tenant, '/test/locale?lang=en');
        $url = step14Element(step14Document($first->getContent()), '//*[@id="locale-selector"]//a[@lang="ar"]')->getAttribute('href');
        expect(parse_url($url, PHP_URL_HOST))->toBe(parse_url(RequestProbe::url('/test/locale', $tenant), PHP_URL_HOST));
        $selected = $probe->visit($this, $tenant, parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY), $probe->cookies($first));
        $selected->assertViewHas('scopeTenantId', $tenant->id)->assertViewHas('scopeDatabase', $tenant->tenancy_db_name);
        expect(step14Element(step14Document($selected->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        $again = $probe->visit($this, $tenant, '/test/locale', $probe->cookies($selected));
        expect(step14Element(step14Document($again->getContent()), '/html')->getAttribute('dir'))->toBe('rtl');
        $central = $probe->visit($this, path: '/test/locale');
        $central->assertViewHas('scopeTenantId', null);
        expect(step14Element(step14Document($central->getContent()), '/html')->getAttribute('dir'))->toBe('ltr');
        step14Neutral();
    } finally {
        $probe->cleanup();
    }
});

it('escapes mixed text and selector metadata while preserving isolated text content', function (): void {
    $original = config('app.supported_locales');
    $registry = $original;
    $dangerous = '<script>alert("step14")</script>';
    $registry['en']['native'] = $dangerous;
    config(['app.supported_locales' => $registry]);
    $probe = new StateProbe([]);

    try {
        $response = $probe->visit($this, path: '/test/locale?lang=ar&sampleName=' . rawurlencode($dangerous));
        $response->assertDontSee($dangerous, false);
        $document = step14Document($response->getContent());
        expect(step14Text($document, '//*[@id="mixed-name"]/bdi[1]'))->toBe($dangerous);
        expect(step14Text($document, '//*[@id="locale-selector"]//a[@lang="en"]/bdi'))->toBe($dangerous);
        expect(step14Element($document, '//*[@id="mixed-name"]/bdi[2]')->getAttribute('dir'))->toBe('ltr');
    } finally {
        config(['app.supported_locales' => $original]);
        app(LocaleContext::class)->reset();
        $probe->cleanup();
    }
});
```


## 4. Format and run focused tests

The guest login integration test intentionally remains unauthenticated; it tests the public login screen, not protected panel admission. The authenticated selector test signs in through the existing real session helper instead of `actingAs`, because this application deliberately clears guards at request boundaries. No dashboard-access claim is made.

Run the formatter on the changed PHP files, including the new file, which a dirty-only scan may not include before it is tracked:

```bash
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint --dirty --format agent
docker compose -f docker-compose.yaml exec -T app vendor/bin/pint routes/testing.php plugins/islamdev/core/tests/Feature/Localization/LocalePresentationTest.php plugins/islamdev/core/tests/Fixtures/Localization/lang/en/presentation.php plugins/islamdev/core/tests/Fixtures/Localization/lang/ar/presentation.php --format agent
```

Build host assets if missing/stale (`npm ci` if dependencies are absent, then `npm run build`) before starting the test copy. All database/Redis tests must run only in the isolated stack. Use a unique project to avoid disturbing another run; `TEST_STACK` inside containers remains the existing required `crownfalcon-tests` value.

```bash
locale_step14_project="crownfalcon-locale14-$(date +%s)-$$"
: "${locale_step14_project:?Testing project must be set}"
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml config --quiet
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml up --build -d --wait --wait-timeout 240
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact plugins/islamdev/core/tests/Feature/Localization/LocalePresentationTest.php --fail-on-skipped
```

Expected: all new cases pass without skips. Assertions establish actual rendered attributes/labels/partial output, known formatting, date immutability, validation, same-scope switching, escaping, and restored direction. They do not claim computed CSS behavior, keyboard interaction, or every production page's markup.

After any test/fixture change, reformat and refresh the copied application before rerunning the focused file:

```bash
: "${locale_step14_project:?Testing project must be set}"
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml up -d --force-recreate --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact plugins/islamdev/core/tests/Feature/Localization/LocalePresentationTest.php --fail-on-skipped
```

Then run existing Core and infrastructure regressions serially. Step 12 already owns real reused-worker tests; rerun them through CoreFeature rather than creating another worker fixture for presentation.

```bash
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact --testsuite=CoreUnit,CoreFeature --fail-on-skipped
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en tests php artisan test --compact tests/Feature/TenantInfrastructure/Routing tests/Feature/TenantInfrastructure/Isolation tests/Feature/TenantInfrastructure/Queues --fail-on-skipped
```

## 5. Manual browser verification without new dependencies

Expose only this disposable stack's existing Nginx on localhost. This temporary override lives outside the checkout and adds no browser runtime or PHP-image changes. If 8088 is occupied, choose another free local port and substitute it consistently. Do not expose the port on all interfaces.

```bash
: "${locale_step14_project:?Testing project must be set}"
locale_step14_browser_file=$(mktemp /tmp/crownfalcon-step14-browser.XXXXXX)
cat > "$locale_step14_browser_file" <<'YAML'
services:
  app:
    environment:
      PLATFORM_DOMAIN: localhost
      APP_LOCALE: en
      APP_FALLBACK_LOCALE: en
  nginx:
    ports:
      - "127.0.0.1:8088:80"
YAML
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml -f "$locale_step14_browser_file" up -d --wait --wait-timeout 240 app nginx worker-central worker-tenant
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml port nginx 80
curl --fail --silent --output /dev/null 'http://localhost:8088/test/locale?lang=en'
```

The port command must show `127.0.0.1:8088`. Use the resulting localhost origin in your existing browser: `/test/locale?lang=en&marker=keep`, then select Arabic using the real selector. Also visit `/admin/login?lang=en` and `/admin/login?lang=ar` on that origin. Test-only routes remain unavailable in the local development application; do not enable them there.

Record English and Arabic observations for each item:

1. View source contains the correct `lang` and `dir` before JavaScript. The fixture form/table follow direction; labels, table headings, validation action, month names, and selector text remain readable. The small fixture navigation illustrates logical order and its next arrow points in the appropriate direction. This is a convention demonstration, not an assertion that all Filament arrows were customized.
2. Tab and Shift+Tab through selector links, fixture navigation, fields, and submit. Focus remains visible and follows DOM order. Enter submits; submitting a blank name and invalid email renders localized required/email errors with status 422. Numeric/date fields retain canonical values; valid input is not converted to formatted strings.
3. Mixed Arabic/Latin table text, `CF-2026-001`, decimals, and dates remain readable. Email text stays LTR; use browser computed styles to verify the real shared email style. On the Filament login page check email input direction, translated field/action labels, and visible keyboard focus. Inspect the console for recent errors. Native date controls may follow browser/OS locale; the server display cell is the formatting contract.
4. Switch languages and refresh: selected preference persists, marker query survives, and host/path remain the same. The ordinary stable fixture does not add third-language configuration to deployment; the automated cases supply Persian and Portuguese explicitly.
5. Separately inspect the existing development platform/tenant home pages and, if you have an existing permitted account, its panel navigation/topbar in both languages. Use existing provisioned tenants/accounts; do not create records merely for this check. Pay particular attention to the tenant home's currently unwrapped mixed-language label and identifier. Do not count a fixture pass as proof that production output is correct. Report any unreadable ordering or missing direction before accepting the pair. If an authenticated navigation screen is unavailable, report that limit instead of claiming it was checked; automated real-session switching still supplies authentication-preservation evidence.

No automatic browser testing is introduced. Do not snapshot home-page markup or assert CSS source strings. Address a genuine presentation defect in the Step 13 implementation before proceeding; do not weaken an assertion to make it disappear.

## 6. Full suite and handoff

After focused tests and manual checks, run the complete suite serially. Use the same browser override while it is active to avoid recreating the app with different environment/ports. It only changes the disposable testing stack.

```bash
: "${locale_step14_project:?Testing project must be set}"
: "${locale_step14_browser_file:?Browser override must be set}"
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml -f "$locale_step14_browser_file" run --rm -e APP_LOCALE=en -e APP_FALLBACK_LOCALE=en -e PLATFORM_DOMAIN=localhost tests php artisan test --compact --fail-on-skipped
git diff --check
git status --short
```

If startup or a test fails, keep this pair open. Confirm the safe test-stack guards, source copy, and default locale before changing assertions. Do not run `optimize:clear` against shared caches or change environment guards. If an ICU upgrade changes equivalent Arabic digits/separators, inspect its output; retain numeric value/precision assertions and the contrasting Portuguese case. Do not add a mock to manufacture a formatter failure that real finite supported inputs cannot trigger. The defensive false-result branch remains without an artificial test double.

Collect the diff, actual focused/Core/infrastructure/full-suite results and counts, formatting results, and browser observations (including any unavailable screen). Commands here are instructions, not measured execution evidence. No tracking files change during this step generation, and Step 15 is not generated by this guide.

After collecting evidence, remove only the uniquely named disposable test stack and its volumes, then delete the temporary override. Keep these variables in the same shell; never substitute the development Compose file for cleanup:

```bash
: "${locale_step14_project:?Testing project must be set}"
: "${locale_step14_browser_file:?Browser override must be set}"
docker compose -p "$locale_step14_project" -f docker-compose.testing.yaml -f "$locale_step14_browser_file" down --volumes --remove-orphans
rm -- "$locale_step14_browser_file"
unset locale_step14_project locale_step14_browser_file
```

The pair is complete only after review, passing required checks, and any actual Step 13 findings are resolved. Wait for that acceptance before moving to central migrations.
