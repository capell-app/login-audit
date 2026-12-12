<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Filament\Settings;

use Capell\Admin\Filament\Contracts\HasSchema;
use Capell\Admin\Filament\Support\HelperText;
use Capell\LoginAudit\Actions\ResolveUnusualLoginPolicyAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Override;

final class LoginAuditSettingsSchema implements HasSchema
{
    #[Override]
    public static function make(Schema $configurator): array
    {
        return [
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    HelperText::apply(
                        Checkbox::make('track_user_ip_addresses')
                            ->label(__('capell-login-audit::settings.track_user_ip_addresses')),
                        'capell-login-audit::settings.track_user_ip_addresses_helper',
                    ),
                    HelperText::apply(
                        Toggle::make('track_admin_activity')
                            ->label(__('capell-login-audit::settings.track_admin_activity')),
                        'capell-login-audit::settings.track_admin_activity_helper',
                    ),
                    HelperText::apply(
                        Toggle::make('enable_suspicious_detection')
                            ->label(__('capell-login-audit::settings.enable_suspicious_detection')),
                        'capell-login-audit::settings.enable_suspicious_detection_helper',
                    ),
                    HelperText::apply(
                        Toggle::make('enable_geo_location')
                            ->label(__('capell-login-audit::settings.enable_geo_location')),
                        'capell-login-audit::settings.enable_geo_location_helper',
                    ),
                    Toggle::make('check_unusual_login_times')
                        ->label(__('capell-login-audit::settings.check_unusual_login_times'))
                        ->helperText(static fn (): string => ResolveUnusualLoginPolicyAction::run()->description()),
                    HelperText::apply(
                        Toggle::make('alert_new_devices')
                            ->label(__('capell-login-audit::settings.alert_new_devices')),
                        'capell-login-audit::settings.alert_new_devices_helper',
                    ),
                    HelperText::apply(
                        Toggle::make('alert_failed_logins')
                            ->label(__('capell-login-audit::settings.alert_failed_logins')),
                        'capell-login-audit::settings.alert_failed_logins_helper',
                    ),
                    HelperText::apply(
                        Toggle::make('alert_suspicious_logins')
                            ->label(__('capell-login-audit::settings.alert_suspicious_logins')),
                        'capell-login-audit::settings.alert_suspicious_logins_helper',
                    ),
                    HelperText::apply(
                        Toggle::make('allow_staff_approved_two_factor_resets')
                            ->label(__('capell-login-audit::settings.allow_staff_approved_two_factor_resets')),
                        __('capell-login-audit::settings.allow_staff_approved_two_factor_resets_helper'),
                        false,
                    ),
                    TextEntry::make('last_purged_at')
                        ->label(__('capell-login-audit::settings.last_purged_at'))
                        ->state(function (TextEntry $component): ?string {
                            // Injecting $state or using Get on this entry re-enters its state callback.
                            $state = $component->getRawState();

                            return is_string($state) ? $state : null;
                        })
                        ->placeholder(__('capell-login-audit::settings.never_purged')),
                ]),
            // The admin Settings screen treats a section keyed "advanced" as its Advanced section.
            Section::make(__('capell-login-audit::settings.advanced'))
                ->key('advanced', isInheritable: false)
                ->collapsed()
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('retention_days')
                        ->label(__('capell-login-audit::settings.retention_days'))
                        ->helperText(__('capell-login-audit::settings.retention_days_helper'))
                        ->integer()
                        ->minValue(1)
                        ->suffix(__('capell-admin::form.days')),
                    TextInput::make('activity_update_grace_seconds')
                        ->label(__('capell-login-audit::settings.activity_update_grace_seconds'))
                        ->helperText(__('capell-login-audit::settings.activity_update_grace_seconds_helper'))
                        ->integer()
                        ->minValue(0)
                        ->suffix(__('capell-login-audit::settings.seconds')),
                    TextInput::make('failed_login_threshold')
                        ->label(__('capell-login-audit::settings.failed_login_threshold'))
                        ->helperText(__('capell-login-audit::settings.failed_login_threshold_helper'))
                        ->integer()
                        ->minValue(2),
                    TextInput::make('failed_login_window_minutes')
                        ->label(__('capell-login-audit::settings.failed_login_window_minutes'))
                        ->helperText(__('capell-login-audit::settings.failed_login_window_minutes_helper'))
                        ->integer()
                        ->minValue(1)
                        ->suffix(__('capell-login-audit::settings.minutes')),
                ]),
        ];
    }
}
