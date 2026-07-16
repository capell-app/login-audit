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
        $deleted = LoginAudit::query()
            ->where('authenticatable_type', $subject->getMorphClass())
            ->where('authenticatable_id', $subject->getKey())
            ->delete();

        return is_int($deleted) ? $deleted : 0;
    }
}
