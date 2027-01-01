<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Listeners;

use Capell\LoginAudit\Actions\RecordUnknownAccountLoginAttemptAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Support\AuthenticationEventRecorder;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;

final readonly class UnknownAccountFailedLoginListener
{
    public function __construct(private Request $request) {}

    public function handle(Failed $event): void
    {
        AuthenticationEventRecorder::record(function () use ($event): void {
            if (! LoginAudit::tableIsAvailable()) {
                return;
            }

            RecordUnknownAccountLoginAttemptAction::run($event, $this->request);
        });
    }
}
