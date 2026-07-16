<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static array<string, mixed> run(Model $subject)
 */
final class BuildLoginAuditPrivacyExportAction
{
    use AsFake;
    use AsObject;

    /**
     * @return array<string, mixed>
     */
    public function handle(Model $subject): array
    {
        $loginAudits = LoginAudit::query()
            ->where('authenticatable_type', $subject->getMorphClass())
            ->where('authenticatable_id', $subject->getKey())
            ->oldest('login_at')
            ->get()
            ->map(static fn (LoginAudit $loginAudit): array => Arr::except($loginAudit->toArray(), [
                'id',
                'authenticatable_type',
                'authenticatable_id',
                'ip_address_hash',
                'user_agent_hash',
                'created_at',
                'updated_at',
            ]))
            ->values()
            ->all();

        return $loginAudits === [] ? [] : ['login_audits' => $loginAudits];
    }
}
