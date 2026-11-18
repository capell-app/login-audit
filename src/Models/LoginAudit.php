<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Models;

use Capell\LoginAudit\Database\Factories\LoginAuditFactory;
use Capell\LoginAudit\Observers\LoginAuditObserver;
use Capell\LoginAudit\Observers\ProcessCreatedLoginAuditObserver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Override;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;
use UnexpectedValueException;

/**
 * @property int $id
 * @property string|null $authenticatable_type
 * @property int|null $authenticatable_id
 * @property string|null $identifier_hash
 * @property string|null $ip_address_hash
 * @property string|null $user_agent
 * @property string|null $user_agent_hash
 * @property string|null $device_id
 * @property string|null $device_name
 * @property bool $is_trusted
 * @property CarbonImmutable|null $login_at
 * @property bool $login_successful
 * @property CarbonImmutable|null $logout_at
 * @property bool $cleared_by_user
 * @property array<array-key, mixed>|null $location
 * @property CarbonImmutable|null $last_activity_at
 * @property CarbonImmutable|null $last_seen_at
 * @property bool $is_suspicious
 * @property string|null $suspicious_reason
 * @property-read Model|null $authenticatable
 *
 * @method static Builder<static>|LoginAudit active()
 * @method static LoginAuditFactory factory($count = null, $state = [])
 * @method static Builder<static>|LoginAudit failed()
 * @method static Builder<static>|LoginAudit forUser($user)
 * @method static Builder<static>|LoginAudit fromDevice(string $deviceId)
 * @method static Builder<static>|LoginAudit fromIp(string $ip)
 * @method static Builder<static>|LoginAudit recent(int $days = 7)
 * @method static Builder<static>|LoginAudit successful()
 * @method static Builder<static>|LoginAudit suspicious()
 * @method static Builder<static>|LoginAudit trusted()
 * @method static Builder<static>|LoginAudit whereAuthenticatableId($value)
 * @method static Builder<static>|LoginAudit whereAuthenticatableType($value)
 * @method static Builder<static>|LoginAudit whereClearedByUser($value)
 * @method static Builder<static>|LoginAudit whereId($value)
 * @method static Builder<static>|LoginAudit whereIpAddress($value)
 * @method static Builder<static>|LoginAudit whereIpAddressHash($value)
 * @method static Builder<static>|LoginAudit whereLastSeenAt($value)
 * @method static Builder<static>|LoginAudit whereLocation($value)
 * @method static Builder<static>|LoginAudit whereLoginAt($value)
 * @method static Builder<static>|LoginAudit whereLoginSuccessful($value)
 * @method static Builder<static>|LoginAudit whereLogoutAt($value)
 * @method static Builder<static>|LoginAudit whereUserAgent($value)
 * @method static Builder<static>|LoginAudit whereUserAgentHash($value)
 *
 * @mixin Model
 */
#[ObservedBy([LoginAuditObserver::class, ProcessCreatedLoginAuditObserver::class])]
class LoginAudit extends AuthenticationLog
{
    /** @use HasFactory<LoginAuditFactory> */
    use HasFactory;

    public $timestamps = false;

    protected static string $factory = LoginAuditFactory::class;

    public static function ipAddressHash(mixed $ipAddress): ?string
    {
        if (! is_string($ipAddress) || trim($ipAddress) === '') {
            return null;
        }

        return self::keyedHash(trim($ipAddress));
    }

    public static function userAgentHash(mixed $userAgent): ?string
    {
        if (! is_string($userAgent) || trim($userAgent) === '') {
            return null;
        }

        return self::keyedHash($userAgent);
    }

    /**
     * Keyed hash of a submitted login identifier, normalised so that case and surrounding whitespace do not split one account's attempts.
     */
    public static function identifierHash(mixed $identifier): ?string
    {
        if (! is_string($identifier) || trim($identifier) === '') {
            return null;
        }

        return self::keyedHash('identifier:' . mb_strtolower(trim($identifier)));
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function getCasts(): array
    {
        return [
            ...$this->casts,
            'login_at' => 'immutable_datetime',
            'logout_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
        ];
    }

    private static function keyedHash(string $value): string
    {
        $secret = config('login-audit.hash_secret') ?: config('app.key');

        if (! is_string($secret)) {
            throw new UnexpectedValueException('Login audit hashing requires a string secret.');
        }

        return hash_hmac('sha256', $value, $secret);
    }
}
