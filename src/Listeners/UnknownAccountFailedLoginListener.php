<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Listeners;

use Capell\LoginAudit\Actions\RecordUnknownAccountLoginAttemptAction;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;

final readonly class UnknownAccountFailedLoginListener
{
    public function __construct(private Request $request) {}

    public function handle(Failed $event): void
    {
        RecordUnknownAccountLoginAttemptAction::run($event, $this->request);
    }
}
