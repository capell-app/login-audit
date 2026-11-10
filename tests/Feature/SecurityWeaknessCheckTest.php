<?php

declare(strict_types=1);

use Capell\Core\Contracts\Security\SecurityInventoryContributor;
use Capell\Core\Contracts\Security\SecurityWeaknessCheck;
use Capell\Core\Data\Security\SecurityPostureInventoryData;
use Capell\Core\Enums\Security\SecurityWeaknessSeverity;
use Capell\Core\Support\Security\SecurityWeaknessRegistry;
use Capell\LoginAudit\Security\LoginAuditPurgeStaleCheck;
use Capell\LoginAudit\Security\LoginAuditSecurityInventoryContributor;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Carbon\CarbonImmutable;
use Spatie\LaravelSettings\Migrations\SettingsMigrator;

it('registers the package security check and contributor', function (): void {
    expect(resolve(SecurityWeaknessRegistry::class)->isValid('login_audit.purge_stale'))->toBeTrue()
        ->and(collect(app()->tagged(SecurityWeaknessCheck::TAG))->contains(fn (object $check): bool => $check instanceof LoginAuditPurgeStaleCheck))->toBeTrue()
        ->and(collect(app()->tagged(SecurityInventoryContributor::TAG))->contains(fn (object $contributor): bool => $contributor instanceof LoginAuditSecurityInventoryContributor))->toBeTrue();
});

it('detects overdue and unknown purge evidence with a stable fingerprint', function (): void {
    $check = new LoginAuditPurgeStaleCheck;
    $inventory = fn (array $flags): SecurityPostureInventoryData => new SecurityPostureInventoryData(null, [], $flags, [], CarbonImmutable::now());
    $overdue = $check->detect($inventory(['login_audit.purge_stale' => true, 'login_audit.retention_days' => 90, 'login_audit.purge_grace_hours' => 48, 'login_audit.last_purged_at' => '2026-10-01T00:00:00+00:00']))[0];
    $unknown = $check->detect($inventory([]))[0];
    expect($overdue->severity)->toBe(SecurityWeaknessSeverity::Medium)
        ->and($overdue->evidence['grace_hours'])->toBe(48)
        ->and($overdue->remediable)->toBeFalse()
        ->and($unknown->evidence['observation'])->toBe('missing')
        ->and($unknown->fingerprint)->toBe($overdue->fingerprint)
        ->and($check->detect($inventory(['login_audit.purge_stale' => false])))->toBe([]);
});

it('reads purge evidence and retention from real settings', function (): void {
    $migrator = resolve(SettingsMigrator::class);
    $defaults = ['show_login_audits' => true, 'retention_days' => 42, 'track_user_ip_addresses' => true, 'track_admin_activity' => true, 'activity_update_grace_seconds' => 60, 'enable_suspicious_detection' => true, 'enable_geo_location' => false, 'failed_login_threshold' => 5, 'failed_login_window_minutes' => 60, 'check_unusual_login_times' => false, 'alert_new_devices' => true, 'alert_failed_logins' => false, 'alert_suspicious_logins' => true, 'last_purged_at' => '2026-10-01T00:00:00+00:00', 'enable_user_resource_bridge' => true, 'allow_staff_approved_two_factor_resets' => false];
    foreach ($defaults as $key => $value) {
        if ($migrator->exists('login_audit.' . $key)) {
            $migrator->update('login_audit.' . $key, fn (): mixed => $value);
        } else {
            $migrator->add('login_audit.' . $key, $value);
        }
    }
    app()->forgetInstance(LoginAuditSettings::class);
    CarbonImmutable::setTestNow('2026-10-04 00:00:00 UTC');
    try {
        $contributor = new LoginAuditSecurityInventoryContributor;
        expect($contributor->prefix())->toBe('login_audit')
            ->and($contributor->flags())->toBe(['retention_days' => 42, 'purge_grace_hours' => 48, 'last_purged_at' => '2026-10-01T00:00:00+00:00', 'purge_stale' => true]);
    } finally {
        CarbonImmutable::setTestNow();
    }
});
