<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Listeners;

use Capell\Core\Actions\Extensions\RunUnderPackageAdmissionAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Rappasoft\LaravelAuthenticationLog\Helpers\DeviceFingerprint;
use Rappasoft\LaravelAuthenticationLog\Listeners\OtherDeviceLogoutListener as BaseOtherDeviceLogoutListener;
use Rappasoft\LaravelAuthenticationLog\Traits\AuthenticationLoggable;

/**
 * Hash-aware replacement for the vendor OtherDeviceLogoutListener.
 *
 * Same defect and same shape as {@see LogoutListener}: the vendor IP+UA
 * fallback queries the plaintext `ip_address` column that this package's
 * drop_plaintext_ip migration removes, and the queries go through the morph
 * columns directly for the same typing reason.
 */
class OtherDeviceLogoutListener extends BaseOtherDeviceLogoutListener
{
    public function handle(OtherDeviceLogout $event): void
    {
        RunUnderPackageAdmissionAction::run(LoginAuditServiceProvider::$packageName, function () use ($event): void {
            $user = $event->user;

            if (! $user instanceof Model) {
                return;
            }

            if (! in_array(AuthenticationLoggable::class, class_uses_recursive($user::class), true)) {
                return;
            }

            $ip = $this->resolveIpAddress();
            $userAgent = $this->request->userAgent();
            $deviceId = DeviceFingerprint::generate($this->request);

            $authenticationLog = $this->authenticationsFor($user)->fromDevice($deviceId)->first();

            if (! $authenticationLog instanceof LoginAudit) {
                $authenticationLog = $this->authenticationsFor($user)
                    ->where('ip_address_hash', LoginAudit::ipAddressHash($ip))
                    ->where('user_agent_hash', LoginAudit::userAgentHash($userAgent))
                    ->first();
            }

            if (! $authenticationLog instanceof LoginAudit) {
                // See LogoutListener: hashes are written directly because the
                // plaintext ip_address column no longer exists and the saving
                // observer may not be registered yet, and set rather than
                // mass-assigned because they are absent from the vendor $fillable.
                $authenticationLog = new LoginAudit;
                $authenticationLog->ip_address_hash = LoginAudit::ipAddressHash($ip);
                $authenticationLog->user_agent_hash = LoginAudit::userAgentHash($userAgent);
                $authenticationLog->user_agent = $userAgent;
                $authenticationLog->device_id = $deviceId;
            }

            foreach ($this->authenticationsFor($user)->successful()->whereNull('logout_at')->get() as $log) {
                if ($log->id !== $authenticationLog->id) {
                    $log->update([
                        'cleared_by_user' => true,
                        'logout_at' => CarbonImmutable::now(),
                    ]);
                }
            }
        });
    }

    /**
     * The trait's authentications() morph relation, restated as a plain
     * query so the caller needs only a Model. Ordering matches the relation.
     *
     * @return Builder<LoginAudit>
     */
    private function authenticationsFor(Model $user): Builder
    {
        return LoginAudit::query()
            ->where('authenticatable_type', $user->getMorphClass())
            ->where('authenticatable_id', $user->getKey())
            ->latest('login_at');
    }

    /**
     * The vendor listener's behind-CDN branch, with the header field name
     * validated as a string before it reaches Request::server().
     */
    private function resolveIpAddress(): ?string
    {
        if (config('authentication-log.behind_cdn')) {
            $header = config('authentication-log.behind_cdn.http_header_field');
            $ip = is_string($header) ? $this->request->server($header) : null;
        } else {
            $ip = $this->request->ip();
        }

        return is_string($ip) ? $ip : null;
    }
}
