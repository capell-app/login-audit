<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static int run(Model $subject)
 */
final class EraseLoginAuditPrivacyDataAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $subject): int
    {
        $deleted = $this->count(LoginAudit::query()
            ->where('authenticatable_type', $subject->getMorphClass())
            ->where('authenticatable_id', $subject->getKey())
            ->delete());

        // Attempts on an unknown account carry only a keyed hash of the identifier,
        // which may have been written under the current or a previous hash secret.
        $identifierHashes = LoginAudit::identifierHashes($subject->getAttribute('email'));

        if ($identifierHashes !== []) {
            $deleted += $this->count(LoginAudit::query()
                ->whereNull('authenticatable_id')
                ->whereIn('identifier_hash', $identifierHashes)
                ->delete());
        }

        return $deleted;
    }

    private function count(mixed $deleted): int
    {
        return is_int($deleted) ? $deleted : 0;
    }
}
