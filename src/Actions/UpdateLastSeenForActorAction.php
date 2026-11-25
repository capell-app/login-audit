<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

final class UpdateLastSeenForActorAction
{
    use AsFake;
    use AsObject;

    private const string SESSION_CACHE_PREFIX = 'capell-login-audit.last-seen-audit.';

    /** @var array<string, bool> */
    private static array $hasActivityLookupHashes = [];

    public function handle(Model $actor, Request $request, ?CarbonImmutable $now = null): ?LoginAudit
    {
        $trackedAt = $now ?? CarbonImmutable::now();
        $ipAddress = ResolveLoginAuditIpAddressAction::run($request);
        $ipAddress = is_string($ipAddress) ? $ipAddress : null;

        $requestUserAgent = $request->userAgent();
        $userAgent = is_string($requestUserAgent) ? $requestUserAgent : '';
        // The current secret's hash comes first; previous secrets keep pre-rotation rows matching.
        $ipAddressHashes = LoginAudit::ipAddressHashes($ipAddress);
        $userAgentHashes = LoginAudit::userAgentHashes($userAgent);
        $ipAddressHash = $ipAddressHashes[0] ?? null;
        $userAgentHash = $userAgentHashes[0] ?? null;

        $audit = $this->cachedAudit($actor, $request, $trackedAt, $ipAddress, $userAgent, $ipAddressHashes, $userAgentHashes)
            ?? $this->latestMatchingAudit($actor, $trackedAt, $ipAddress, $userAgent, $ipAddressHashes, $userAgentHashes);

        if (! $audit instanceof LoginAudit) {
            return null;
        }

        $this->rememberAudit($actor, $request, $ipAddressHash, $userAgentHash, $audit);

        if (! $this->shouldUpdate($audit, $trackedAt)) {
            return $audit;
        }

        $audit->last_seen_at = $trackedAt;
        $audit->last_activity_at = $trackedAt;
        $audit->save();

        return $audit;
    }

    /**
     * @param  list<string>  $ipAddressHashes
     * @param  list<string>  $userAgentHashes
     */
    private function latestMatchingAudit(
        Model $actor,
        CarbonImmutable $trackedAt,
        ?string $ipAddress,
        string $userAgent,
        array $ipAddressHashes,
        array $userAgentHashes,
    ): ?LoginAudit {
        /** @var LoginAudit|null $audit */
        $audit = LoginAudit::query()
            ->where('authenticatable_type', $actor->getMorphClass())
            ->where('authenticatable_id', $actor->getKey())
            ->where('login_successful', true)
            ->whereNull('logout_at')
            ->when($this->hasActivityLookupHashes(), fn (Builder $query): Builder => $query
                ->whereKeyedHash('ip_address_hash', $ipAddressHashes)
                ->whereKeyedHash('user_agent_hash', $userAgentHashes), fn (Builder $query): Builder => $query
                ->when(
                    $ipAddress === null,
                    fn (Builder $query): Builder => $query->whereNull('ip_address'),
                    fn (Builder $query): Builder => $query->where('ip_address', $ipAddress),
                )
                ->where('user_agent', $userAgent))
            ->where('login_at', '<', $trackedAt)
            ->latest('login_at')
            ->orderByDesc('id')
            ->first();

        return $audit;
    }

    /**
     * @param  list<string>  $ipAddressHashes
     * @param  list<string>  $userAgentHashes
     */
    private function cachedAudit(
        Model $actor,
        Request $request,
        CarbonImmutable $trackedAt,
        ?string $ipAddress,
        string $userAgent,
        array $ipAddressHashes,
        array $userAgentHashes,
    ): ?LoginAudit {
        if (! $request->hasSession(skipIfUninitialized: true)) {
            return null;
        }

        $cacheKey = $this->sessionCacheKey($actor, $ipAddressHashes[0] ?? null, $userAgentHashes[0] ?? null);
        $cachedAuditId = $request->session()->get($cacheKey);

        if (! is_int($cachedAuditId) && (! is_string($cachedAuditId) || ! ctype_digit($cachedAuditId))) {
            return null;
        }

        /** @var LoginAudit|null $audit */
        $audit = LoginAudit::query()->whereKey((int) $cachedAuditId)->first();

        if (! $audit instanceof LoginAudit || ! $this->matchesAudit($audit, $actor, $trackedAt, $ipAddress, $userAgent, $ipAddressHashes, $userAgentHashes)) {
            $request->session()->forget($cacheKey);

            return null;
        }

        return $audit;
    }

