<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Data\LoginAuditHashSecretStatusData;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Support\Hashing\LoginAuditHashSecrets;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Reports whether any retained row still depends on a previous hash secret.
 *
 * @method static LoginAuditHashSecretStatusData run()
 */
final class InspectLoginAuditHashSecretsAction
{
    use AsFake;
    use AsObject;

    private const array KEYED_HASH_COLUMNS = ['ip_address_hash', 'user_agent_hash', 'identifier_hash'];

    public function handle(): LoginAuditHashSecretStatusData
    {
        $previousKeyIds = LoginAuditHashSecrets::previousKeyIds();
        $model = new LoginAudit;
        $keyIdsRecorded = Schema::connection($model->getConnectionName())->hasColumn($model->getTable(), 'hash_key_id');

        $rowsUnderPreviousSecrets = 0;
        $rowsWithUnknownSecret = 0;
        $newestDependentLoginAt = null;

        if ($keyIdsRecorded) {
            $underPrevious = fn (): Builder => LoginAudit::query()->whereIn('hash_key_id', $previousKeyIds);
            $unknown = fn (): Builder => LoginAudit::query()->whereNull('hash_key_id')->where(function (Builder $query): void {
                foreach (self::KEYED_HASH_COLUMNS as $column) {
                    $query->orWhereNotNull($column);
                }
            });

            $rowsUnderPreviousSecrets = $previousKeyIds === [] ? 0 : $underPrevious()->count();
            $rowsWithUnknownSecret = $unknown()->count();
            $newestDependentLoginAt = $this->newest([
                $previousKeyIds === [] ? null : $underPrevious()->max('login_at'),
                $unknown()->max('login_at'),
            ]);
        }

        return new LoginAuditHashSecretStatusData(
            previousSecretCount: count($previousKeyIds),
            usesAppKeyFallback: LoginAuditHashSecrets::usesAppKeyFallback(),
            keyIdsRecorded: $keyIdsRecorded,
            rowsUnderPreviousSecrets: $rowsUnderPreviousSecrets,
            rowsWithUnknownSecret: $rowsWithUnknownSecret,
            newestDependentLoginAt: $newestDependentLoginAt,
            retentionDays: max(1, Config::integer('login-audit.purge', 90)),
        );
    }

    /**
     * @param  list<mixed>  $values
     */
    private function newest(array $values): ?CarbonImmutable
    {
        $newest = null;

        foreach ($values as $value) {
            if (! is_string($value) && ! $value instanceof DateTimeInterface) {
                continue;
            }

            $candidate = CarbonImmutable::parse($value);
            $newest = ! $newest instanceof CarbonImmutable || $candidate->greaterThan($newest) ? $candidate : $newest;
        }

        return $newest;
    }
}
