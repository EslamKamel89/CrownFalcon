<?php

namespace IslamDev\Core\Tests\Feature\Localization;

use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Tenancy\Models\Tenant;
use IslamDev\Core\Tests\Helpers\RequestProbe;
use IslamDev\Core\Tests\Helpers\StateProbe;
use Tests\TestCase;

/**
 * @param  array<string, string>  $cookies
 */
function step10VisitLocale(
    TestCase $test,
    StateProbe $probe,
    ?Tenant $tenant = null,
    string $query = '',
    array $cookies = [],
): TestResponse {
    app()->setLocale('en');

    return $probe->visit($test, $tenant, '/test/locale'.$query, $cookies);
}

/**
 * @return array<string, array{url: string, label: string, current: bool}>
 */
function step10SelectorLinks(TestResponse $response): array
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $links = [];

    foreach ($xpath->query('//*[@id="locale-selector"]//nav//a') as $anchor) {
        $url = $anchor->getAttribute('href');
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
        $locale = $query['lang'] ?? null;
        expect($locale)->toBeString();
        expect($links)->not->toHaveKey($locale);
        $links[$locale] = [
            'url' => $url,
            'label' => trim($anchor->textContent),
            'current' => $anchor->getAttribute('aria-current') === 'true',
        ];
    }

    return $links;
}

it('renders the application default without reading preference or settings tables', function (): void {
    $probe = new StateProbe([]);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    try {
        step10VisitLocale($this, $probe)
            ->assertOk()
            ->assertViewHas('resolvedLocale', 'en')
            ->assertViewHas('sessionLocale', null)
            ->assertSee('Welcome to CrownFalcon.');
        expect($queries)->toBe([]);
    } finally {
        $probe->cleanup();
    }
});

it('persists a supported selection and ignores invalid query input without overwriting it', function (string $invalidQuery): void {
    $probe = new StateProbe([]);

    try {
        $selected = step10VisitLocale($this, $probe, query: '?lang=ar');
        $selected->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        $cookies = $probe->cookies($selected);

        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        step10VisitLocale($this, $probe, query: $invalidQuery, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'ar')->assertViewHas('sessionLocale', 'ar');
        step10VisitLocale($this, $probe, query: '?lang=en', cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'en');
    } finally {
        $probe->cleanup();
    }
})->with([
    'unsupported' => '?lang=zz',
    'array-shaped' => '?lang%5B%5D=en',
    'empty' => '?lang=',
]);

it('skips a stale session preference without silently rewriting it', function (): void {
    $probe = new StateProbe([]);

    try {
        $first = step10VisitLocale($this, $probe);
        $cookies = $probe->cookies($first);
        $probe->seedSession(null, $first->viewData('sessionId'), ['locale' => 'zz']);

        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'zz');
    } finally {
        $probe->cleanup();
    }
});

it('builds actual selector links from the registry and preserves host path and query parameters', function (): void {
    $tenant = $this->tenantFixtures->create();
    $probe = new StateProbe([$tenant]);

    try {
        $response = step10VisitLocale($this, $probe, $tenant, '?lang=ar&marker=keep&page=2');
        $response->assertOk();
        $links = step10SelectorLinks($response);
        expect(array_keys($links))->toBe(['en', 'ar']);
        expect($links['ar']['label'])->toBe('العربية');
        expect($links['ar']['current'])->toBeTrue();
        expect($links['en']['current'])->toBeFalse();
        $expectedHost = parse_url(RequestProbe::url('/test/locale', $tenant), PHP_URL_HOST);

        foreach ($links as $code => $link) {
            expect(parse_url($link['url'], PHP_URL_HOST))->toBe($expectedHost);
            expect(parse_url($link['url'], PHP_URL_PATH))->toBe('/test/locale');
            parse_str(parse_url($link['url'], PHP_URL_QUERY), $query);
            expect($query['lang'])->toBe($code);
            expect($query['marker'])->toBe('keep');
            expect($query['page'])->toBe('2');
        }
    } finally {
        $probe->cleanup();
    }
});

