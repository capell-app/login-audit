<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static LoginAudit run(LoginAudit $loginAudit)
 */
final class DetectSuspiciousLoginAction
{
    use AsFake;
    use AsObject;

    public function handle(LoginAudit $loginAudit): LoginAudit
    {
        if (! (bool) config('login-audit.suspicious.enabled', true)) {
            return $loginAudit;
        }

        $findings = [
            ...$this->multipleFailedLogins($loginAudit),
            ...$this->successfulLoginAfterFailedDeviceAttempt($loginAudit),
            ...$this->rapidLocationChange($loginAudit),
            ...$this->unusualLoginTime($loginAudit),
        ];

        if ($findings === []) {
            return $loginAudit;
        }

        $loginAudit->forceFill([
            'is_suspicious' => true,
            'suspicious_reason' => json_encode($findings, JSON_THROW_ON_ERROR),
        ])->save();

        return $loginAudit->refresh();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function multipleFailedLogins(LoginAudit $loginAudit): array
    {
        $loginAt = $loginAudit->login_at;

        if ($loginAudit->login_successful || $loginAt === null) {
            return [];
        }

        $threshold = max(2, $this->integerConfig('login-audit.suspicious.failed_login_threshold', 5));
        $windowMinutes = max(1, $this->integerConfig('login-audit.suspicious.failed_login_window_minutes', 60));
        $failedAttempts = $this->actorHistoryQuery($loginAudit)
            ->where('login_successful', false)
            ->where('login_at', '>=', $loginAt->subMinutes($windowMinutes))
            ->count();

        if ($failedAttempts < $threshold) {
            return [];
        }

        return [[
            'type' => 'multiple_failed_logins',
            'count' => $failedAttempts,
            'window_minutes' => $windowMinutes,
            'message' => (string) __('capell-login-audit::detection.multiple_failed_logins', [
                'count' => $failedAttempts,
                'minutes' => $windowMinutes,
            ]),
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function successfulLoginAfterFailedDeviceAttempt(LoginAudit $loginAudit): array
    {
        $deviceId = $loginAudit->getAttribute('device_id');
        $loginAt = $loginAudit->login_at;

        if (! $loginAudit->login_successful || blank($deviceId) || $loginAt === null) {
            return [];
        }

        $windowHours = max(1, $this->integerConfig('login-audit.suspicious.failed_device_window_hours', 24));
        $hadRecentFailedAttempt = $this->actorHistoryQuery($loginAudit)
            ->where('login_successful', false)
            ->where('device_id', $deviceId)
            ->where('login_at', '>=', $loginAt->subHours($windowHours))
            ->exists();

        if (! $hadRecentFailedAttempt) {
            return [];
        }

        return [[
            'type' => 'successful_login_after_failed_device_attempt',
            'device_id' => $deviceId,
            'window_hours' => $windowHours,
            'message' => (string) __('capell-login-audit::detection.successful_login_after_failed_device_attempt'),
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rapidLocationChange(LoginAudit $loginAudit): array
    {
        $location = $loginAudit->location;
        $loginAt = $loginAudit->login_at;

        if (! is_array($location) || blank($location['country'] ?? null) || $loginAt === null) {
            return [];
        }

        $windowMinutes = max(1, $this->integerConfig('login-audit.suspicious.location_window_minutes', 60));
        $countries = $this->actorHistoryQuery($loginAudit)
            ->where('login_successful', true)
            ->where('login_at', '>=', $loginAt->subMinutes($windowMinutes))
            ->whereNotNull('location')
            ->get()
            ->pluck('location.country')
            ->filter()
            ->unique()
            ->values();

        if ($countries->count() < 2) {
            return [];
        }

        return [[
            'type' => 'rapid_location_change',
            'countries' => $countries->all(),
            'window_minutes' => $windowMinutes,
            'message' => (string) __('capell-login-audit::detection.rapid_location_change'),
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function unusualLoginTime(LoginAudit $loginAudit): array
    {
        if (! (bool) config('login-audit.suspicious.check_unusual_times', false)) {
            return [];
        }

        $policy = ResolveUnusualLoginPolicyAction::run();
        $loginHour = $loginAudit->login_at === null ? null : $policy->hour($loginAudit->login_at);
        $usualHours = $policy->hours;

        if ($loginHour === null || in_array($loginHour, $usualHours, true)) {
            return [];
        }

        return [[
            'type' => 'unusual_login_time',
            'hour' => $loginHour,
            'message' => (string) __('capell-login-audit::detection.unusual_login_time', [
                'hour' => $loginHour,
            ]),
        ]];
    }

    /**
     * @return Builder<LoginAudit>
     */
    private function actorHistoryQuery(LoginAudit $loginAudit): Builder
    {
        $query = $loginAudit->newQuery()
            ->where('authenticatable_type', $loginAudit->authenticatable_type)
            ->where('authenticatable_id', $loginAudit->authenticatable_id);

        $loginAt = $loginAudit->login_at;
        $recordKey = $loginAudit->getKey();

        if ($loginAt === null || (! is_int($recordKey) && ! is_string($recordKey))) {
            return $query->whereKey($recordKey);
        }

        return $query->where(function (Builder $historyQuery) use ($loginAt, $recordKey): void {
            $historyQuery
                ->where('login_at', '<', $loginAt)
                ->orWhere(function (Builder $sameTimeQuery) use ($loginAt, $recordKey): void {
                    $sameTimeQuery
                        ->where('login_at', $loginAt)
                        ->where($sameTimeQuery->getModel()->getKeyName(), '<=', $recordKey);
                });
        });
    }

    private function integerConfig(string $key, int $fallback): int
    {
        $value = config($key, $fallback);

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        return is_string($value) && is_numeric($value)
            ? (int) $value
            : $fallback;
    }
}
