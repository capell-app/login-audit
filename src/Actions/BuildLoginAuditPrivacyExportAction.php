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
        $identifierHashes = LoginAudit::identifierHashes($subject->getAttribute('email'));

        $loginAudits = LoginAudit::query()
            ->where(function (Builder $query) use ($subject, $identifierHashes): void {
                $query->where(function (Builder $actor) use ($subject): void {
                    $actor->where('authenticatable_type', $subject->getMorphClass())
                        ->where('authenticatable_id', $subject->getKey());
                });

                // Unknown-account attempts that used this subject's identifier, under the current or a previous hash secret.
                if ($identifierHashes !== []) {
                    $query->orWhere(function (Builder $actorless) use ($identifierHashes): void {
                        $actorless->whereNull('authenticatable_id')->whereIn('identifier_hash', $identifierHashes);
                    });
                }
            })
            ->oldest('login_at')
            ->get()
            ->map(static fn (LoginAudit $loginAudit): array => Arr::except($loginAudit->toArray(), [
                'id',
                'authenticatable_type',
                'authenticatable_id',
                'hash_key_id',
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
