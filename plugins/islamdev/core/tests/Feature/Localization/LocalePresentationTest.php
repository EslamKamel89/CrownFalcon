<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use Carbon\Carbon;
use DateTimeInterface;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocalePresentation;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\StateProbe;
use RuntimeException;

function step14Document(string $html): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

function step14Element(DOMXPath $document, string $expression): DOMElement
{
    $nodes = $document->query($expression);
    expect($nodes)->not->toBeFalse();
    expect($nodes->length)->toBe(1);
    $element = $nodes->item(0);
    expect($element)->toBeInstanceOf(DOMElement::class);

    return $element;
}

function step14Text(DOMXPath $document, string $expression): string
{
    return trim(step14Element($document, $expression)->textContent);
}

function step14Neutral(): void
{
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
        $response = $probe->visit($this, path: '/test/locale?lang='.$locale);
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
        $response->assertViewHas('sampleDate', fn (DateTimeInterface $value): bool => $value->format(DATE_ATOM) === '2026-10-25T15:30:00+02:00');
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
                '٠' => '0',
                '١' => '1',
                '٢' => '2',
                '٣' => '3',
                '٤' => '4',
                '٥' => '5',
                '٦' => '6',
                '٧' => '7',
                '٨' => '8',
                '٩' => '9',
                '٫' => '.',
                '٬' => ',',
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
    expect(fn (): string => app(LocalePresentation::class)->number($value, $precision))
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
        expect(fn () => $context->run('en', function (): never {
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
        $response = $probe->visit($this, path: '/test/locale?lang='.$locale, method: 'POST', data: [
            'name' => '',
            'email' => 'invalid',
            'amount' => '1234.50',
            'date' => '2026-10-25',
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
            'email' => $user->email,
            'password' => 'step14-password',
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
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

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
        $selected = $probe->visit($this, $tenant, parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY), $probe->cookies($first));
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
        $response = $probe->visit($this, path: '/test/locale?lang=ar&sampleName='.rawurlencode($dangerous));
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
