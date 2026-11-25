<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Support\Hashing;

use UnexpectedValueException;

/**
 * Resolves the secrets that key the stored login audit hashes.
 *
 * New hashes are always written with the current secret. Lookups also accept
 * hashes written under a previous secret, so a rotated secret keeps matching
 * retained rows until the retention window has purged them.
 */
final class LoginAuditHashSecrets
{
    public static function current(): string
    {
        $secret = config('login-audit.hash_secret') ?: config('app.key');

        if (! is_string($secret) || $secret === '') {
            throw new UnexpectedValueException('Login audit hashing requires a string secret.');
        }

        return $secret;
    }

    /**
     * Previous secrets still accepted for lookups, never including the current one.
     *
     * When the hash secret falls back to APP_KEY, Laravel's APP_PREVIOUS_KEYS are
     * previous hash secrets too, because rotating APP_KEY rotates this secret.
     *
     * @return list<string>
     */
    public static function previous(): array
    {
        $current = self::current();
        $previous = self::secretList(config('login-audit.previous_hash_secrets'));

        if (self::usesAppKeyFallback()) {
            $previous = [...$previous, ...self::secretList(config('app.previous_keys'))];
        }

        return array_values(array_unique(array_filter(
            $previous,
            static fn (string $secret): bool => $secret !== $current,
        )));
    }

    /**
     * The current secret first, then every previous secret.
     *
     * @return non-empty-list<string>
     */
    public static function candidates(): array
    {
        return [self::current(), ...self::previous()];
    }

    public static function usesAppKeyFallback(): bool
    {
        $configured = config('login-audit.hash_secret');

        return ! is_string($configured) || $configured === '' || $configured === config('app.key');
    }

    /**
     * A short, non-reversible identifier for a secret, stored on each row so the
     * operator can tell which secret wrote it without the secret ever being stored.
     */
    public static function keyId(string $secret): string
    {
        return substr(hash_hmac('sha256', 'capell-login-audit-hash-key-id', $secret), 0, 16);
    }

    public static function currentKeyId(): string
    {
        return self::keyId(self::current());
    }

    /**
     * @return list<string>
     */
    public static function previousKeyIds(): array
    {
        return array_map(self::keyId(...), self::previous());
    }

    /**
     * @return list<string>
     */
    private static function secretList(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return [];
        }

        $secrets = [];

        foreach ($value as $secret) {
            if (is_string($secret) && trim($secret) !== '') {
                $secrets[] = trim($secret);
            }
        }

        return $secrets;
    }
}
