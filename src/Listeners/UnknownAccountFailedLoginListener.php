<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Listeners;

use Capell\Core\Actions\Extensions\RunUnderPackageAdmissionAction;
use Capell\LoginAudit\Actions\RecordUnknownAccountLoginAttemptAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;

final readonly class UnknownAccountFailedLoginListener
{
    public function __construct(private Request $request) {}

    public function handle(Failed $event): void
    {
        RunUnderPackageAdmissionAction::run(LoginAuditServiceProvider::$packageName, function () use ($event): void {
            if (! LoginAudit::tableIsAvailable()) {
                return;
            }

            RecordUnknownAccountLoginAttemptAction::run($event, $this->request);
        });
    }
}
