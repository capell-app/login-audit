<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Rappasoft\LaravelAuthenticationLog\Services\WebhookService;

/**
 * Writes the audit row for a successful sign-in.
 *
 * Deciding whether the sign-in is suspicious or from a new device, and telling
 * anyone about it, belongs to ProcessCreatedLoginAuditAction, which runs once
 * the row is committed.
 *
 * @method static LoginAudit|null run(Model $user, Request $request)
 */
final class RecordSuccessfulLoginAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $user, Request $request): ?LoginAudit
    {
        $device = ResolveLoginDeviceAction::run($request);
        $now = CarbonImmutable::now();

        if ($this->refreshRestoredSession($user, $device->id, $now)) {
            return null;
        }

        $known = $this->history($user)
            ->where('device_id', $device->id)
            ->where('login_successful', true)
            ->latest('login_at')
            ->first();

        $ipAddress = ResolveLoginAuditIpAddressAction::run($request);

        $loginAudit = new LoginAudit;
        $loginAudit->forceFill([
            'authenticatable_type' => $user->getMorphClass(),
            'authenticatable_id' => $user->getKey(),
            'ip_address' => $ipAddress,
            'user_agent' => $request->userAgent(),
            'device_id' => $device->id,
            'device_name' => $device->name,
            'is_trusted' => $known instanceof LoginAudit && $known->is_trusted,
            'login_at' => $now,
            'login_successful' => true,
            'last_activity_at' => $now,
            'location' => ResolveLoginAuditLocationAction::run($ipAddress, 'new-device'),
        ])->save();

        WebhookService::send('login', $loginAudit, $user);

        return $loginAudit;
    }

    /**
     * Laravel fires Login again when it restores a session from the remember
     * cookie. Inside the restoration window that is the same sign-in, so the
     * open row's activity time moves instead of a second row being written.
     */
    private function refreshRestoredSession(Model $user, string $deviceId, CarbonImmutable $now): bool
    {
        if (! (bool) Config::get('authentication-log.prevent_session_restoration_logging', true)) {
            return false;
        }

        $cutoff = $now->subMinutes(max(1, Config::integer('authentication-log.session_restoration_window_minutes', 5)));

        $open = $this->history($user)
            ->where('device_id', $deviceId)
            ->where('login_successful', true)
            ->whereNull('logout_at')
            ->where(function (Builder $query) use ($cutoff): void {
                $query
                    ->where('last_activity_at', '>', $cutoff)
                    ->orWhere(function (Builder $query) use ($cutoff): void {
                        $query->whereNull('last_activity_at')->where('login_at', '>', $cutoff);
                    });
            })
            ->orderByDesc('last_activity_at')
            ->orderByDesc('login_at')
            ->first();

        if (! $open instanceof LoginAudit) {
            return false;
        }

        $open->forceFill(['last_activity_at' => $now])->save();

        return true;
    }

    /**
     * @return Builder<LoginAudit>
     */
    private function history(Model $user): Builder
    {
        return LoginAudit::query()
            ->where('authenticatable_type', $user->getMorphClass())
            ->where('authenticatable_id', $user->getKey());
    }
}
