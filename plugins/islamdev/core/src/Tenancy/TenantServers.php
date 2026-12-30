<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy;

use RuntimeException;
use SensitiveParameter;
use SensitiveParameterValue;

/** Resolve stable server IDs without carrying any database login. */
final class TenantServers
{
    /**
     * Receive endpoint configuration only. Validate a server before every use.
     *
     * @param  array<string, array{host: ?string, port: int|string}>  $servers  Trusted PostgreSQL endpoints.
     */
    public function __construct(private readonly array $servers) {}

    /**
     * Resolve an explicit assignment without falling back to another server.
     *
     * @param  string  $id  Stable, case-sensitive server identifier.
     * @return array{host: string, port: int} Verified destination without credentials.
     *
     * @throws RuntimeException For an absent, invalid or aliased destination.
     */
    public function endpoint(string $id): array
    {
        $host = $this->servers[$id]['host'] ?? null;
        $port = filter_var($this->servers[$id]['port'] ?? null, FILTER_VALIDATE_INT);
        if (! preg_match('/^[a-z][a-z0-9_-]{0,62}$/D', $id)
            || ! is_string($host) || str_ends_with($host, '.') || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || $port === false || $port < 1 || $port > 65535) {
            throw new RuntimeException('Tenant server is unavailable.');
        }

        foreach ($this->servers as $other => $server) {
            if ($other !== $id && strcasecmp($host, $server['host'] ?? '') === 0 && (int) $server['port'] === $port) {
                throw new RuntimeException('Ambiguous tenant server assignment.');
            }
        }

        return ['host' => $host, 'port' => $port];
    }

    /**
     * Select an operator-supplied login only for the requested provisioning server.
     * Never merge these secrets into the registry, runtime endpoint or cached config.
     *
     * @param  string  $id  Explicit provisioning target.
     * @param  array<string, array{username: string, password: string}>  $logins  Server-specific operator secrets.
     * @return SensitiveParameterValue Non-serializable username and password for the provisioning caller.
     *
     * @throws RuntimeException For an unknown target, absent login or restricted tenant role.
     */
    public function provisioningLogin(string $id, #[SensitiveParameter] array $logins): SensitiveParameterValue
    {
        $this->endpoint($id);
        $username = $logins[$id]['username'] ?? null;
        $password = $logins[$id]['password'] ?? null;
        if (! is_string($username) || trim($username) === '' || str_starts_with(strtolower(trim($username)), 'cf_u_')
            || ! is_string($password) || trim($password) === '') {
            throw new RuntimeException('Provisioning login unavailable.');
        }

        return new SensitiveParameterValue(['username' => $username, 'password' => $password]);
    }
}
