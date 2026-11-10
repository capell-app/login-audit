<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Security;

use Capell\Core\Contracts\Security\SecurityInventoryContributor;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Carbon\CarbonImmutable;
use Override;
use Throwable;

final class LoginAuditSecurityInventoryContributor implements SecurityInventoryContributor
{
    private const int GRACE_HOURS = 48;

    #[Override]
    public function prefix(): string
    {
        return 'login_audit';
    }

    #[Override]
    public function flags(): array
    {
        $settings = resolve(LoginAuditSettings::class);
        $last = null;
        try {
            if ($settings->last_purged_at !== null && $settings->last_purged_at !== '') {
                $last = CarbonImmutable::parse($settings->last_purged_at);
            }
        } catch (Throwable) {
            // Invalid legacy evidence is unknown, not a successful purge.
        }

        return [
            'retention_days' => max(1, $settings->retention_days),
            'purge_grace_hours' => self::GRACE_HOURS,
            'last_purged_at' => $last?->toIso8601String(),
            'purge_stale' => $last === null || $last->isFuture() ? null : $last->lessThan(CarbonImmutable::now()->subHours(self::GRACE_HOURS)),
        ];
    }
}
