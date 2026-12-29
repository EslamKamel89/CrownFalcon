<?php

declare(strict_types=1);

namespace IslamDev\Core\Security\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use IslamDev\Core\Database\Factories\UserFactory;

/** Platform account with no implicit grants or tenant switching. */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Resolve the package factory without global naming conventions.
     *
     * @return UserFactory Factory for Core and legacy callers.
     */
    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /**
     * Preserve the type stored in existing polymorphic relations.
     *
     * @return string Legacy user discriminator for reads and writes.
     */
    public function getMorphClass(): string
    {
        return \App\Models\User::class;
    }
}
