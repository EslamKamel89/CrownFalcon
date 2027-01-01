<?php

declare(strict_types=1);

namespace IslamDev\Core\Tenancy;

use JsonException;
use RuntimeException;
use SensitiveParameter;

/** The same canonical UUID determines every physical name, independent of the domain. */
final readonly class TenantNames {
    public string $role;

    public string $database;

    /**
     * @param  string  $id  Lowercase, hyphenated tenant UUID.
     *
     * @throws RuntimeException When the identifier cannot safely determine both SQL names.
     */
    public function __construct(public string $id) {
        if (! preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $id)) {
            throw new RuntimeException('Invalid tenant UUID.');
        }

        $suffix = str_replace('-', '', $id);
        $this->role = 'cf_u_' . $suffix;
        $this->database = 'cf_t_' . $suffix;
    }

    /**
     * @param  string  $label  Candidate subdomain without the platform suffix.
     * @return string Trimmed lowercase ASCII label.
     *
     * @throws RuntimeException For invalid or reserved labels.
     */
    public static function normalizeLabel(string $label): string {
        $label = strtolower(trim($label));
        if (
            ! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $label)
            || in_array($label, ['www', 'admin', 'api', 'mail', 'assets', 'vite'], true)
        ) {
            throw new RuntimeException('Invalid or reserved tenant label.');
        }

        return $label;
    }

    /**
     * @param  string  $plaintext  Decrypted JSON pair from the registry.
     * @return string Password for this tenant's role only.
     *
     * @throws JsonException For malformed JSON.
     * @throws RuntimeException For a different role or unusable credentials.
     */
    public function runtimePassword(#[SensitiveParameter] string $plaintext): string {
        $pair = json_decode($plaintext, false, 3, JSON_THROW_ON_ERROR);
        if (
            ! is_array($pair) || count($pair) !== 2 || $pair[0] !== $this->role
            || ! is_string($pair[1]) || trim($pair[1]) === '' || str_contains($pair[1], "\0")
        ) {
            throw new RuntimeException('Invalid login pair.');
        }

        return $pair[1];
    }
}
