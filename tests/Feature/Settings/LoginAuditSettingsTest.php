<?php

declare(strict_types=1);

use Capell\LoginAudit\Actions\ApplyLoginAuditSettingsAction;
use Capell\LoginAudit\Actions\RecordLoginAuditPurgeAction;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Rappasoft\LaravelAuthenticationLog\Commands\PurgeAuthenticationLogCommand;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog as VendorLoginAudit;
use Spatie\LaravelSettings\Migrations\SettingsMigrator;
use Torann\GeoIP\Services\IPData;

function seedLoginAuditSetting(string $settingName, mixed $value): void
{
    /** @var SettingsMigrator $settingsMigrator */
    $settingsMigrator = resolve(SettingsMigrator::class);

    foreach (defaultLoginAuditSettingsForSettingsTest() as $defaultSettingName => $defaultValue) {
        $defaultSettingKey = 'login_audit.' . $defaultSettingName;

        if (! $settingsMigrator->exists($defaultSettingKey)) {
            $settingsMigrator->add($defaultSettingKey, $defaultValue);
        }
    }

    $settingKey = 'login_audit.' . $settingName;

    if ($settingsMigrator->exists($settingKey)) {
        $settingsMigrator->update($settingKey, fn (): mixed => $value);

        return;
    }

    $settingsMigrator->add($settingKey, $value);
}

/**
 * @return array<string, mixed>
 */
function defaultLoginAuditSettingsForSettingsTest(): array
{
    return [
        'show_login_audits' => true,
        'retention_days' => 90,
        'track_user_ip_addresses' => true,
        'track_admin_activity' => true,
        'activity_update_grace_seconds' => 60,
        'enable_suspicious_detection' => true,
        'enable_geo_location' => false,
        'failed_login_threshold' => 5,
        'failed_login_window_minutes' => 60,
        'check_unusual_login_times' => false,
        'alert_new_devices' => true,
        'alert_failed_logins' => false,
        'alert_suspicious_logins' => true,
        'last_purged_at' => null,
        'enable_user_resource_bridge' => true,
        'allow_staff_approved_two_factor_resets' => false,
    ];
}

it('uses retention days settings for the purge command configuration', function (): void {
    seedLoginAuditSetting('show_login_audits', true);
    seedLoginAuditSetting('retention_days', 42);
    seedLoginAuditSetting('track_user_ip_addresses', true);
    seedLoginAuditSetting('track_admin_activity', true);
    seedLoginAuditSetting('activity_update_grace_seconds', 60);
    seedLoginAuditSetting('last_purged_at', null);

    config()->set('login-audit.purge', 365);
    config()->set('authentication-log.purge', 365);

    ApplyLoginAuditSettingsAction::run();

    expect(config('login-audit.purge'))->toBe(42)
        ->and(config('authentication-log.purge'))->toBe(42);
});

it('records the last successful login audit purge timestamp in settings', function (): void {
    seedLoginAuditSetting('show_login_audits', true);
    seedLoginAuditSetting('retention_days', 90);
    seedLoginAuditSetting('track_user_ip_addresses', true);
    seedLoginAuditSetting('track_admin_activity', true);
    seedLoginAuditSetting('activity_update_grace_seconds', 60);
    seedLoginAuditSetting('last_purged_at', null);
    seedLoginAuditSetting('enable_user_resource_bridge', true);

    $purgedAt = CarbonImmutable::parse('2026-06-04 09:15:00', 'UTC');

    RecordLoginAuditPurgeAction::run($purgedAt);

    app()->forgetInstance(LoginAuditSettings::class);

    expect(resolve(LoginAuditSettings::class)->last_purged_at)->toBe($purgedAt->toIso8601String());
});

