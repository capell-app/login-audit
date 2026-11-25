<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Listeners;

use Capell\Core\Actions\Extensions\RunUnderPackageAdmissionAction;
use Capell\LoginAudit\Actions\ResolveLoginDeviceAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;
use Rappasoft\LaravelAuthenticationLog\Listeners\LogoutListener as BaseLogoutListener;

/**
 * Hash-aware replacement for the vendor LogoutListener.
 *
 * The vendor listener's IP+UA fallback queries the plaintext `ip_address`
 * column, which this package's drop_plaintext_ip migration removes, so every
 * logout after that migration threw "Unknown column 'ip_address'". Insertion
 * is already privacy-safe (LoginAuditObserver strips the plaintext IP and
 * fills the lookup hashes on saving); only this lookup needed the hash-aware
 * variant.
 *
 * Queries go through the morph columns directly, so the user model does not
 * have to carry the upstream trait or its authentications() relation.
 */
class LogoutListener extends BaseLogoutListener
{
    #[Override]
    public function handle(Logout $event): void
    {
        RunUnderPackageAdmissionAction::run(LoginAuditServiceProvider::$packageName, function () use ($event): void {
            if (! LoginAudit::tableIsAvailable()) {
                return;
            }

            $user = $event->user;

            if (! $user instanceof Model) {
                return;
            }

            $ip = $this->resolveIpAddress();
            $userAgent = $this->request->userAgent();
            $deviceId = ResolveLoginDeviceAction::run($this->request)->id;

            $log = $this->authenticationsFor($user)->fromDevice($deviceId)->first();

            if (! $log instanceof LoginAudit) {
                $log = $this->authenticationsFor($user)
                    ->whereKeyedHash('ip_address_hash', LoginAudit::ipAddressHashes($ip))
                    ->whereKeyedHash('user_agent_hash', LoginAudit::userAgentHashes($userAgent))
                    ->first();
            }

            if (! $log instanceof LoginAudit) {
                // The plaintext ip_address column no longer exists; write the
                // lookup hashes directly rather than relying on the saving
                // observer (not yet registered while the package boot is gated,
                // e.g. during seeding). Set rather than mass-assign: the vendor
                // model's $fillable predates these columns and lists ip_address
                // instead, so a constructor array throws MassAssignmentException.
                $log = new LoginAudit;
                $log->ip_address_hash = LoginAudit::ipAddressHash($ip);
                $log->user_agent_hash = LoginAudit::userAgentHash($userAgent);
                $log->user_agent = $userAgent;
                $log->device_id = $deviceId;
            }

            $log->logout_at = CarbonImmutable::now();
            $log->updateLastActivity();

            $log->authenticatable()->associate($user);
            $log->save();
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
