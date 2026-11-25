<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Listeners;

use Capell\Core\Actions\Extensions\RunUnderPackageAdmissionAction;
use Capell\LoginAudit\Actions\RecordSuccessfulLoginAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Override;
use Rappasoft\LaravelAuthenticationLog\Listeners\LoginListener as BaseLoginListener;

/**
 * Replaces the upstream listener rather than calling it.
 *
 * The upstream listener only audits a user model carrying its own trait, and
 * decides "new device" from a fingerprint that cannot tell two computers on
 * one network apart. Login Audit records every Eloquent user that signs in,
 * identifies the browser itself (ResolveLoginDeviceAction) and leaves the
 * notifications to ProcessCreatedLoginAuditAction. It still extends the
 * upstream class so the container can hand it out wherever the upstream
 * listener was registered, and it does nothing while the package is disabled.
 */
class LoginListener extends BaseLoginListener
{
    #[Override]
    public function handle(Login $event): void
    {
        RunUnderPackageAdmissionAction::run(LoginAuditServiceProvider::$packageName, function () use ($event): void {
            if (! LoginAudit::tableIsAvailable()) {
                return;
            }

            $user = $event->user;

            if (! $user instanceof Model) {
                return;
            }

            RecordSuccessfulLoginAction::run($user, $this->request);
        });
    }
}
