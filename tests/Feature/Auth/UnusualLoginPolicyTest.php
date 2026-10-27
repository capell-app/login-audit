<?php

declare(strict_types=1);

use Capell\LoginAudit\Actions\DetectSuspiciousLoginAction;
use Capell\LoginAudit\Actions\ResolveUnusualLoginPolicyAction;
use Capell\LoginAudit\Models\LoginAudit;
use Carbon\CarbonImmutable;

it('evaluates configured inclusive hours in the named timezone across daylight saving', function (string $instant, bool $suspicious, int $allowedHour = 9): void {
    config()->set('login-audit.suspicious.enabled', true);
    config()->set('login-audit.suspicious.check_unusual_times', true);
    config()->set('login-audit.suspicious.usual_hours', [$allowedHour]);
    config()->set('login-audit.suspicious.timezone', 'Europe/London');

    $audit = LoginAudit::withoutEvents(function () use ($instant): LoginAudit {
        $audit = new LoginAudit;
        $audit->forceFill([
            'authenticatable_type' => 'user',
            'authenticatable_id' => 1,
            'login_at' => CarbonImmutable::parse($instant, 'UTC'),
            'login_successful' => true,
            'device_id' => null,
            'location' => null,
            'is_suspicious' => false,
        ])->save();

        return $audit;
    });

    DetectSuspiciousLoginAction::run($audit);

    expect($audit->refresh()->is_suspicious)->toBe($suspicious);
})->with([
    'summer start' => ['2026-07-01 08:00:00', false],
    'summer last minute' => ['2026-07-01 08:59:59', false],
    'summer end excluded' => ['2026-07-01 09:00:00', true],
    'winter same instant' => ['2026-12-01 08:00:00', true],
    'DST day after transition' => ['2026-10-25 09:00:00', false],
    'first repeated autumn hour' => ['2026-10-25 00:30:00', false, 1],
    'second repeated autumn hour' => ['2026-10-25 01:30:00', false, 1],
]);

it('describes the effective overridden schedule with inclusive minute boundaries', function (): void {
    config()->set('login-audit.suspicious.usual_hours', [7, 12, 17]);
    config()->set('login-audit.suspicious.timezone', 'Europe/London');

    $policy = ResolveUnusualLoginPolicyAction::run();
    expect($policy->description())->toContain('07:00–07:59', '12:00–12:59', '17:00–17:59', 'Europe/London');
    config()->set('login-audit.suspicious.timezone');
    config()->set('app.timezone', 'America/New_York');

    expect(ResolveUnusualLoginPolicyAction::run()->timezone)->toBe('America/New_York');
});
