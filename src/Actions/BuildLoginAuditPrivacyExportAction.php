<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Database\Eloquent\Builder;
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
        $identifierHash = LoginAudit::identifierHash($subject->getAttribute('email'));

        $loginAudits = LoginAudit::query()
            ->where(function (Builder $query) use ($subject, $identifierHash): void {
                $query->where(function (Builder $actor) use ($subject): void {
                    $actor->where('authenticatable_type', $subject->getMorphClass())
                        ->where('authenticatable_id', $subject->getKey());
                });

                // Unknown-account attempts that used this subject's identifier.
                if ($identifierHash !== null) {
                    $query->orWhere(function (Builder $actorless) use ($identifierHash): void {
                        $actorless->whereNull('authenticatable_id')->where('identifier_hash', $identifierHash);
                    });
                }
            })
            ->oldest('login_at')
            ->get()
            ->map(static fn (LoginAudit $loginAudit): array => Arr::except($loginAudit->toArray(), [
                'id',
                'authenticatable_type',
                'authenticatable_id',
                'identifier_hash',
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
