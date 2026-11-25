<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Data;

use Carbon\CarbonImmutable;

/**
 * Whether the configured previous hash secrets are still needed. Never carries a secret.
 */
final readonly class LoginAuditHashSecretStatusData
{
    public function __construct(
        public int $previousSecretCount,
        public bool $usesAppKeyFallback,
        public bool $keyIdsRecorded,
        public int $rowsUnderPreviousSecrets,
        public int $rowsWithUnknownSecret,
        public ?CarbonImmutable $newestDependentLoginAt,
        public int $retentionDays,
    ) {}

    public function hasPreviousSecrets(): bool
    {
        return $this->previousSecretCount > 0;
    }

    /**
     * Rows whose hashes may have been written under a previous secret: those recorded against one,
     * and those written before key identifiers were recorded, whose secret is unknown.
     */
    public function dependentRows(): int
    {
        return $this->rowsUnderPreviousSecrets + $this->rowsWithUnknownSecret;
    }

    public function previousSecretsCanBeRemoved(): bool
    {
        return $this->hasPreviousSecrets() && $this->keyIdsRecorded && $this->dependentRows() === 0;
    }

    /**
     * When the retention purge should have removed the newest dependent row, if purging keeps running.
     */
    public function expectedRemovableAt(): ?CarbonImmutable
    {
        return $this->newestDependentLoginAt?->addDays($this->retentionDays);
    }
}
