<?php

namespace IslamDev\Core\Localization\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale {
    public function __construct(
        private LocaleResolver $resolver,
        private LocaleContext $locales,
    ) {
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response {
        $supportedLocales = config('app.supported_locales');
        $session = $request->session();
        $queryLocale = $this->resolver->supported($request->query('lang'), $supportedLocales);
        $locale = $this->resolver->resolve(
            supportedLocales: $supportedLocales,
            defaultLocale: $this->locales->defaultLocale(),
            queryLocale: $queryLocale,
            sessionLocale: $session->get('locale'),
        );

        if ($queryLocale !== null && $session->get('locale') !== $queryLocale) {
            $session->put('locale', $queryLocale);
        }

        return $this->locales->run($locale, fn(): Response => $next($request));
    }
}
