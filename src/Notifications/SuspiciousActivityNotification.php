<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Notifications;

use Capell\Admin\Notifications\Concerns\NamesTheSite;
use Capell\LoginAudit\Notifications\Concerns\ResolvesLoginAuditChannels;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;
use Override;
use Rappasoft\LaravelAuthenticationLog\Notifications\SuspiciousActivity;

/**
 * The upstream notification, deliverable to a user model that does not carry
 * the upstream trait. The email shows the browser's name as typed.
 */
class SuspiciousActivityNotification extends SuspiciousActivity
{
    use NamesTheSite;
    use ResolvesLoginAuditChannels;

    /**
     * @return array<int, string>
     */
    #[Override]
    public function via(mixed $notifiable): array
    {
        return $this->loginAuditChannels($notifiable);
    }

    #[Override]
    public function toMail(mixed $notifiable): MailMessage
    {
        $mail = parent::toMail($notifiable);
        $browser = $this->authenticationLog->getAttribute('user_agent');

        if ($mail instanceof MailMessage) {
            $mail->viewData['browser'] = new HtmlString($this->plainText(is_string($browser) ? $browser : ''));
        }

        return $mail;
    }
}
