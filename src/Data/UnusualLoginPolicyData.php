<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Data;

use Carbon\CarbonInterface;

final readonly class UnusualLoginPolicyData
{
    /** @param list<int> $hours */
    public function __construct(public array $hours, public string $timezone) {}

    public function hour(CarbonInterface $instant): int
    {
        return $instant->copy()->setTimezone($this->timezone)->hour;
    }

    public function description(): string
    {
        return (string) __('capell-login-audit::settings.unusual_time_policy', [
            'hours' => implode(', ', array_map(static fn (int $hour): string => sprintf('%02d:00–%02d:59', $hour, $hour), $this->hours)),
            'timezone' => $this->timezone,
        ]);
    }
}
