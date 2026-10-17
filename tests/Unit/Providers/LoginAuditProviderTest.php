<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Bridges\UserResourceBridge;
use Capell\Admin\Contracts\DashboardSettingsContributor;
use Capell\Admin\Contracts\Extenders\AdminPanelExtender;
use Capell\Admin\Data\Bridges\AdminBridgeContextData;
use Capell\Admin\Enums\DashboardEnum;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Support\Bridges\AdminBridgeRegistrar;
use Capell\Admin\Support\CapellAdminManager;
use Capell\Admin\Support\Extensions\ExtensionManagementSurfaceRegistry;
use Capell\Core\Actions\RuntimeRefresh\RefreshInstalledPackageRuntimeAction;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Settings\SettingsSchemaRegistry;
use Capell\LoginAudit\Bridges\LoginAuditAdminBridge;
use Capell\LoginAudit\Extenders\LoginAuditUserSchemaExtender;
use Capell\LoginAudit\Filament\Extenders\LoginAuditAdminPanelExtender;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Filament\Settings\Contributors\LoginAuditDashboardSettingsContributor;
use Capell\LoginAudit\Filament\Settings\LoginAuditSettingsSchema;
use Capell\LoginAudit\Filament\Widgets\LoginAuditsFilamentWidget;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Capell\LoginAudit\Tests\Fixtures\LegacyLoginAuditAdminHost;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

function resetLoginAuditAdminBridgeState(): void
{
    app()->forgetInstance(CapellAdminManager::class);
    CapellAdmin::clearResolvedInstance(CapellAdminManager::class);
    CapellAdmin::clearAdminSurfaceContributions();
}

it('declares its login audit provider for auth-context loading', function (): void {
    $manifest = InstalledRuntimeParity::manifest('login-audit');

    expect($manifest['providers']['auth'] ?? [])->toContain(LoginAuditServiceProvider::class);
});

it('registers login-audit bridges through package-neutral Capell extension points', function (): void {
    CapellCore::markPackageInstalled(LoginAuditServiceProvider::$packageName);

    $adminPanelExtenders = collect(app()->tagged(AdminPanelExtender::TAG))
        ->map(fn (object $extender): string => $extender::class);

    $dashboardContributors = collect(app()->tagged(DashboardSettingsContributor::TAG))
        ->map(fn (object $contributor): string => $contributor::class);

    expect($adminPanelExtenders)->toContain(LoginAuditAdminPanelExtender::class)
        ->and($dashboardContributors)->toContain(LoginAuditDashboardSettingsContributor::class)
        ->and(CapellCore::getProtectedTables())->toContain(config('login-audit.table_name', 'login_audit'))
        ->and(CapellCore::getModels())->toContain(LoginAudit::class);
});

it('registers login-audit settings in the settings registry', function (): void {
    $registry = resolve(SettingsSchemaRegistry::class);

    expect($registry->getSettingsClass('login_audit'))
        ->toBe(LoginAuditSettings::class)
        ->and($registry->getSchema('login_audit', 'LoginAuditSettingsSchema'))
        ->toBe(LoginAuditSettingsSchema::class);

    $surfaces = resolve(ExtensionManagementSurfaceRegistry::class)
        ->surfacesForPackage(LoginAuditServiceProvider::$packageName);

    expect($surfaces[0]->settingsGroup ?? null)->toBe('login_audit');
});

it('does not register admin surfaces when login-audit is not installed', function (): void {
    $inventory = InstalledRuntimeParity::inventory('login-audit', installed: false);
    $admin = $inventory['admin'];
    $widgets = $inventory['dashboard-widgets'];
    throw_unless(is_array($admin) && is_array($widgets), RuntimeException::class);

    expect(array_column(array_column($admin, 1), 'class'))
        ->not->toContain(LoginAuditResource::class)
        ->and($widgets)
        ->not->toContain(LoginAuditsFilamentWidget::class);
});

