<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\LoginAudit\Data\UnusualLoginPolicyData;
use DateTimeZone;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class ResolveUnusualLoginPolicyAction
{
    use AsFake;
    use AsObject;

    public function handle(): UnusualLoginPolicyData
    {
        $configuredHours = config('login-audit.suspicious.usual_hours', range(9, 17));
        $hours = is_array($configuredHours)
            ? array_values(array_filter($configuredHours, static fn (mixed $hour): bool => is_int($hour) && $hour >= 0 && $hour <= 23))
            : range(9, 17);
        $timezone = config('login-audit.suspicious.timezone');
        $timezone ??= config('app.timezone', 'UTC');

        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            $timezone = 'UTC';
        }

        return new UnusualLoginPolicyData($hours, $timezone);
    }
}
