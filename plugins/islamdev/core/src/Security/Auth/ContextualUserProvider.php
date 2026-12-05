<?php

namespace IslamDev\Core\Security\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Tenancy\Http\Middleware\HandleTenantRequests;
use LogicException;
use SensitiveParameter;
use Stancl\Tenancy\Middleware\ScopeSessions;

final class ContextualUserProvider extends EloquentUserProvider
{
    /** @param class-string $model */
    public function __construct(Hasher $hasher, string $model, private readonly bool $tenantScope)
    {
        parent::__construct($hasher, $model);
    }

    public function retrieveById($identifier): ?Authenticatable
    {
        return $this->inScope() ? parent::retrieveById($identifier) : null;
    }

    public function retrieveByToken($identifier, #[SensitiveParameter] $token): ?Authenticatable
    {
        return $this->inScope() ? parent::retrieveByToken($identifier, $token) : null;
    }

    public function retrieveByCredentials(#[SensitiveParameter] array $credentials): ?Authenticatable
    {
        return $this->inScope() ? parent::retrieveByCredentials($credentials) : null;
    }

    public function validateCredentials(Authenticatable $user, #[SensitiveParameter] array $credentials): bool
    {
        return $this->inScope() && parent::validateCredentials($user, $credentials);
    }

    public function updateRememberToken(Authenticatable $user, #[SensitiveParameter] $token): void
    {
        $this->requireScope();

        parent::updateRememberToken($user, $token);
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[SensitiveParameter] array $credentials, bool $force = false): void
    {
        $this->requireScope();

        parent::rehashPasswordIfRequired($user, $credentials, $force);
    }

    private function requireScope(): void
    {
        if (! $this->inScope()) {
            throw new LogicException('The authentication provider is outside its database context.');
        }
    }

    private function inScope(): bool
    {
        if (tenancy()->initialized !== $this->tenantScope) {
            return false;
        }

        $connection = $this->tenantScope ? 'tenant' : config('tenancy.database.central_connection');

        if (DB::getDefaultConnection() !== $connection || $this->createModel()->getConnection()->getName() !== $connection) {
            return false;
        }

        $request = app()->bound('request') ? app('request') : null;

        if (! $request instanceof Request || ! $request->attributes->has(HandleTenantRequests::AUTH_SCOPE)) {
            return true;
        }

        $tenantId = $this->tenantScope ? (string) tenant()->getTenantKey() : '';

        if ($request->attributes->get(HandleTenantRequests::AUTH_SCOPE) !== $tenantId || ! $request->hasSession()) {
            return false;
        }

        $sessionOwner = $request->session()->get(ScopeSessions::$tenantIdKey);

        return $this->tenantScope
            ? $sessionOwner !== null && (string) $sessionOwner === $tenantId
            : $sessionOwner === null;
    }
}
