<?php

declare(strict_types=1);

use Capell\Admin\Data\Bridges\AdminBridgeContextData;
use Capell\Admin\Enums\DashboardWidgetSectionEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\LoginAudit\Bridges\LoginAuditAdminBridge;
use Capell\LoginAudit\Filament\Extenders\LoginAuditAdminPanelExtender;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Filament\Settings\Contributors\LoginAuditDashboardSettingsContributor;
use Capell\LoginAudit\Filament\Widgets\LoginAuditsFilamentWidget;
use Capell\LoginAudit\Http\Middleware\AdminActivityMiddleware;
use Capell\LoginAudit\Models\LoginAudit;
use Filament\Panel;
use Filament\Tables\Columns\TextColumn;

it('declares login audit dashboard settings keys', function (): void {
    expect((new LoginAuditDashboardSettingsContributor)->settingsKeys())->toBe([
        [
            'key' => 'login_audits',
            'label' => __('capell-login-audit::dashboard.access_logs'),
            'group' => __('capell-login-audit::dashboard.group'),
            'section' => DashboardWidgetSectionEnum::Health,
        ],
    ])->and((new LoginAuditAdminBridge)->isEnabled(AdminBridgeContextData::forPackage('capell-login-audit')))->toBeTrue();
});

it('declares login audit resource labels and pages', function (): void {
    expect(LoginAuditResource::getModel())->toBe(LoginAudit::class)
        ->and(LoginAuditResource::getNavigationGroup())->toBe(NavigationGroupEnum::Users->value)
        ->and(LoginAuditResource::getNavigationLabel())->toBe('Access Logs')
        ->and(LoginAuditResource::getPluralModelLabel())->toBe('Access Logs')
        ->and(LoginAuditResource::getPages())->toHaveKeys(['index']);
});

it('renders a missing-authenticatable row without linking to a user', function (): void {
    $widget = new LoginAuditsFilamentWidget;
    $widget->bootedInteractsWithTable();

    $table = $widget->getTable();
    $column = $table->getColumn('authenticatable.name');
    throw_unless($column instanceof TextColumn, RuntimeException::class);
    $audit = new LoginAudit;
    $audit->forceFill(['id' => 23]);
    $audit->setRelation('authenticatable', null);

    $column->record($audit);

    expect($column->getState())->toBe(__('capell-admin::generic.missing'))
        ->and($column->getUrl())->toBeNull()
        ->and($column->getColor($column->getState()))->toBe('danger')
        ->and($table->getRecordClasses($audit))->toBe(['table-row-warning']);
});

it('registers admin activity middleware without changing the panel topology', function (): void {
    $panel = Panel::make()->id('audit-test');
    $extender = new LoginAuditAdminPanelExtender;
    $extender->extend($panel);
    $extender->extend($panel);

    expect($panel->hasPlugin('authentication-log'))->toBeFalse()
        ->and($panel->getPlugins())->toBe([])
        ->and($panel->getMiddleware())->toContain(AdminActivityMiddleware::class);
});
