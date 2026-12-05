<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static string run(?Model $authenticatable = null, ?Builder<LoginAudit> $query = null)
 */
final class BuildLoginAuditsCsvAction
{
    use AsFake;
    use AsObject;

    /** @param Builder<LoginAudit>|null $query */
    public function handle(?Model $authenticatable = null, ?Builder $query = null): string
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return '';
        }

        fputcsv($stream, array_map(self::csvValue(...), [
            'id',
            'authenticatable_type',
            'authenticatable_id',
            'authenticatable_name',
            'login_successful',
            'ip_address_hash',
            'user_agent',
            'device_name',
            'is_trusted',
            'login_at',
            'last_activity_at',
            'last_seen_at',
            'logout_at',
            'cleared_by_user',
            'is_suspicious',
            'suspicious_reason',
        ]), escape: '');

        $this->query($authenticatable, $query)
            ->lazy(500)
            ->each(static function (LoginAudit $loginAudit) use ($stream): void {
                fputcsv($stream, array_map(self::csvValue(...), [
                    $loginAudit->id,
                    $loginAudit->authenticatable_type,
                    $loginAudit->authenticatable_id,
                    self::authenticatableName($loginAudit),
                    $loginAudit->login_successful ? '1' : '0',
                    $loginAudit->ip_address_hash,
                    $loginAudit->user_agent,
                    $loginAudit->device_name,
                    $loginAudit->is_trusted ? '1' : '0',
                    $loginAudit->login_at?->toISOString(),
                    $loginAudit->last_activity_at?->toISOString(),
                    $loginAudit->last_seen_at?->toISOString(),
                    $loginAudit->logout_at?->toISOString(),
                    $loginAudit->cleared_by_user ? '1' : '0',
                    $loginAudit->is_suspicious ? '1' : '0',
                    $loginAudit->suspicious_reason,
                ]), escape: '');
            });

        rewind($stream);

        $contents = stream_get_contents($stream);
        fclose($stream);

        return is_string($contents) ? $contents : '';
    }

    private static function authenticatableName(LoginAudit $loginAudit): string
    {
        $authenticatable = $loginAudit->authenticatable;

        if (! $authenticatable instanceof Model) {
            return '';
        }

        $name = $authenticatable->getAttribute('name');

        return is_scalar($name) ? (string) $name : '';
    }

    private static function csvValue(string|int|float|bool|null $value): string|int|float|bool|null
    {
        // Encode only at the spreadsheet boundary; retain scalar numbers and storage values.
        return is_string($value) && preg_match('/^(?:[\x00-\x20]*[=+\-@]|[\x00-\x1f])/', $value) === 1
            ? "'" . $value
            : $value;
    }

    /**
     * @param  Builder<LoginAudit>|null  $query
     * @return Builder<LoginAudit>
     */
    private function query(?Model $authenticatable, ?Builder $query = null): Builder
    {
        $query = ($query instanceof Builder ? clone $query : LoginAudit::query())->with(['authenticatable']);

        if ($authenticatable instanceof Model) {
            $query
                ->where('authenticatable_type', $authenticatable->getMorphClass())
                ->where('authenticatable_id', $authenticatable->getKey());
        }

        return $query
            ->latest('login_at')
            ->orderByDesc('id');
    }
}
