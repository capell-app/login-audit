<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Notifications\Concerns;

/**
 * The upstream notifications ask the notifiable which channels to use through
 * a method that only its own trait supplies. A user model without that trait
 * gets mail, the upstream default.
 */
trait ResolvesLoginAuditChannels
{
    /**
     * @return array<int, string>
     */
    protected function loginAuditChannels(mixed $notifiable): array
    {
        if (is_object($notifiable) && method_exists($notifiable, 'notifyAuthenticationLogVia')) {
            $channels = $notifiable->notifyAuthenticationLogVia();

            if (is_array($channels)) {
                return array_values(array_filter($channels, is_string(...)));
            }
        }

        return ['mail'];
    }
}
