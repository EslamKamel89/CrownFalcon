<?php

namespace IslamDev\Core\Security\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;
use IslamDev\Core\Localization\Services\LocaleResolver;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable {
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Preserve the discriminator used by both historical authorization pivots.
     * getMorphClass() tells Laravel what value to use in Spatie’s model_type column for user role and permission assignments.
     */
    public function getMorphClass(): string {
        return 'App\Models\User';
    }

    /**
     * Validate explicit writes while preserving historical values on hydration.
     *
     * @return Attribute<string|null, mixed>
     */
    protected function language(): Attribute {
        return Attribute::make(
            set: function (mixed $value): ?string {
                if ($value === null) {
                    return null;
                }

                $locale = app(LocaleResolver::class)->supported($value, config('app.supported_locales'));

                if ($locale === null) {
                    throw ValidationException::withMessages(['language' => [__('validation.in', [
                        'attribute' => 'language',
                    ])]]);
                }

                return $locale;
            },
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
