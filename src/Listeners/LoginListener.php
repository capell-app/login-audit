<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Listeners;

use Capell\Core\Actions\Extensions\RunUnderPackageAdmissionAction;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Illuminate\Auth\Events\Login;
use Override;
use Rappasoft\LaravelAuthenticationLog\Listeners\LoginListener as BaseLoginListener;

/**
 * The vendor listener, named through the public authentication-log listener
 * map, so audit rows and their notifications stop with the other Login Audit
 * listeners while the package is disabled.
 */
class LoginListener extends BaseLoginListener
{
    #[Override]
    public function handle(Login $event): void
    {
        RunUnderPackageAdmissionAction::run(LoginAuditServiceProvider::$packageName, function () use ($event): void {
            parent::handle($event);
        });
    }
}
