<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Providers;

use Capell\Admin\Data\Extensions\ExtensionManagementSurfaceData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Support\Embedded\CapellPeople;
use Capell\Admin\Support\Notifications\AdminNotificationGroupRegistry;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Contracts\Security\SecurityInventoryContributor;
use Capell\Core\Contracts\Security\SecurityWeaknessCheck;
use Capell\Core\Enums\Install\InstallMode;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\Core\Support\TableName;
use Capell\LoginAudit\Actions\ApplyLoginAuditSettingsAction;
use Capell\LoginAudit\Actions\RecordLoginAuditPurgeAction;
use Capell\LoginAudit\Actions\SendLoginAuditAdminAlertAction;
use Capell\LoginAudit\Console\Commands\LoginAuditHashSecretsCommand;
use Capell\LoginAudit\Filament\Settings\LoginAuditSettingsSchema;
use Capell\LoginAudit\Http\Middleware\UserActivityMiddleware;
use Capell\LoginAudit\Listeners\FailedLoginListener;
use Capell\LoginAudit\Listeners\LoginListener;
use Capell\LoginAudit\Listeners\LogoutListener;
use Capell\LoginAudit\Listeners\OtherDeviceLogoutListener;
use Capell\LoginAudit\Listeners\UnknownAccountFailedLoginListener;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Observers\LoginAuditObserver;
use Capell\LoginAudit\Observers\ProcessCreatedLoginAuditObserver;
use Capell\LoginAudit\Policies\LoginAuditPolicy;
use Capell\LoginAudit\Security\LoginAuditPurgeStaleCheck;
use Capell\LoginAudit\Security\LoginAuditSecurityInventoryContributor;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Capell\LoginAudit\Support\Privacy\LoginAuditPrivacyContributor;
use Illuminate\Auth\Events\Failed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Override;
use Rappasoft\LaravelAuthenticationLog\Listeners\FailedLoginListener as VendorFailedLoginListener;
use Rappasoft\LaravelAuthenticationLog\Listeners\LoginListener as VendorLoginListener;
use Rappasoft\LaravelAuthenticationLog\Listeners\LogoutListener as VendorLogoutListener;
use Rappasoft\LaravelAuthenticationLog\Listeners\OtherDeviceLogoutListener as VendorOtherDeviceLogoutListener;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog as VendorLoginAudit;
use Spatie\LaravelPackageTools\Package;

