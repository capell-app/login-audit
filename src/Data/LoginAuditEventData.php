<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Data;

use Capell\LoginAudit\Enums\LoginAuditOutcome;
use Capell\LoginAudit\Enums\LoginAuditSessionState;
use Capell\LoginAudit\Models\LoginAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;
use JsonException;
use Spatie\LaravelData\Data;

/**
 * A readable event summary for one recorded authentication attempt.
 *
 * The stored row is optimised for capture: booleans, a keyed IP fingerprint,
 * and a JSON blob of detection findings. Operators investigating an incident
 * need an outcome, a session state, and decoded findings, so that translation
 * happens here once instead of inside table column closures.
 *
 * The projection performs no queries of its own; callers eager-load the
 * authenticatable relation so a table page stays bounded.
 */
final class LoginAuditEventData extends Data
{
    /**
     * @param  list<string>  $suspiciousFindings
     */
    public function __construct(
        public readonly int|string|null $id,
        public readonly LoginAuditOutcome $outcome,
        public readonly LoginAuditSessionState $sessionState,
        public readonly ?CarbonImmutable $occurredAt,
        public readonly ?CarbonImmutable $lastActivityAt,
        public readonly ?CarbonImmutable $endedAt,
        public readonly ?string $userName,
        public readonly bool $userMissing,
        public readonly ?string $deviceLabel,
        public readonly ?string $userAgent,
        public readonly bool $isTrusted,
        public readonly ?string $location,
        public readonly ?string $ipFingerprint,
        public readonly ?string $ipFingerprintShort,
        public readonly bool $ipTrackingUnavailable,
        public readonly bool $isSuspicious,
        public readonly array $suspiciousFindings,
    ) {}

    public static function fromRecord(LoginAudit $record): self
    {
        // A no-op when the caller eager-loaded the relation, which both the
        // resource table and the user relation manager do.
        $record->loadMissing('authenticatable');

        $authenticatable = $record->getRelation('authenticatable');
        $userName = $authenticatable instanceof Model
            ? self::stringOrNull($authenticatable->getAttribute('name'))
            : null;

        $successful = (bool) $record->login_successful;
        $fingerprint = self::stringOrNull($record->ip_address_hash);
        $userAgent = self::stringOrNull($record->user_agent);

        return new self(
            id: self::identifier($record),
            outcome: LoginAuditOutcome::fromSuccessful($successful),
            sessionState: self::sessionState($record, $successful),
            occurredAt: $record->login_at,
            lastActivityAt: $record->last_activity_at,
            endedAt: $record->logout_at,
            userName: $userName,
            userMissing: ! $authenticatable instanceof Model || $userName === null,
            deviceLabel: self::stringOrNull($record->getAttribute('device_name')) ?? self::browserFromUserAgent($userAgent),
            userAgent: $userAgent,
            isTrusted: (bool) $record->getAttribute('is_trusted'),
            location: self::location($record),
            ipFingerprint: $fingerprint,
            ipFingerprintShort: self::abbreviate($fingerprint),
            ipTrackingUnavailable: $fingerprint === null,
            isSuspicious: (bool) $record->getAttribute('is_suspicious'),
            suspiciousFindings: self::findings($record),
        );
    }

    public function outcomeLabel(): string
    {
        return $this->outcome->label();
    }

    public function userLabel(): string
    {
        return $this->userMissing
            ? (string) __('capell-admin::generic.missing')
            : (string) $this->userName;
    }

    public function deviceLabelOrMissing(): string
    {
        return $this->deviceLabel ?? (string) __('capell-admin::generic.missing');
    }

    public function ipFingerprintLabel(): string
    {
        if ($this->ipTrackingUnavailable) {
            return (string) __('capell-login-audit::settings.ip_fingerprint_untracked');
        }

        return (string) $this->ipFingerprintShort;
    }

    /**
     * A single-line summary of every decoded detection finding.
     */
    public function suspiciousSummary(): ?string
    {
        if (! $this->isSuspicious) {
            return null;
        }

        return $this->suspiciousFindings === []
            ? (string) __('capell-login-audit::settings.suspicious_unspecified')
            : implode(' · ', $this->suspiciousFindings);
    }

    private static function sessionState(LoginAudit $record, bool $successful): LoginAuditSessionState
    {
        if (! $successful) {
            return LoginAuditSessionState::NotApplicable;
        }

        return $record->logout_at === null
            ? LoginAuditSessionState::Active
            : LoginAuditSessionState::Ended;
    }

    /**
     * @return list<string>
     */
    private static function findings(LoginAudit $record): array
    {
        $reason = $record->getAttribute('suspicious_reason');

        if (! is_string($reason) || trim($reason) === '') {
            return [];
        }

        try {
            $decoded = json_decode($reason, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // Legacy rows stored a plain sentence rather than typed findings.
            return [trim($reason)];
        }

        if (! is_array($decoded)) {
            return [trim($reason)];
        }

        $messages = [];

        foreach ($decoded as $finding) {
            if (! is_array($finding)) {
                continue;
            }

            $message = self::findingText($finding)
                ?? self::stringOrNull($finding['message'] ?? null)
                ?? self::stringOrNull($finding['type'] ?? null);

            if ($message !== null) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    /**
     * What was found, in the language of whoever reads it. The stored sentence is in the language of the sign-in.
     *
     * @param  array<array-key, mixed>  $finding
     */
    private static function findingText(array $finding): ?string
    {
        $type = $finding['type'] ?? null;
        $key = is_string($type) ? 'capell-login-audit::detection.' . $type : null;
        $numbers = array_filter([
            'count' => $finding['count'] ?? null,
            'minutes' => $finding['window_minutes'] ?? null,
            'hour' => $finding['hour'] ?? null,
        ], is_scalar(...));
        $needed = match ($type) {
            'multiple_failed_logins' => ['count', 'minutes'],
            'unusual_login_time' => ['hour'],
            default => [],
        };

        // A row from before a number was kept has only its sentence.
        if ($key === null || ! Lang::has($key) || array_diff($needed, array_keys($numbers)) !== []) {
            return null;
        }

        return self::stringOrNull(__($key, array_map(strval(...), $numbers)));
    }

    private static function location(LoginAudit $record): ?string
    {
        $location = $record->location;

        if (! is_array($location)) {
            return null;
        }

        $parts = array_values(array_filter([
            self::stringOrNull($location['city'] ?? null),
            self::stringOrNull($location['state'] ?? null),
            self::stringOrNull($location['country'] ?? null),
        ]));

        return $parts === [] ? null : implode(', ', $parts);
    }

    private static function abbreviate(?string $fingerprint): ?string
    {
        if ($fingerprint === null) {
            return null;
        }

        return mb_strlen($fingerprint) <= 12
            ? $fingerprint
            : mb_substr($fingerprint, 0, 12) . '…';
    }

    /**
     * A coarse browser name, used only when no device name was captured.
     */
    private static function browserFromUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null) {
            return null;
        }

        foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Opera' => 'Opera', 'Internet Explorer' => 'Internet Explorer', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'] as $needle => $label) {
            if (str_contains($userAgent, $needle)) {
                return $label;
            }
        }

        return null;
    }

    private static function identifier(LoginAudit $record): int|string|null
    {
        $key = $record->getKey();

        return is_int($key) || is_string($key) ? $key : null;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
