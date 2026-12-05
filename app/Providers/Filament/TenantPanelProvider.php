<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use IslamDev\Core\Security\Filament\CoreSecurityPlugin;

class TenantPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('tenant')
            ->domain('{tenant}.'.config('domains.platform'))
            ->path('workspace')
            ->authGuard('tenant')
            ->login()
            ->colors(['primary' => Color::Amber])
            ->middleware([
                'core.tenant',
                AuthenticateSession::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class], isPersistent: true)
            ->plugin(new CoreSecurityPlugin);
    }
}
