<?php

namespace IslamDev\Core\Localization\Http\Middleware;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale {
    public function __construct(
        private LocaleResolver $resolver,
        private Application $application,
    ) {
    }
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response {
        $supportedLocales = config('app.supported_locales');
        $session = $request->session();
        $queryLocale = $this->resolver->supported($request->query('lang'), $supportedLocales);
        $locale = $this->resolver->resolve(
            supportedLocales: $supportedLocales,
            defaultLocale: config('app.locale'),
            queryLocale: $queryLocale,
            sessionLocale: $session->get('locale'),
        );
        if ($queryLocale !== null && $session->get('locale') !== $queryLocale) {
            $session->put('locale', $queryLocale);
        }

        if ($this->application->getLocale() !== $locale) {
            $this->application->setLocale($locale);
        }

        return $next($request);
    }
}
