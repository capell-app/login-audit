<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Support;

use Capell\Core\Actions\Extensions\RunUnderPackageAdmissionAction;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Closure;
use Throwable;

/**
 * Runs what Login Audit does about a sign-in, a failed attempt or a sign-out, while the package is enabled.
 *
 * It runs inside the person's own request, so a database or mail server that refuses is reported and never
 * becomes an error page for them.
 */
final class AuthenticationEventRecorder
{
    /** @param  Closure(): void  $work */
    public static function record(Closure $work): void
    {
        try {
            RunUnderPackageAdmissionAction::run(LoginAuditServiceProvider::$packageName, $work);
        } catch (Throwable $throwable) {
            report($throwable);
        }
    }
}
