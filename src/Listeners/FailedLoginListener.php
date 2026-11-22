<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Listeners;

use Capell\Core\Actions\Extensions\RunUnderPackageAdmissionAction;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Illuminate\Auth\Events\Failed;
use Override;
use Rappasoft\LaravelAuthenticationLog\Listeners\FailedLoginListener as BaseFailedLoginListener;

/**
 * The vendor listener, named through the public authentication-log listener
 * map, so audit rows and their notifications stop with the other Login Audit
 * listeners while the package is disabled.
 */
class FailedLoginListener extends BaseFailedLoginListener
{
    #[Override]
    public function handle(Failed $event): void
    {
        RunUnderPackageAdmissionAction::run(LoginAuditServiceProvider::$packageName, function () use ($event): void {
            parent::handle($event);
        });
    }
}
