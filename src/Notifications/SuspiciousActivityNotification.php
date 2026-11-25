<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Notifications;

use Capell\LoginAudit\Notifications\Concerns\ResolvesLoginAuditChannels;
use Override;
use Rappasoft\LaravelAuthenticationLog\Notifications\SuspiciousActivity;

/**
 * The upstream notification, deliverable to a user model that does not carry
 * the upstream trait.
 */
class SuspiciousActivityNotification extends SuspiciousActivity
{
    use ResolvesLoginAuditChannels;

    /**
     * @return array<int, string>
     */
    #[Override]
    public function via(mixed $notifiable): array
    {
        return $this->loginAuditChannels($notifiable);
    }
}
