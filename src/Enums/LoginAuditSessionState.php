<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Enums;

/**
 * Whether the session opened by a recorded login is still open.
 *
 * A failed attempt never opens a session, so it is deliberately a distinct
 * case rather than being folded into "ended".
 */
enum LoginAuditSessionState: string
{
    case Active = 'active';

    case Ended = 'ended';

    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return (string) __('capell-login-audit::settings.session_state_' . $this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'info',
            self::Ended => 'gray',
            self::NotApplicable => 'gray',
        };
    }
}
