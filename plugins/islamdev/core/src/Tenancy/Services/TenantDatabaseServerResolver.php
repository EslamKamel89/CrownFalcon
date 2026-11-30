<?php

namespace IslamDev\Core\Tenancy\Services;

use InvalidArgumentException;
use PDO;
use SensitiveParameter;

final class TenantDatabaseServerResolver
{
    /**
     * Resolve one configured PostgreSQL server without opening a connection.
     *
     * Input: an optional stable server ID; null selects the configured default.
     * Configuration must contain a valid default, nonempty registry and valid
     * definitions for every server. Unknown IDs never fall back. Empty URL values
     * are required on registry and legacy central/provisioning connections.
     *
     * Output: internal configuration containing a credential-free tenant template
     * and a separate administrator connection, including its secret password.
     * Never serialize/log this result or persist administrator data on a tenant.
     * Does not assign tenants, connect, mutate configuration or cache results.
     *
     * Steps: validate registry/default; reject legacy URL overrides; validate every
     * definition; select explicit/default ID; return only that validated server.
     *
     * @return array{
     *     id: string,
     *     connection: array{driver: string, url: null, host: string, port: int, charset: string, prefix: string, search_path: string, sslmode: string, options: array<int, int>},
     *     administrator: array{driver: string, url: null, host: string, port: int, charset: string, prefix: string, search_path: string, sslmode: string, options: array<int, int>, database: string, username: string, password: string}
     * }
     *
     * @throws InvalidArgumentException With caller-safe text, without configuration values.
     */
    public function resolve(#[SensitiveParameter] ?string $serverId = null): array
    {
        // Read Laravel's loaded settings, which also works when configuration is cached.
        $configuration = config('tenant_servers');

        // Stop if the configuration file did not provide a settings list.
        if (! is_array($configuration)) {
            $this->invalid();
        }

        // Require both expected sections and reject unrecognized top-level settings.
        $this->validateKeys($configuration, ['default', 'servers']);
        // This ID is used only when the caller does not request a particular server.
        $default = $configuration['default'];
        // Keep the server definitions indexed by their stable IDs, such as primary.
        $servers = $configuration['servers'];

        // Require a valid default ID that actually appears in a nonempty server list.
        if (! $this->isIdentifier($default) || ! is_array($servers) || $servers === []
            || ! array_key_exists($default, $servers)) {
            $this->invalid();
        }

        // Check the existing platform and administrator connections for hidden URL overrides.
        foreach (['central', 'provisioning'] as $connection) {
            // A URL can override host and login settings, so only an absent or empty URL is allowed.
            if (! in_array(config("database.connections.{$connection}.url"), [null, ''], true)) {
                $this->invalid();
            }
        }

        $resolved = [];
        // Validate every server, including servers that are not being selected today.
        foreach ($servers as $id => $definition) {
            // Reject names that cannot serve as stable server IDs.
            if (! $this->isIdentifier($id)) {
                $this->invalid();
            }
            // Store a checked, consistently shaped definition under its original ID.
            $resolved[$id] = $this->normalize($id, $definition);
        }

        // Use the default only for a missing request; an empty or unknown request is not a fallback.
        $selected = $serverId ?? $default;
        // Refuse a bad or unknown selection instead of silently choosing another server.
        if (! $this->isIdentifier($selected) || ! array_key_exists($selected, $resolved)) {
            throw new InvalidArgumentException('Tenant database server is not configured.');
        }

        // Return settings only; this does not connect to the server or assign a tenant.
        return $resolved[$selected];
    }

    /**
     * Validate and normalize one definition, keeping administrator credentials separate.
     * The definition is sensitive; invalid values are never included in errors.
     *
     * @return array{id: string, connection: array<string, mixed>, administrator: array<string, mixed>}
     */
    private function normalize(string $id, #[SensitiveParameter] mixed $definition): array
    {
        // Each server must provide named settings rather than a single value.
        if (! is_array($definition)) {
            $this->invalid();
        }
        // Require the supported fields and reject extra routing options that could change the destination.
        $this->validateKeys($definition, ['driver', 'url', 'host', 'port', 'charset', 'search_path', 'sslmode', 'administrator']);

        // Support PostgreSQL with no URL override, UTF-8 text, the public schema and a known SSL mode.
        if ($definition['driver'] !== 'pgsql' || ! in_array($definition['url'], [null, ''], true)
            || $definition['charset'] !== 'utf8' || $definition['search_path'] !== 'public'
            || ! in_array($definition['sslmode'], ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
            $this->invalid();
        }

        // Require an actual host value without trimming or silently rewriting it.
        $host = $this->stringValue($definition['host']);
        // Accept one IP address or hostname; reject host lists, sockets and extra connection instructions.
        if (strlen($host) > 253 || (filter_var($host, FILTER_VALIDATE_IP) === false
            && preg_match('/\A[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*\z/', $host) !== 1)) {
            $this->invalid();
        }

        // Environment variables often supply the port as text rather than a number.
        $port = $definition['port'];
        // Accept only a whole-number port from 1 to 65535, with at most five digits when supplied as text.
        if ((! is_int($port) && (! is_string($port) || preg_match('/\A[0-9]{1,5}\z/', $port) !== 1))
            || (int) $port < 1 || (int) $port > 65535) {
            $this->invalid();
        }

        // Keep the server administrator's login separate from every tenant's restricted login.
        $administrator = $definition['administrator'];
        // Administrator access needs its own named settings.
        if (! is_array($administrator)) {
            $this->invalid();
        }
        // Require exactly the administrator database, login name and password.
        $this->validateKeys($administrator, ['database', 'username', 'password']);
        // This is the administrator's initial connection database, usually postgres, not a tenant database.
        $database = $this->stringValue($administrator['database']);
        // Allow a simple database name up to 63 characters, excluding connection-string fragments.
        if (preg_match('/\A[a-zA-Z_][a-zA-Z0-9_-]{0,62}\z/', $database) !== 1) {
            $this->invalid();
        }
        // Require a nonempty administrator login name.
        $username = $this->stringValue($administrator['username']);
        // Require a nonempty password while preserving its exact characters.
        $password = $this->stringValue($administrator['password']);

        // Build a tenant connection template without any database name or login credentials.
        $connection = [
            // Use PostgreSQL for this server.
            'driver' => 'pgsql',
            // Prevent a connection URL from replacing these explicit settings.
            'url' => null,
            // Use the single host that passed validation.
            'host' => $host,
            // Return the validated port as a number, even if configuration supplied text.
            'port' => (int) $port,
            // Use the character encoding supported by this contract.
            'charset' => 'utf8',
            // Keep table names unchanged by adding no automatic prefix.
            'prefix' => '',
            // Look for tables in the public schema inside the selected database.
            'search_path' => 'public',
            // Preserve the configured SSL policy after checking that it is supported.
            'sslmode' => $definition['sslmode'],
            'options' => [PDO::ATTR_TIMEOUT => 5],
        ];

        // Return the stable identity and keep tenant and administrator settings in separate sections.
        return [
            'id' => $id,
            'connection' => $connection,
            // Reuse the endpoint settings, adding administrator credentials only to this separate section.
            'administrator' => array_merge($connection, [
                'database' => $database,
                'username' => $username,
                'password' => $password,
            ]),
        ];
    }

    private function isIdentifier(mixed $value): bool
    {
        // IDs must start with a lowercase letter and use up to 63 lowercase letters, digits, underscores or hyphens.
        return is_string($value) && preg_match('/\A[a-z][a-z0-9_-]{0,62}\z/', $value) === 1;
    }

    /**
     * Require exactly the supported keys, regardless of their order.
     *
     * @param  array<array-key, mixed>  $values
     * @param  list<string>  $keys
     */
    private function validateKeys(#[SensitiveParameter] array $values, array $keys): void
    {
        // Reject both extra fields and missing fields; the order of fields does not matter.
        if (array_diff(array_keys($values), $keys) !== [] || array_diff($keys, array_keys($values)) !== []) {
            $this->invalid();
        }
    }

    private function stringValue(#[SensitiveParameter] mixed $value): string
    {
        // Reject nontext values, blank text and hidden null characters that can break connection settings.
        if (! is_string($value) || trim($value) === '' || str_contains($value, "\0")) {
            $this->invalid();
        }

        // Preserve the original text, including meaningful spaces in a password.
        return $value;
    }

    private function invalid(): never
    {
        // Report a fixed message without revealing a host, login, password or rejected value.
        throw new InvalidArgumentException('Invalid tenant database server configuration.');
    }
}
