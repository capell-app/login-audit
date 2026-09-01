<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Enums;

/**
 * The result of a single recorded authentication attempt.
 *
 * The stored column is a boolean; operators investigating an incident need a
 * labelled outcome instead, so the projection resolves it to this enum once.
 */
enum LoginAuditOutcome: string
{
    case Successful = 'successful';

    case Failed = 'failed';

    public static function fromSuccessful(bool $successful): self
    {
        return $successful ? self::Successful : self::Failed;
    }

    public function label(): string
    {
        return (string) __('capell-login-audit::settings.access_' . $this->value);
    }

    public function color(): string
    {
        return $this === self::Successful ? 'success' : 'danger';
    }

    public function icon(): string
    {
        return $this === self::Successful ? 'heroicon-m-check-circle' : 'heroicon-m-x-circle';
    }
}
