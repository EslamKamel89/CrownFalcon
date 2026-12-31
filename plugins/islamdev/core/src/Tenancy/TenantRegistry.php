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
        $id = strtolower(trim($id));
        $label = self::normalizeLabel($label);
        if (! preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $id) || trim($password) === '') {
            throw new RuntimeException('Invalid tenant registration.');
        }

        $suffix = str_replace('-', '', $id);
        try {
            $sealed = $this->encrypter->encryptString(json_encode(['cf_u_'.$suffix, $password], JSON_THROW_ON_ERROR));
            $this->central->transaction(function () use ($id, $label, $serverId, $suffix, $sealed): void {
                $this->central->table('tenants')->insert([
                    'id' => $id,
                    'server_id' => $serverId,
                    'tenancy_db_name' => 'cf_t_'.$suffix,
                    'runtime_credentials' => $sealed,
                ]);
                $this->central->table('domains')->insert(['tenant_id' => $id, 'domain' => $label]);
            });
        } catch (Throwable) {
            throw new RuntimeException('Tenant registration failed.');
        }

        return ['id' => $id, 'domain' => $label, 'server_id' => $serverId];
    }

    /**
     * Normalize one DNS label and reject invalid or reserved platform names.
     *
     * @param  string  $label  Candidate DNS label.
     * @return string Lowercase ASCII label without surrounding whitespace.
     *
     * @throws RuntimeException For invalid or reserved labels.
     */
    public static function normalizeLabel(string $label): string
    {
        $label = strtolower(trim($label));
        if (
            ! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $label)
            || in_array($label, ['www', 'admin', 'api', 'mail', 'assets', 'vite'], true)
        ) {
            throw new RuntimeException('Invalid or reserved tenant label.');
        }

        return $label;
    }
}
