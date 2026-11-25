<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Models\LoginAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Rappasoft\LaravelAuthenticationLog\Services\WebhookService;

/**
 * Writes the audit row for a failed attempt on an existing account.
 *
 * @method static LoginAudit run(Model $user, Request $request)
 */
final class RecordFailedLoginAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $user, Request $request): LoginAudit
    {
        $device = ResolveLoginDeviceAction::run($request);
        $ipAddress = ResolveLoginAuditIpAddressAction::run($request);

        $loginAudit = new LoginAudit;
        $loginAudit->forceFill([
            'authenticatable_type' => $user->getMorphClass(),
            'authenticatable_id' => $user->getKey(),
            'ip_address' => $ipAddress,
            'user_agent' => $request->userAgent(),
            'device_id' => $device->id,
            'device_name' => $device->name,
            'login_at' => CarbonImmutable::now(),
            'login_successful' => false,
            'location' => ResolveLoginAuditLocationAction::run($ipAddress, 'failed-login'),
        ])->save();

        WebhookService::send('failed', $loginAudit, $user);

        return $loginAudit;
    }
}
