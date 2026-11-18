<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Rappasoft\LaravelAuthenticationLog\Helpers\DeviceFingerprint;

/**
 * Records a failed attempt that matched no account as an actorless row.
 *
 * The submitted identifier is never stored: only its keyed hash, so repeated
 * attempts can be correlated and erased with the data subject without keeping
 * the raw email address of someone who may not hold an account.
 *
 * Writes are limited per client address so a flood of guesses cannot fill the
 * table; attempts over the limit are dropped, not queued.
 *
 * @method static LoginAudit|null run(Failed $event, Request $request)
 */
final class RecordUnknownAccountLoginAttemptAction
{
    use AsFake;
    use AsObject;

    /**
     * @var list<string>
     */
    private const array IDENTIFIER_KEYS = ['email', 'username', 'login', 'identifier'];

    public function handle(Failed $event, Request $request): ?LoginAudit
    {
        if ($event->user !== null) {
            return null;
        }

        $identifierHash = LoginAudit::identifierHash($this->identifier($event->credentials));

        if ($identifierHash === null) {
            return null;
        }

        if (! $this->withinRateLimit($request)) {
            return null;
        }

        $loginAudit = new LoginAudit;
        $loginAudit->forceFill([
            'authenticatable_type' => null,
            'authenticatable_id' => null,
            'identifier_hash' => $identifierHash,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'device_id' => DeviceFingerprint::generate($request),
            'device_name' => DeviceFingerprint::generateDeviceName($request),
            'login_at' => now(),
            'login_successful' => false,
        ])->save();

        return $loginAudit;
    }

    private function withinRateLimit(Request $request): bool
    {
        $maxAttempts = max(1, Config::integer('login-audit.unknown_account_rate_limit.max_attempts', 30));
        $decaySeconds = max(1, Config::integer('login-audit.unknown_account_rate_limit.decay_seconds', 60));

        return RateLimiter::attempt(
            key: 'login-audit:unknown-account:' . LoginAudit::ipAddressHash($request->ip()),
            maxAttempts: $maxAttempts,
            callback: static fn (): bool => true,
            decaySeconds: $decaySeconds,
        ) === true;
    }

    /**
     * @param  array<array-key, mixed>  $credentials
     */
    private function identifier(array $credentials): ?string
    {
        foreach (self::IDENTIFIER_KEYS as $key) {
            if (isset($credentials[$key]) && is_string($credentials[$key])) {
                return $credentials[$key];
            }
        }

        return null;
    }
}
