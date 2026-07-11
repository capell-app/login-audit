<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Observers;

use Capell\LoginAudit\Actions\ShouldTrackUserIpAddressesAction;
use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Support\Facades\Schema;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;

class LoginAuditObserver
{
    private static ?bool $hasActivityLookupHashes = null;

    public function saving(AuthenticationLog $authenticationLog): void
    {
        $attributes = $authenticationLog->getAttributes();
        $hasIpAddress = array_key_exists('ip_address', $attributes);
        $shouldTrackIpAddress = resolve(ShouldTrackUserIpAddressesAction::class)->handle();

        $this->fillActivityLookupHashes(
            $authenticationLog,
            $attributes['ip_address'] ?? null,
            $hasIpAddress,
            $shouldTrackIpAddress,
        );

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

        $authenticationLog->setAttribute('user_agent_hash', LoginAudit::userAgentHash($authenticationLog->getAttribute('user_agent')));
    }

    private function hasActivityLookupHashes(): bool
    {
        if (self::$hasActivityLookupHashes !== null) {
            return self::$hasActivityLookupHashes;
        }

        $tableName = (new LoginAudit)->getTable();

        return self::$hasActivityLookupHashes = Schema::hasColumn($tableName, 'ip_address_hash')
            && Schema::hasColumn($tableName, 'user_agent_hash');
    }
}
