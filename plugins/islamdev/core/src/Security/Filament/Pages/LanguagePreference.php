<?php

namespace IslamDev\Core\Security\Filament\Pages;

use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rule;
use IslamDev\Core\Localization\Services\LocaleResolver;
use IslamDev\Core\Security\Models\User;
use Livewire\Attributes\Locked;

/** @property-read Schema $form */
final class LanguagePreference extends Page
{
    protected static ?string $slug = 'language-preference';

    protected string $view = 'core::security.language-preference';

    /** @var array<string, mixed> */
    public array $data = [];

    #[Locked]
    public string $ownerId = '';

    public static function getNavigationLabel(): string
    {
        return __('core::profile.title');
    }

    public function getTitle(): string|Htmlable
    {
        return __('core::profile.title');
    }

    public static function canAccess(): bool
    {
        return self::scopedUser() !== null;
    }

    public function mount(): void
    {
        $user = $this->authorizedUser();
        $this->ownerId = (string) $user->getAuthIdentifier();

        $supported = app(LocaleResolver::class)->supported($user->language, config('app.supported_locales'));
        $this->form->fill(['language' => $supported ?? app()->getLocale()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Select::make('language')
                    ->label(__('core::messages.language'))
                    ->options(fn (): array => array_map(
                        static fn (array $locale): string => $locale['native'],
                        config('app.supported_locales'),
                    ))
                    ->required()
                    ->rules(fn (): array => [Rule::in(array_keys(config('app.supported_locales')))]),
            ]);
    }

    public function save(): void
    {
        $user = $this->authorizedUser();
        abort_unless((string) $user->getAuthIdentifier() === $this->ownerId, 403);

        $language = $this->form->getState()['language'];
        $user->language = $language;
        $user->save();

        session()->put('locale', $language);
        app()->setLocale($language);

        $this->redirect(self::getUrl(panel: Filament::getCurrentOrDefaultPanel()->getId()));
    }

    private static function scopedUser(): ?User
    {
        $panel = Filament::getCurrentPanel();

        if ($panel === null) {
            return null;
        }

        $user = $panel->auth()->user();

        return $user instanceof User && $user->canAccessPanel($panel) ? $user : null;
    }

    private function authorizedUser(): User
    {
        $user = self::scopedUser();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
