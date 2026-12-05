<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

final class UpdateLoginAuditActivityAction
{
    use AsFake;
    use AsObject;

    public function handle(LoginAudit $audit, CarbonImmutable $trackedAt): void
    {
        $cutoff = $trackedAt->subSeconds($this->activityUpdateGraceSeconds());
        $connection = $audit->getConnection();
        $update = function () use ($audit, $trackedAt, $cutoff): void {
            try {
                // Evaluate the throttle against the current row, not the earlier lookup snapshot.
                $updated = $audit->newQuery()->whereKey($audit->getKey())
                    ->where('login_successful', true)
                    ->whereNull('logout_at')
                    ->where(function (Builder $query) use ($cutoff): void {
                        $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<=', $cutoff);
                    })
                    ->update(['last_seen_at' => $trackedAt, 'last_activity_at' => $trackedAt]);
            } catch (QueryException $queryException) {
                $code = (int) ($queryException->errorInfo[1] ?? 0);
                if (! in_array($code, [1020, 1213, 1205], true)) {
                    throw $queryException;
                }

                // Heartbeats are best effort; do not log SQL, bindings or request fingerprints.
                Log::debug('Login audit heartbeat skipped after database contention.', ['driver_code' => $code]);

                return;
            }

            if ($updated > 0) {
                $audit->forceFill(['last_seen_at' => $trackedAt, 'last_activity_at' => $trackedAt]);
                $audit->syncOriginalAttributes(['last_seen_at', 'last_activity_at']);
            }
        };

        // A heartbeat must neither invalidate a caller's transaction nor update a rolled-back sign-in.
        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit($update);

            return;
        }

        $update();
    }

    private function activityUpdateGraceSeconds(): int
    {
        try {
            return max(0, resolve(LoginAuditSettings::class)->activity_update_grace_seconds);
        } catch (Throwable) {
            return 60;
        }
    }
}