it('registers admin surfaces when login-audit is installed', function (): void {
    InstalledRuntimeParity::assertPackage('login-audit', static function (): void {
        expect(CapellAdmin::getAdminSurfaceRegistry()->resources())
            ->toContain(LoginAuditResource::class)
            ->and(CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::SystemHealth))
            ->toContain(LoginAuditsFilamentWidget::class);
    });
});

it('registers daily login audit purge against the vendor command', function (): void {
    $events = array_values(array_filter(resolve(Schedule::class)->events(), static fn (Event $event): bool => is_string($event->command) && str_contains($event->command, 'authentication-log:purge')));

    expect($events)->toHaveCount(1);
    expect($events[0]->expression)->toBe('0 0 * * *')
        ->and($events[0]->withoutOverlapping)->toBeTrue()
        ->and($events[0]->onOneServer)->toBeTrue();
});

it('maps login audit configuration into vendor authentication log capture configuration', function (): void {
    config()->set('authentication-log.table_name', 'authentication_log');
    config()->set('authentication-log.listeners', []);
    config()->set('authentication-log.events', []);

    (new LoginAuditServiceProvider(app()))->register();

    expect(config('authentication-log.table_name'))->toBe(config('login-audit.table_name', 'login_audit'))
        ->and(config('authentication-log.listeners'))->toBe(config('login-audit.listeners'))
        ->and(config('authentication-log.events'))->toBe(config('login-audit.events'));
});

it('registers the current login-audit admin bridge surface', function (): void {
    resetLoginAuditAdminBridgeState();

    (new LoginAuditAdminBridge)->register(
        resolve(AdminBridgeRegistrar::class),
        AdminBridgeContextData::forPackage(LoginAuditServiceProvider::$packageName),
    );

    $surfaceRegistry = CapellAdmin::getAdminSurfaceRegistry();

    expect(collect(app()->tagged(UserResourceBridge::TAG))->contains(
        fn (object $bridge): bool => $bridge instanceof LoginAuditUserSchemaExtender,
    ))->toBeTrue()
        ->and($surfaceRegistry->panelExtenders())->toContain(LoginAuditAdminPanelExtender::class)
        ->and($surfaceRegistry->resources())->toContain(LoginAuditResource::class)
        ->and(CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::SystemHealth))->toContain(LoginAuditsFilamentWidget::class)
        ->and(collect(app()->tagged(DashboardSettingsContributor::TAG))->contains(
            fn (object $contributor): bool => $contributor instanceof LoginAuditDashboardSettingsContributor,
        ))->toBeTrue();
});

it('keeps the legacy admin fallback when the bridge host is unavailable', function (): void {
    InstalledRuntimeState::run(function (): void {
        $application = InstalledRuntimeTestCase::boot(
            InstalledRuntimeParity::manifest('login-audit'),
            false,
            sourceRoot: dirname(__DIR__, 3),
        );
        $host = new LegacyLoginAuditAdminHost(resolve(CapellAdminManager::class));
        CapellAdmin::swap($host);
        InstalledRuntimeTestCase::prepareLateInstallMigrations($application);
        CapellCore::markPackageInstalled(LoginAuditServiceProvider::$packageName);
        RefreshInstalledPackageRuntimeAction::run(
            CapellCore::getPackage(LoginAuditServiceProvider::$packageName),
        );

        expect(collect($application->tagged(UserResourceBridge::TAG))->contains(
            fn (object $bridge): bool => $bridge instanceof LoginAuditUserSchemaExtender,
        ))->toBeTrue()
            ->and(collect($application->tagged(AdminPanelExtender::TAG))->contains(
                fn (object $extender): bool => $extender instanceof LoginAuditAdminPanelExtender,
            ))->toBeTrue()
            ->and(collect($application->tagged(DashboardSettingsContributor::TAG))->contains(
                fn (object $contributor): bool => $contributor instanceof LoginAuditDashboardSettingsContributor,
            ))->toBeTrue()
            ->and(collect($host->legacy->surfaceContributions)->pluck('class'))->toContain(LoginAuditResource::class)
            ->and(array_keys($host->legacy->dashboardFilamentWidgets))->toContain(LoginAuditsFilamentWidget::class);
    });
});
