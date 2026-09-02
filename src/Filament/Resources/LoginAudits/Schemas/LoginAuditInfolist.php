<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Filament\Resources\LoginAudits\Schemas;

use Capell\LoginAudit\Data\LoginAuditEventData;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;

/**
 * The row-detail disclosure for a single access log event.
 *
 * Everything an operator needs while investigating, including the complete
 * pseudonymous IP fingerprint, lives here rather than in the table, so the
 * index stays readable and the fingerprint is only revealed deliberately.
 */
final class LoginAuditInfolist
{
    /**
     * @return list<Section>
     */
    public static function components(LoginAuditEventData $event): array
    {
        return [
            Section::make(__('capell-login-audit::settings.detail_event'))
                ->columns(2)
                ->schema([
                    TextEntry::make('outcome')
                        ->label(__('capell-login-audit::settings.access_status'))
                        ->badge()
                        ->color($event->outcome->color())
                        ->state($event->outcomeLabel()),
                    TextEntry::make('session_state')
                        ->label(__('capell-login-audit::settings.session_state'))
                        ->badge()
                        ->color($event->sessionState->color())
                        ->state($event->sessionState->label()),
                    TextEntry::make('user')
                        ->label(__('capell-admin::table.user_who_logged_in'))
                        ->color($event->userMissing ? 'danger' : null)
                        ->state($event->userLabel()),
                    TextEntry::make('login_at')
                        ->label(__('filament-authentication-log::filament-authentication-log.column.login_at'))
                        ->placeholder(__('capell-admin::generic.missing'))
                        ->state($event->occurredAt?->toDayDateTimeString()),
                    TextEntry::make('last_activity_at')
                        ->label(__('capell-login-audit::settings.last_activity_at'))
                        ->placeholder(__('capell-admin::generic.missing'))
                        ->state($event->lastActivityAt?->toDayDateTimeString()),
                    TextEntry::make('logout_at')
                        ->label(__('filament-authentication-log::filament-authentication-log.column.logout_at'))
                        ->placeholder(__('capell-admin::generic.missing'))
                        ->state($event->endedAt?->toDayDateTimeString()),
                ]),
            Section::make(__('capell-login-audit::settings.detail_origin'))
                ->columns(2)
                ->schema([
                    TextEntry::make('device_name')
                        ->label(__('capell-login-audit::settings.device'))
                        ->state($event->deviceLabelOrMissing()),
                    TextEntry::make('is_trusted')
                        ->label(__('capell-login-audit::settings.trusted_device'))
                        ->badge()
                        ->color($event->isTrusted ? 'success' : 'gray')
                        ->state($event->isTrusted ? __('capell-admin::generic.yes') : __('capell-admin::generic.no')),
                    TextEntry::make('location')
                        ->label(__('capell-admin::table.location'))
                        ->placeholder(__('capell-admin::generic.missing'))
                        ->state($event->location),
                    TextEntry::make('ip_address_hash')
                        ->label(__('capell-login-audit::settings.ip_fingerprint'))
                        ->helperText(__('capell-login-audit::settings.ip_fingerprint_helper'))
                        ->copyable($event->ipFingerprint !== null)
                        ->copyableState($event->ipFingerprint)
                        ->placeholder(__('capell-login-audit::settings.ip_fingerprint_untracked'))
                        ->state($event->ipFingerprint),
                    TextEntry::make('user_agent')
                        ->label(__('filament-authentication-log::filament-authentication-log.column.user_agent'))
                        ->placeholder(__('capell-admin::generic.missing'))
                        ->columnSpanFull()
                        ->state($event->userAgent),
                ]),
            Section::make(__('capell-login-audit::settings.detail_findings'))
                ->visible($event->isSuspicious)
                ->schema([
                    TextEntry::make('suspicious_findings')
                        ->hiddenLabel()
                        ->badge()
                        ->color('warning')
                        ->state($event->suspiciousFindings === []
                            ? [(string) __('capell-login-audit::settings.suspicious_unspecified')]
                            : $event->suspiciousFindings),
                ]),
        ];
    }
}
