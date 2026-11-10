<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Security;

use Capell\Core\Contracts\Security\SecurityWeaknessCheck;
use Capell\Core\Data\Security\SecurityPostureInventoryData;
use Capell\Core\Data\Security\SecurityWeaknessFindingData;
use Capell\Core\Enums\Security\SecurityFindingSource;
use Capell\Core\Enums\Security\SecurityWeaknessSeverity;
use Override;

/** Missing observations produce an incomplete finding rather than a silent resolution. */
final class LoginAuditPurgeStaleCheck implements SecurityWeaknessCheck
{
    #[Override]
    public function weaknessId(): string
    {
        return 'login_audit.purge_stale';
    }

    #[Override]
    public function detect(SecurityPostureInventoryData $inventory): array
    {
        $stale = $inventory->flag('login_audit.purge_stale');
        if ($stale === false) {
            return [];
        }

        return [$this->finding('purge', ['observation' => is_bool($stale) ? 'known' : 'missing', 'last_purged_at' => $inventory->flag('login_audit.last_purged_at'), 'retention_days' => $inventory->flag('login_audit.retention_days'), 'grace_hours' => $inventory->flag('login_audit.purge_grace_hours')])];
    }

    /** @param array<string, mixed> $evidence */
    private function finding(string $key, array $evidence): SecurityWeaknessFindingData
    {
        return new SecurityWeaknessFindingData(
            weaknessId: $this->weaknessId(),
            fingerprint: SecurityWeaknessFindingData::fingerprintFor($this->weaknessId(), $key),
            severity: SecurityWeaknessSeverity::Medium,
            source: SecurityFindingSource::Builtin,
            title: __('capell-login-audit::security.title'),
            summary: __('capell-login-audit::security.summary'),
            evidence: $evidence,
            composerName: 'capell-app/login-audit',
            recommendedAction: __('capell-login-audit::security.action'),
        );
    }
}
