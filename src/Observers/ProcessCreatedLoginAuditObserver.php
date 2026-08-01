<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Observers;

use Capell\LoginAudit\Actions\ProcessCreatedLoginAuditAction;
use Capell\LoginAudit\Data\LoginAuditRecordIdentityData;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;

final readonly class ProcessCreatedLoginAuditObserver implements ShouldHandleEventsAfterCommit
{
    public function created(AuthenticationLog $authenticationLog): void
    {
        ProcessCreatedLoginAuditAction::run(
            LoginAuditRecordIdentityData::fromAuthenticationLog($authenticationLog),
        );
    }
}