it('does not retain an ip fingerprint when tracking is disabled', function (): void {
    seedLoginAuditSetting('show_login_audits', true);
    seedLoginAuditSetting('retention_days', 90);
    seedLoginAuditSetting('track_user_ip_addresses', false);
    seedLoginAuditSetting('track_admin_activity', true);
    seedLoginAuditSetting('activity_update_grace_seconds', 60);
    seedLoginAuditSetting('last_purged_at', null);

    app()->forgetInstance(LoginAuditSettings::class);

    $authenticationLog = LoginAudit::factory()->create([
        'ip_address' => '203.0.113.10',
    ]);

    expect($authenticationLog->refresh()->ip_address_hash)->toBeNull()
        ->and(Schema::hasColumn($authenticationLog->getTable(), 'ip_address'))->toBeFalse();
});

it('does not retain vendor-created ip fingerprints when tracking is disabled', function (): void {
    seedLoginAuditSetting('show_login_audits', true);
    seedLoginAuditSetting('retention_days', 90);
    seedLoginAuditSetting('track_user_ip_addresses', false);
    seedLoginAuditSetting('track_admin_activity', true);
    seedLoginAuditSetting('activity_update_grace_seconds', 60);
    seedLoginAuditSetting('last_purged_at', null);

    app()->forgetInstance(LoginAuditSettings::class);

    $authenticationLog = new VendorLoginAudit;
    $authenticationLog->forceFill([
        'authenticatable_type' => 'user',
        'authenticatable_id' => 999_999,
        'ip_address' => '203.0.113.10',
        'user_agent' => 'Capell Test Browser',
        'login_at' => now(),
        'login_successful' => true,
    ]);
    $authenticationLog->save();

    expect($authenticationLog->refresh()->getAttribute('ip_address_hash'))->toBeNull()
        ->and(Schema::hasColumn($authenticationLog->getTable(), 'ip_address'))->toBeFalse();
});

it('purges records older than ninety days with the shipped defaults', function (bool $settingsAvailable): void {
    Artisan::registerCommand(app(PurgeAuthenticationLogCommand::class));
    $this->travelTo(CarbonImmutable::parse('2026-11-14 12:00:00', 'UTC'));

    $defaults = require dirname(__DIR__, 3) . '/config/login-audit.php';
    config()->set('login-audit.purge', $defaults['purge']);
    config()->set('authentication-log.purge', $defaults['purge']);

    if ($settingsAvailable) {
        seedLoginAuditSetting('retention_days', 90);
    } else {
        app()->forgetInstance(LoginAuditSettings::class);
        app()->bind(LoginAuditSettings::class, fn (): never => throw new RuntimeException('Settings unavailable.'));
    }

    ApplyLoginAuditSettingsAction::run();
    $expired = LoginAudit::factory()->create(['login_at' => now()->subDays(91)]);
    $recent = LoginAudit::factory()->create(['login_at' => now()->subDays(89)]);

    capell_artisan('authentication-log:purge')->assertSuccessful();

    expect(config('login-audit.purge'))->toBe(90)
        ->and(config('authentication-log.purge'))->toBe(90)
        ->and($expired->fresh())->toBeNull()
        ->and($recent->fresh())->not->toBeNull();
})->with(['settings available' => true, 'settings unavailable' => false]);

it('requires an explicitly configured geo provider as well as the location setting', function (mixed $service, mixed $provider, bool $enabled): void {
    seedLoginAuditSetting('enable_geo_location', true);
    app()->forgetInstance(LoginAuditSettings::class);
    config()->set('geoip.service', $service);
    config()->set('geoip.services', ['configured' => $provider]);

    ApplyLoginAuditSettingsAction::run();

    expect(config('login-audit.notifications.new-device.location'))->toBe($enabled)
        ->and(config('login-audit.notifications.failed-login.location'))->toBe($enabled)
        ->and(config('authentication-log.notifications.new-device.location'))->toBe($enabled)
        ->and(config('authentication-log.notifications.failed-login.location'))->toBe($enabled);
})->with([
    'no provider' => [null, null, false],
    'empty provider' => ['', null, false],
    'undefined provider' => ['missing', null, false],
    'missing class' => ['configured', ['class' => 'MissingGeoProvider'], false],
    'configured provider' => ['configured', ['class' => IPData::class], true],
]);
