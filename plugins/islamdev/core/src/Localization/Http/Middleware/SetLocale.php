<?php

namespace IslamDev\Core\Localization\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use IslamDev\Core\Localization\Services\LocaleContext;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Security\Models\User;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    private const string ACTIVE = 'core.locale.active';

    public function __construct(
        private LocaleResolver $resolver,
        private LocaleContext $locales,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $queryLocale = $this->resolver->supported($request->query('lang'), config('app.supported_locales'));

        if ($queryLocale !== null && $session->get('locale') !== $queryLocale) {
            $session->put('locale', $queryLocale);
        }

        $locale = $this->resolve($request, $request->user());
        $alreadyActive = $request->attributes->getBoolean(self::ACTIVE);
        $request->attributes->set(self::ACTIVE, true);

        try {
            return $this->locales->run($locale, fn (): Response => $next($request));
        } finally {
            if (! $alreadyActive) {
                $request->attributes->remove(self::ACTIVE);
            }
        }
    }

    public function refreshAfterAuthentication(Request $request, ?Authenticatable $user): void
    {
        if ($request->attributes->getBoolean(self::ACTIVE)) {
            app()->setLocale($this->resolve($request, $user));
        }
    }

    private function resolve(Request $request, ?Authenticatable $user): string
    {
        return $this->resolver->resolve(
            supportedLocales: config('app.supported_locales'),
            defaultLocale: $this->locales->defaultLocale(),
            queryLocale: $request->query('lang'),
            sessionLocale: $request->session()->get('locale'),
            userLocale: $user instanceof User ? $user->language : null,
        );
    }
}
