<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Filament\Resources\LoginAudits;

use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\Concerns\HasConfiguredTable;
use Capell\LoginAudit\Filament\Resources\LoginAudits\Tables\LoginAuditsTable;
use Capell\LoginAudit\Models\LoginAudit;
use Filament\Tables\Table;
use Override;
use Tapp\FilamentAuthenticationLog\Resources\AuthenticationLogResource;

class LoginAuditResource extends AuthenticationLogResource
{
    use HasConfiguredTable;

    protected static ?string $slug = 'login-audit/login-audits';

    protected static ?string $model = LoginAudit::class;

    protected static string $tableConfigurator = LoginAuditsTable::class;

    #[Override]
    public static function table(Table $table): Table
    {
        return static::getTableConfigurator()::configure($table);
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-login-audit::navigation.login_audits');
    }

    /**
     * The vendor parent calls these Authentication Logs; Capell uses one name, Access Logs, in the sidebar, title and breadcrumb.
     */
    #[Override]
    public static function getLabel(): string
    {
        return (string) __('capell-login-audit::navigation.login_audit');
    }

    #[Override]
    public static function getPluralLabel(): string
    {
        return (string) __('capell-login-audit::navigation.login_audits');
    }

    #[Override]
    public static function getNavigationGroup(): ?string
    {
        // The vendor parent declares ?string, so this returns the case value, which the sidebar resolves to Users.
        return NavigationGroupEnum::Users->value;
    }

    /** @return array{section: string, about: string} how Capell's Settings screen lists this screen */
    public static function settingsScreen(): array
    {
        return ['section' => 'people', 'about' => (string) __('capell-login-audit::navigation.settings_screen_about')];
    }
}
