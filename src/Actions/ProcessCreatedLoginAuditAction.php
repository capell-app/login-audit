<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Data\LoginAuditRecordIdentityData;
use Capell\LoginAudit\Data\ProcessedLoginAuditData;
use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static ProcessedLoginAuditData|null run(LoginAuditRecordIdentityData $identity)
 */
final class ProcessCreatedLoginAuditAction
{
    use AsFake;
    use AsObject;

    public function handle(LoginAuditRecordIdentityData $identity): ?ProcessedLoginAuditData
    {
        $loginAudit = $this->findExactRecord($identity);

        if (! $loginAudit instanceof LoginAudit) {
            return null;
        }

        // Actorless rows (unknown accounts) have no history to compare against and no admin to alert.
        if ($loginAudit->authenticatable_id === null) {
            return null;
        }

        $isNewDevice = $this->isNewDevice($loginAudit);
        $wasSuspicious = $loginAudit->is_suspicious;
        $previousSuspiciousReason = $loginAudit->suspicious_reason;
        $loginAudit = DetectSuspiciousLoginAction::run($loginAudit);
        $becameSuspicious = $loginAudit->is_suspicious
            && (! $wasSuspicious || $loginAudit->suspicious_reason !== $previousSuspiciousReason);
        $alertType = $this->alertType($loginAudit, $isNewDevice, $becameSuspicious);

        if ($alertType !== null) {
            SendLoginAuditAdminAlertAction::run($loginAudit, $alertType);
        }

        SendLoginAuditUserNotificationAction::run($loginAudit, $isNewDevice, $becameSuspicious);

        return new ProcessedLoginAuditData($loginAudit, $alertType);
    }

    private function findExactRecord(LoginAuditRecordIdentityData $identity): ?LoginAudit
    {
        $model = new LoginAudit;
        $model->setConnection($identity->connectionName);
        $model->setTable($identity->tableName);

        return $model->newQuery()
            ->where($identity->recordKeyName, $identity->recordKey)
            ->first();
    }

    private function isNewDevice(LoginAudit $loginAudit): bool
    {
        $deviceId = $loginAudit->getAttribute('device_id');

        if (! $loginAudit->login_successful || blank($deviceId)) {
            return false;
        }

        return ! $this->previousActorRecords($loginAudit)
            ->where('login_successful', true)
            ->where('device_id', $deviceId)
            ->exists();
    }

    private function alertType(LoginAudit $loginAudit, bool $isNewDevice, bool $becameSuspicious): ?string
    {
        if ($loginAudit->is_suspicious) {
            if (! $becameSuspicious) {
                return null;
            }

            if ((bool) config('login-audit.admin_alerts.suspicious_logins', true)) {
                return 'suspicious_login';
            }
        }

        if (! $loginAudit->login_successful && (bool) config('login-audit.admin_alerts.failed_logins', false)) {
            return 'failed_login';
        }

        if ($loginAudit->login_successful
            && $isNewDevice
            && (bool) config('login-audit.admin_alerts.new_devices', true)
        ) {
            return 'new_device';
        }

        return null;
    }

    /**
     * @return Builder<LoginAudit>
     */
    private function previousActorRecords(LoginAudit $loginAudit): Builder
    {
        $query = $loginAudit->newQuery()
            ->where('authenticatable_type', $loginAudit->authenticatable_type)
            ->where('authenticatable_id', $loginAudit->authenticatable_id);

        $loginAt = $loginAudit->login_at;
        $recordKey = $loginAudit->getKey();

        if ($loginAt === null || (! is_int($recordKey) && ! is_string($recordKey))) {
            return $query->whereKeyNot($loginAudit->getKey());
        }

        return $query->where(function (Builder $historyQuery) use ($loginAt, $recordKey): void {
            $historyQuery
                ->where('login_at', '<', $loginAt)
                ->orWhere(function (Builder $sameTimeQuery) use ($loginAt, $recordKey): void {
                    $sameTimeQuery
                        ->where('login_at', $loginAt)
                        ->where($sameTimeQuery->getModel()->getKeyName(), '<', $recordKey);
                });
        });
    }
}
