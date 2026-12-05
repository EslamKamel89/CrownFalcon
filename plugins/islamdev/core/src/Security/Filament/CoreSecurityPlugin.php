<?php

namespace IslamDev\Core\Security\Filament;

use Filament\Contracts\Plugin;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use IslamDev\Core\Security\Filament\Pages\LanguagePreference;
use LogicException;

final class CoreSecurityPlugin implements Plugin
{
    public function getId(): string
    {
        return 'core-security';
    }

    public function register(Panel $panel): void
    {
        if (! in_array($panel->getId(), ['admin', 'tenant'], true)) {
            throw new LogicException('The Core Security plugin requires the platform or tenant panel.');
        }

        $panel
            ->pages([Dashboard::class, LanguagePreference::class])
            ->widgets([AccountWidget::class])
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): View => view('core::components.language-switcher'),
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_END,
                fn (): View => view('core::components.language-switcher'),
            );
    }

    public function boot(Panel $panel): void {}
}
