<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Models;

use Capell\LoginAudit\Database\Factories\LoginAuditFactory;
use Capell\LoginAudit\Observers\LoginAuditObserver;
use Capell\LoginAudit\Observers\ProcessCreatedLoginAuditObserver;
use Capell\LoginAudit\Support\Hashing\LoginAuditHashSecrets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Override;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;

/**
 * @property int $id
 * @property string|null $authenticatable_type
 * @property int|null $authenticatable_id
 * @property string|null $identifier_hash
 * @property string|null $hash_key_id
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
 * @method static Builder<static>|LoginAudit whereKeyedHash(string $column, list<string> $hashes)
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

    /** @var array<string, true> */
    private static array $availableTables = [];

    /**
     * Whether the audit table exists. Sign-in, sign-out and failed-attempt
     * listeners check this first, so an enabled package whose table is missing
     * (rolled back, or migrations unfinished) never stops anyone signing in.
     * Only a present table is remembered, so a later migration is picked up.
     */
    public static function tableIsAvailable(): bool
    {
        $model = new self;
        $connection = $model->getConnection();
        $cacheKey = $connection->getName() . ':' . $connection->getDatabaseName() . ':' . $model->getTable();

        if (isset(self::$availableTables[$cacheKey])) {
            return true;
        }

        if (! Schema::connection($connection->getName())->hasTable($model->getTable())) {
            return false;
        }

        self::$availableTables[$cacheKey] = true;

        return true;
    }

    public static function ipAddressHash(mixed $ipAddress): ?string
    {
        $value = self::normalisedIpAddress($ipAddress);

        return $value === null ? null : self::keyedHash($value);
    }

    /**
     * Every hash this IP address may be stored under: the current secret first, then each previous secret.
     *
     * @return list<string>
     */
    public static function ipAddressHashes(mixed $ipAddress): array
    {
        $value = self::normalisedIpAddress($ipAddress);

        return $value === null ? [] : self::keyedHashes($value);
    }

    public static function userAgentHash(mixed $userAgent): ?string
    {
        $value = self::normalisedUserAgent($userAgent);

        return $value === null ? null : self::keyedHash($value);
    }

    /**
     * @return list<string>
     */
    public static function userAgentHashes(mixed $userAgent): array
    {
        $value = self::normalisedUserAgent($userAgent);

        return $value === null ? [] : self::keyedHashes($value);
    }

    /**
     * Keyed hash of a submitted login identifier, normalised so that case and surrounding whitespace do not split one account's attempts.
     */
    public static function identifierHash(mixed $identifier): ?string
    {
        $value = self::normalisedIdentifier($identifier);

        return $value === null ? null : self::keyedHash($value);
    }

    /**
     * @return list<string>
     */
    public static function identifierHashes(mixed $identifier): array
    {
        $value = self::normalisedIdentifier($identifier);

        return $value === null ? [] : self::keyedHashes($value);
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

    /**
     * Matches rows whose keyed hash column holds any of the candidate hashes, or a null hash when there is nothing to hash.
     *
     * @param  Builder<self>  $query
     * @param  list<string>  $hashes
     * @return Builder<self>
     */
    protected function scopeWhereKeyedHash(Builder $query, string $column, array $hashes): Builder
    {
        return $hashes === [] ? $query->whereNull($column) : $query->whereIn($column, $hashes);
    }

    private static function normalisedIpAddress(mixed $ipAddress): ?string
    {
        return is_string($ipAddress) && trim($ipAddress) !== '' ? trim($ipAddress) : null;
    }

    private static function normalisedUserAgent(mixed $userAgent): ?string
    {
        return is_string($userAgent) && trim($userAgent) !== '' ? $userAgent : null;
    }

    private static function normalisedIdentifier(mixed $identifier): ?string
    {
        return is_string($identifier) && trim($identifier) !== ''
            ? 'identifier:' . mb_strtolower(trim($identifier))
            : null;
    }

    private static function keyedHash(string $value): string
    {
        return hash_hmac('sha256', $value, LoginAuditHashSecrets::current());
    }

    /**
     * @return list<string>
     */
    private static function keyedHashes(string $value): array
    {
        return array_map(
            static fn (string $secret): string => hash_hmac('sha256', $value, $secret),
            LoginAuditHashSecrets::candidates(),
        );
    }
}