it('selects a configured third locale and falls back when it is later disabled', function (): void {
    $originalRegistry = config('app.supported_locales');
    $registry = $originalRegistry;
    $registry['pt_BR'] = ['label' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'rtl' => false];
    config(['app.supported_locales' => $registry]);
    app('translator')->addPath(base_path('plugins/islamdev/core/tests/Fixtures/Localization/lang'));
    $probe = new StateProbe([]);

    try {
        $response = step10VisitLocale($this, $probe, query: '?lang=pt_BR');
        $response->assertOk()->assertViewHas('resolvedLocale', 'pt_BR')->assertSee('Olá, CrownFalcon.');
        expect(step10SelectorLinks($response)['pt_BR']['label'])->toBe('Português (Brasil)');
        $cookies = $probe->cookies($response);
        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'pt_BR');

        config(['app.supported_locales' => $originalRegistry]);
        $disabled = step10VisitLocale($this, $probe, cookies: $cookies);
        $disabled->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', 'pt_BR');
        expect(step10SelectorLinks($disabled))->not->toHaveKey('pt_BR');
    } finally {
        config(['app.supported_locales' => $originalRegistry]);
        app()->setLocale('en');
        $probe->cleanup();
    }
});

it('keeps platform and tenant choices separate even with the same session ID and replayed cookie', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $selected = step10VisitLocale($this, $probe, $a, '?lang=ar');
        $selected->assertOk()->assertViewHas('sessionOwner', $a->id);
        $cookies = $probe->cookies($selected);
        $id = $selected->viewData('sessionId');
        step10VisitLocale($this, $probe, $b, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', null);
        step10VisitLocale($this, $probe, cookies: $cookies)
            ->assertOk()->assertViewHas('resolvedLocale', 'en')->assertViewHas('sessionLocale', null);

        $probe->seedSession($b, $id, ['locale' => 'en', '_tenant_id' => $b->id]);
        $probe->seedSession(null, $id, ['locale' => 'en']);
        foreach ([[$a, 'ar'], [$b, 'en'], [null, 'en'], [$a, 'ar']] as [$tenant, $locale]) {
            step10VisitLocale($this, $probe, $tenant, cookies: $cookies)
                ->assertOk()->assertViewHas('sessionId', $id)
                ->assertViewHas('resolvedLocale', $locale)->assertViewHas('sessionLocale', $locale);
        }
    } finally {
        $probe->cleanup();
    }
});

it('rejects a foreign tenant session before persisting a query preference', function (): void {
    $a = $this->tenantFixtures->create();
    $b = $this->tenantFixtures->create();
    $probe = new StateProbe([$a, $b]);

    try {
        $response = step10VisitLocale($this, $probe, $a);
        $cookies = $probe->cookies($response);
        $id = $response->viewData('sessionId');
        $probe->seedSession($a, $id, ['locale' => 'en', '_tenant_id' => $b->id]);

        step10VisitLocale($this, $probe, $a, '?lang=ar', $cookies)->assertForbidden();
        $probe->within($a, function () use ($id): void {
            $session = app('session')->driver();
            $session->setId($id);
            $session->start();
            expect($session->get('locale'))->toBe('en');
        });
    } finally {
        $probe->cleanup();
    }
});

it('does not change the authenticated user record when selecting a query language', function (): void {
    $probe = new StateProbe([]);
    $user = User::factory()->create(['password' => 'locale-test-password']);

    try {
        $guest = $probe->visit($this);
        $login = $probe->visit(
            $this,
            path: '/__step10/login',
            cookies: $probe->cookies($guest),
            method: 'POST',
            data: ['email' => $user->email, 'password' => 'locale-test-password'],
        );
        $login->assertOk()->assertJsonPath('user', $user->id);
        $before = $user->fresh()->getAttributes();
        $cookies = $probe->cookies($login);

        step10VisitLocale($this, $probe, query: '?lang=ar', cookies: $cookies)
            ->assertOk()->assertViewHas('sessionLocale', 'ar');
        $probe->visit($this, cookies: $cookies)->assertOk()->assertJsonPath('user', $user->id);
        expect($user->fresh()->getAttributes())->toBe($before);
    } finally {
        $probe->cleanup();
        $user->delete();
    }
});

it('keeps the testing page unavailable for unknown tenants and invalid hosts', function (): void {
    $platform = config('domains.platform');

    foreach (['unknown-'.bin2hex(random_bytes(6)).'.', 'nested.invalid.', '-invalid.'] as $prefix) {
        $this->get('http://'.$prefix.$platform.'/test/locale')->assertNotFound();
    }
});