final class LoginAuditServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-login-audit';

    public static string $packageName = 'capell-app/login-audit';

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile('login-audit')
            ->hasTranslations()
            ->hasViews(self::$name)
            ->hasCommands([LoginAuditHashSecretsCommand::class])
            ->hasMigrations([
                '2026_05_10_190857_01_create_login_audit_table',
                '2026_07_09_000001_add_activity_lookup_hashes_to_login_audit_table',
                '2026_07_10_000001_drop_plaintext_ip_from_login_audit_table',
                '2026_08_12_000001_repair_legacy_login_audit_schema',
                '2026_11_14_000001_allow_actorless_login_audit_rows',
                '2026_11_23_000001_add_hash_key_id_to_login_audit_table',
                '2026_12_06_000001_shorten_prefixed_login_audit_index_names',
            ]);
    }

    #[Override]
    public function registeringPackage(): void
    {
        parent::registeringPackage();

        $this->syncVendorAuthenticationLogConfiguration();
        $this->replaceUpstreamListeners();
        $this->app->register(AdminServiceProvider::class);
    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        $this->app->tag([LoginAuditSecurityInventoryContributor::class], SecurityInventoryContributor::TAG);
        $this->app->tag([LoginAuditPurgeStaleCheck::class], SecurityWeaknessCheck::TAG);

        $this
            ->registerModels()
            ->registerUserRelation()
            ->registerPolicies()
            ->registerSettings()
            ->syncSettings()
            ->registerNotificationGroups()
            ->registerPrivacyContributors()
            ->registerProtectedTables()
            ->registerMiddlewareAliases()
            ->registerPurgeSchedule();

        Event::listen(Failed::class, UnknownAccountFailedLoginListener::class);

        VendorLoginAudit::observe([
            LoginAuditObserver::class,
            ProcessCreatedLoginAuditObserver::class,
        ]);
    }

    private function registerModels(): self
    {
        Config::set('login-audit.login_audit_model', LoginAudit::class);
        $this->syncVendorAuthenticationLogConfiguration();

        $this->surface()->models([LoginAudit::class]);

        return $this;
    }

    /**
     * The upstream provider is discovered on its own and registers whichever
     * listeners its config names when it registers, which can be before this
     * package's config exists and is the upstream listeners in an application
     * that never published a config. Those write to a table that only this
     * package's migrations create, so a sign-in failed with "no such table"
     * whenever Login Audit was present but not installed. Binding each
     * upstream listener to its Capell replacement makes the container hand out
     * the replacement whatever was registered and in whatever order, and each
     * replacement does nothing until the package is installed.
     */
    private function replaceUpstreamListeners(): void
    {
        $this->app->bind(VendorLoginListener::class, LoginListener::class);
        $this->app->bind(VendorFailedLoginListener::class, FailedLoginListener::class);
        $this->app->bind(VendorLogoutListener::class, LogoutListener::class);
        $this->app->bind(VendorOtherDeviceLogoutListener::class, OtherDeviceLogoutListener::class);
    }

    /**
     * The user screens read sign-in history through an `authentications`
     * relation. A user model that declares its own (or carries the upstream
     * trait) keeps it; any other configured user model gets the relation here,
     * so the host application needs no Login Audit code in its model.
     */
    private function registerUserRelation(): self
    {
        $userModel = config('auth.providers.users.model');

        if (is_string($userModel)
            && is_a($userModel, Model::class, true)
            && ! method_exists($userModel, 'authentications')
        ) {
            $userModel::resolveRelationUsing(
                'authentications',
                static fn (Model $user): MorphMany => $user->morphMany(LoginAudit::class, 'authenticatable')->latest('login_at'),
            );
        }

        return $this;
    }

    private function registerPolicies(): self
    {
        Gate::policy(LoginAudit::class, LoginAuditPolicy::class);

        return $this;
    }

    private function registerSettings(): self
    {
        $this->surface()->settingsClass('login_audit', LoginAuditSettings::class);
        $this->surface()->settingsSchema('login_audit', LoginAuditSettingsSchema::class);
        CapellAdmin::registerExtensionManagementSurface(ExtensionManagementSurfaceData::settings(
            packageName: self::$packageName,
            label: 'capell-login-audit::settings.security_access',
            settingsGroup: 'login_audit',
            icon: 'heroicon-o-shield-check',
        ));

        return $this;
    }

    private function syncSettings(): self
    {
        ApplyLoginAuditSettingsAction::run();
        $this->syncVendorAuthenticationLogConfiguration();

        return $this;
    }

    private function registerNotificationGroups(): self
    {
        $this->app->booted(function (): void {
            $this->callAfterResolving(AdminNotificationGroupRegistry::class, function (AdminNotificationGroupRegistry $registry): void {
                $registry->register(
                    key: SendLoginAuditAdminAlertAction::NOTIFICATION_GROUP,
                    label: (string) __('capell-login-audit::settings.alert_group_label'),
                    description: (string) __('capell-login-audit::settings.alert_group_description'),
                    defaultRecipients: fn (): EloquentCollection => $this->defaultAlertRecipients(),
                );
            });
        });

        return $this;
    }

    /**
     * @return EloquentCollection<int, Model>
     */
    private function defaultAlertRecipients(): EloquentCollection
    {
        if (InstallMode::isEmbedded()) {
            return CapellPeople::owners();
        }

        $userModel = config('auth.providers.users.model');

        if (! is_string($userModel) || ! is_a($userModel, Model::class, true)) {
            return new EloquentCollection;
        }

        return $userModel::query()
            ->get()
            ->filter(static function (Model $user): bool {
                if (! $user instanceof Authenticatable) {
                    return false;
                }

                return SiteScope::isGlobalActor($user);
            })
            ->values();
    }

    private function registerProtectedTables(): self
    {
        CapellCore::registerProtectedTable(fn (): string => TableName::resolve(Config::string('login-audit.table_name', 'login_audit')));

        return $this;
    }

    private function registerPrivacyContributors(): self
    {
        $this->app->tag([LoginAuditPrivacyContributor::class], PrivacySubjectRegistry::EXPORTER_TAG);
        $this->app->tag([LoginAuditPrivacyContributor::class], PrivacySubjectRegistry::ERASER_TAG);

        return $this;
    }

    private function registerMiddlewareAliases(): self
    {
        Route::aliasMiddleware('frontend.activity', UserActivityMiddleware::class);

        return $this;
    }

    private function registerPurgeSchedule(): self
    {
        return $this->registerSchedule(static function (Schedule $schedule): void {
            ApplyLoginAuditSettingsAction::run();

            $schedule
                ->command('authentication-log:purge')
                ->before(static function (): void {
                    ApplyLoginAuditSettingsAction::run();
                })
                ->onSuccess(static function (): void {
                    RecordLoginAuditPurgeAction::run();
                })
                ->withoutOverlapping()
                ->onOneServer()
                ->daily();
        });
    }

    private function syncVendorAuthenticationLogConfiguration(): void
    {
        Config::set('authentication-log.table_name', TableName::resolve(Config::string('login-audit.table_name', 'login_audit')));
        Config::set('authentication-log.db_connection', config('login-audit.db_connection'));
        // The first sync runs in registeringPackage(), before this package's own
        // config has merged. Overwriting the vendor listener/event maps with []
        // at that point makes rappasoft's provider fall back to its stock
        // listeners, whose IP+UA lookup queries the plaintext ip_address column
        // this package's drop_plaintext_ip migration removes. Only overwrite
        // once the merged values actually exist.
        $events = config('login-audit.events');

        if (is_array($events) && $events !== []) {
            Config::set('authentication-log.events', $events);
        }

        $listeners = config('login-audit.listeners');

        if (is_array($listeners) && $listeners !== []) {
            Config::set('authentication-log.listeners', $listeners);
        }

        // Same trap for the remaining keys: the pre-merge sync wrote [] over the
        // vendor notification defaults, so `notifications.new-device.enabled`
        // resolved to null and no NewDevice notification was ever sent unless
        // the package was installed and its settings sync ran afterwards.
        $notifications = config('login-audit.notifications');

        if (is_array($notifications) && $notifications !== []) {
            Config::set('authentication-log.notifications', $notifications);
        }

        $suspicious = config('login-audit.suspicious');

        if (is_array($suspicious) && $suspicious !== []) {
            Config::set('authentication-log.suspicious', $suspicious);
        }

        if (config()->has('login-audit.purge')) {
            Config::set('authentication-log.purge', config('login-audit.purge'));
        }

        if (config()->has('login-audit.behind_cdn')) {
            Config::set('authentication-log.behind_cdn', config('login-audit.behind_cdn'));
        }
    }
}
