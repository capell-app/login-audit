<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Manifest;

use Capell\Core\Contracts\Extensions\ExtensionContribution;

final class LoginAuditConsoleCommandsContribution implements ExtensionContribution
{
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }
}
