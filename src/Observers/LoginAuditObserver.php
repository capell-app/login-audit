<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Observers;

use Capell\LoginAudit\Actions\ShouldTrackUserIpAddressesAction;
use Capell\LoginAudit\Actions\SummariseLoginAuditUserAgentAction;
use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Support\Facades\Schema;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;

class LoginAuditObserver
{
    /** @var array<string, bool> */
    private static array $hasActivityLookupHashes = [];

    public function saving(AuthenticationLog $authenticationLog): void
    {
        $attributes = $authenticationLog->getAttributes();
        $hasIpAddress = array_key_exists('ip_address', $attributes);
        $shouldTrackIpAddress = ShouldTrackUserIpAddressesAction::run();

        $this->fillActivityLookupHashes(
            $authenticationLog,
            $attributes['ip_address'] ?? null,
            $hasIpAddress,
            $shouldTrackIpAddress,
        );

        if ($authenticationLog->isDirty('user_agent')) {
            $userAgent = $authenticationLog->getAttribute('user_agent');
            $authenticationLog->setAttribute('user_agent', SummariseLoginAuditUserAgentAction::run(is_string($userAgent) ? $userAgent : null));
        }

        if ($hasIpAddress) {
            unset($authenticationLog->ip_address);
        }
    }

    public function creating(AuthenticationLog $authenticationLog): void
    {
        $authenticationLog->last_seen_at = $authenticationLog->login_at;
    }

    public function updating(AuthenticationLog $authenticationLog): void
    {
        if ($authenticationLog->isDirty('logout_at')) {
            $authenticationLog->last_seen_at = $authenticationLog->logout_at;
        }
    }

    private function fillActivityLookupHashes(
        AuthenticationLog $authenticationLog,
        mixed $ipAddress,
        bool $hasIpAddress,
        bool $shouldTrackIpAddress,
    ): void {
        if (! $this->hasActivityLookupHashes()) {
            return;
        }

        if (! $shouldTrackIpAddress) {
            $authenticationLog->setAttribute('ip_address_hash', null);
        } elseif ($hasIpAddress) {
            $authenticationLog->setAttribute('ip_address_hash', LoginAudit::ipAddressHash($ipAddress));
        }

        // Activity/logout writes must retain the original request fingerprint,
        // rather than hashing the stored coarse summary on each save.
        if ($authenticationLog->isDirty('user_agent')) {
            $authenticationLog->setAttribute('user_agent_hash', LoginAudit::userAgentHash($authenticationLog->getAttribute('user_agent')));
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
