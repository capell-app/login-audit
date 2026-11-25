<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Console\Commands;

use Capell\LoginAudit\Actions\InspectLoginAuditHashSecretsAction;
use Illuminate\Console\Command;

/**
 * Tells the operator whether a rotated login audit hash secret can be removed. Never prints a secret.
 */
final class LoginAuditHashSecretsCommand extends Command
{
    protected $signature = 'login-audit:hash-secrets';

    protected $description = 'Report whether any retained login audit row still depends on a previous hash secret.';

    public function handle(): int
    {
        $status = InspectLoginAuditHashSecretsAction::run();

        if ($status->usesAppKeyFallback) {
            $this->warn((string) __('capell-login-audit::package.hash_secrets.app_key_fallback'));
        }

        if (! $status->keyIdsRecorded) {
            $this->error((string) __('capell-login-audit::package.hash_secrets.not_migrated'));

            return self::FAILURE;
        }

        $this->line((string) __('capell-login-audit::package.hash_secrets.previous_count', ['count' => $status->previousSecretCount]));
        $this->line((string) __('capell-login-audit::package.hash_secrets.rows_under_previous', ['count' => $status->rowsUnderPreviousSecrets]));
        $this->line((string) __('capell-login-audit::package.hash_secrets.rows_unknown', ['count' => $status->rowsWithUnknownSecret]));

        if (! $status->hasPreviousSecrets()) {
            $this->info((string) __('capell-login-audit::package.hash_secrets.none_configured'));

            return self::SUCCESS;
        }

        if ($status->previousSecretsCanBeRemoved()) {
            $this->info((string) __('capell-login-audit::package.hash_secrets.removable'));

            return self::SUCCESS;
        }

        $this->warn((string) __('capell-login-audit::package.hash_secrets.still_needed', [
            'rows' => $status->dependentRows(),
            'date' => $status->expectedRemovableAt()?->toDateString() ?? '-',
            'days' => $status->retentionDays,
        ]));

        return self::SUCCESS;
    }
}