    private function rememberAudit(
        Model $actor,
        Request $request,
        ?string $ipAddressHash,
        ?string $userAgentHash,
        LoginAudit $audit,
    ): void {
        if (! $request->hasSession(skipIfUninitialized: true)) {
            return;
        }

        $request->session()->put(
            $this->sessionCacheKey($actor, $ipAddressHash, $userAgentHash),
            $audit->getKey(),
        );
    }

    /**
     * @param  list<string>  $ipAddressHashes
     * @param  list<string>  $userAgentHashes
     */
    private function matchesAudit(
        LoginAudit $audit,
        Model $actor,
        CarbonImmutable $trackedAt,
        ?string $ipAddress,
        string $userAgent,
        array $ipAddressHashes,
        array $userAgentHashes,
    ): bool {
        $actorKey = $actor->getKey();
        if (
            $audit->authenticatable_type !== $actor->getMorphClass()
            || ! is_int($actorKey) && ! is_string($actorKey)
            || (string) $audit->authenticatable_id !== (string) $actorKey
            || ! $audit->login_successful
            || $audit->logout_at !== null
            || $audit->login_at === null
            || $audit->login_at->greaterThanOrEqualTo($trackedAt)
        ) {
            return false;
        }

        if ($this->hasActivityLookupHashes()) {
            return $this->matchesKeyedHash($audit->ip_address_hash, $ipAddressHashes)
                && $this->matchesKeyedHash($audit->user_agent_hash, $userAgentHashes);
        }

        return $audit->ip_address === $ipAddress
            && $audit->user_agent === $userAgent;
    }

    /**
     * A row written under a previous hash secret still matches after rotation.
     *
     * @param  list<string>  $candidates
     */
    private function matchesKeyedHash(?string $storedHash, array $candidates): bool
    {
        return $candidates === [] ? $storedHash === null : in_array($storedHash, $candidates, true);
    }

    private function sessionCacheKey(Model $actor, ?string $ipAddressHash, ?string $userAgentHash): string
    {
        $actorKey = $actor->getKey();

        return self::SESSION_CACHE_PREFIX . hash('sha256', json_encode([
            'type' => $actor->getMorphClass(),
            'id' => is_int($actorKey) || is_string($actorKey) ? (string) $actorKey : '',
            'ip' => $ipAddressHash,
            'agent' => $userAgentHash,
        ], JSON_THROW_ON_ERROR));
    }

    private function shouldUpdate(LoginAudit $audit, CarbonImmutable $trackedAt): bool
    {
        if ($audit->last_seen_at === null) {
            return true;
        }

        $graceSeconds = $this->activityUpdateGraceSeconds();
        if ($graceSeconds <= 0) {
            return true;
        }

        return $audit->last_seen_at->lessThanOrEqualTo($trackedAt->subSeconds($graceSeconds));
    }

    private function activityUpdateGraceSeconds(): int
    {
        try {
            /** @var LoginAuditSettings $settings */
            $settings = resolve(LoginAuditSettings::class);

            return max(0, $settings->activity_update_grace_seconds);
        } catch (Throwable) {
            return 60;
        }
    }

    private function hasActivityLookupHashes(): bool
    {
        $model = new LoginAudit;
        $connection = $model->getConnection();
        // Keyed by connection + database: tests clone and swap databases within
        // one process, so a process-lifetime boolean cached against an earlier
        // (possibly unmigrated) database poisons every later lookup with the
        // wrong column set.
        $cacheKey = $connection->getName() . ':' . $connection->getDatabaseName();

        if (array_key_exists($cacheKey, self::$hasActivityLookupHashes)) {
            return self::$hasActivityLookupHashes[$cacheKey];
        }

        $tableName = $model->getTable();

        return self::$hasActivityLookupHashes[$cacheKey] = Schema::hasColumn($tableName, 'ip_address_hash')
            && Schema::hasColumn($tableName, 'user_agent_hash');
    }
}
