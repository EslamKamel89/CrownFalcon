<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy;

use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Database\Connection;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/** Write central registrations. This operation never opens a tenant database. */
final class TenantRegistry
{
    /**
     * Accept the owning connection and application encryption service.
     *
     * @param  Connection  $central  Central registry storage.
     * @param  TenantServers  $servers  Configured placement choices.
     * @param  StringEncrypter  $encrypter  Application key holder.
     *
     * @throws RuntimeException For a non-central connection.
     */
    public function __construct(
        private readonly Connection $central,
        private readonly TenantServers $servers,
        private readonly StringEncrypter $encrypter,
    ) {
        if ($central->getName() !== 'central') {
            throw new RuntimeException('Central registry connection required.');
        }
    }

    /**
     * Record a new UUID and single DNS label atomically. Existing IDs cannot be reassigned.
     *
     * @param  string  $id  Prepared tenant UUID.
     * @param  string  $label  Single subdomain label, without the platform suffix.
     * @param  string  $serverId  Explicit configured placement for example primary or secondary.
     * @param  string  $password  Restricted tenant login password only.
     * @return array{id: string, domain: string, server_id: string} Safe registration receipt.
     *
     * @throws RuntimeException For invalid input, conflicts or storage failures.
     */
    public function register(string $id, string $label, string $serverId, #[SensitiveParameter] string $password): array
    {
        $this->servers->endpoint($serverId);
        $names = new TenantNames(strtolower(trim($id)));
        $label = TenantNames::normalizeLabel($label);
        if (trim($password) === '' || str_contains($password, "\0")) {
            throw new RuntimeException('Invalid tenant registration.');
        }

        try {
            $sealed = $this->encrypter->encryptString(json_encode([$names->role, $password], JSON_THROW_ON_ERROR));
            $this->central->transaction(function () use ($names, $label, $serverId, $sealed): void {
                $this->central->table('tenants')->insert([
                    'id' => $names->id,
                    'server_id' => $serverId,
                    'tenancy_db_name' => $names->database,
                    'runtime_credentials' => $sealed,
                ]);
                $this->central->table('domains')->insert(['tenant_id' => $names->id, 'domain' => $label]);
            });
        } catch (Throwable) {
            throw new RuntimeException('Tenant registration failed.');
        }

        return ['id' => $names->id, 'domain' => $label, 'server_id' => $serverId];
    }
}
