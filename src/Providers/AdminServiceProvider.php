<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Providers;

use Capell\Admin\Contracts\Bridges\UserResourceBridge;
use Capell\Admin\Contracts\DashboardSettingsContributor;
use Capell\Admin\Contracts\Extenders\AdminPanelExtender;
use Capell\Admin\Data\AdminSurfaceContributionData;
use Capell\Admin\Enums\DashboardEnum;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Support\Bridges\AdminBridgeRegistrar;
use Capell\Core\Support\Packages\RegistersInstalledRuntime;
use Capell\LoginAudit\Bridges\LoginAuditAdminBridge;
use Capell\LoginAudit\Extenders\LoginAuditUserSchemaExtender;
use Capell\LoginAudit\Filament\Extenders\LoginAuditAdminPanelExtender;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Filament\Settings\Contributors\LoginAuditDashboardSettingsContributor;
use Capell\LoginAudit\Filament\Widgets\LoginAuditsFilamentWidget;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Override;
use Throwable;

class AdminServiceProvider extends ServiceProvider
{
    use RegistersInstalledRuntime;

    #[Override]
    public function register(): void
    {
        // tapp/filament-authentication-log reads the misspelled "AutenticationLogResource"
        // config key in ListAuthenticationLogs::getResource(), so that override is the
        // load-bearing one. The correctly-spelled key is set defensively in case the
        // vendor fixes the typo in a future release.
        Config::set(
            'filament-authentication-log.resources.AuthenticationLogResource',
            LoginAuditResource::class,
        );
        Config::set(
            'filament-authentication-log.resources.AutenticationLogResource',
            LoginAuditResource::class,
        );
        Config::set('filament-authentication-log.authenticatable.field-to-display', 'name');
        $this->registerInstalledRuntime(LoginAuditServiceProvider::$packageName, 'admin');
    }

    protected function bootInstalledRuntime(): void
    {
        $this->registerAdminIntegration();
    }

    private function registerAdminIntegration(): void
    {
        if ($this->supportsAdminBridges()) {
            CapellAdmin::registerAdminBridge(LoginAuditServiceProvider::$packageName, LoginAuditAdminBridge::class);
            CapellAdmin::bootAdminBridges(LoginAuditServiceProvider::$packageName);

            return;
        }

        $this->app->scoped(LoginAuditUserSchemaExtender::class);
        $this->app->tag([LoginAuditUserSchemaExtender::class], UserResourceBridge::TAG);
        $this->app->tag([LoginAuditAdminPanelExtender::class], AdminPanelExtender::TAG);
        $this->app->tag([LoginAuditDashboardSettingsContributor::class], DashboardSettingsContributor::TAG);

        CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::resource(
            class: LoginAuditResource::class,
            group: 'LoginAudit',
        ));
        CapellAdmin::registerDashboardFilamentWidget(LoginAuditsFilamentWidget::class, DashboardEnum::SystemHealth);
    }

    private function supportsAdminBridges(): bool
    {
        try {
            $admin = CapellAdmin::getFacadeRoot();
        } catch (Throwable) {
            return false;
        }

        return is_object($admin)
            && method_exists($admin, 'registerAdminBridge')
            && method_exists($admin, 'bootAdminBridges')
            && class_exists(LoginAuditAdminBridge::class)
            && class_exists(AdminBridgeRegistrar::class);
    }
}
