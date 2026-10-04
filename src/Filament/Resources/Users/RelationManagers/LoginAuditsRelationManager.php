<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Filament\Resources\Users\RelationManagers;

use BackedEnum;
use Capell\Admin\Filament\Components\Tables\Columns\DateColumn;
use Capell\LoginAudit\Actions\BuildLoginAuditsCsvAction;
use Capell\LoginAudit\Data\LoginAuditEventData;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Filament\Resources\LoginAudits\Tables\LoginAuditsTable;
use Capell\LoginAudit\Models\LoginAudit;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Gate;
use Override;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One user's access history, projected the same way as the resource index so
 * an operator reads the same outcome, session state, and findings in both.
 */
final class LoginAuditsRelationManager extends RelationManager
{
    protected static string|BackedEnum|null $icon = 'heroicon-o-shield-check';

    protected static ?string $recordTitleAttribute = 'id';

    protected static string $relationship = 'authentications';

    #[Override]
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return LoginAuditResource::canViewAny();
    }

    #[Override]
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('capell-login-audit::settings.login_audits');
    }

    /** @return MorphMany<LoginAudit, Model> */
    #[Override]
    public function getRelationship(): MorphMany
    {
        Gate::authorize('viewAny', LoginAudit::class);

        // The vendor user trait hydrates AuthenticationLog. This surface needs
        // our casts and policy as well as its table, action and CSV projection.
        return $this->getOwnerRecord()->morphMany(LoginAudit::class, 'authenticatable');
    }

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['authenticatable'])
                ->where('authenticatable_type', $this->getOwnerRecord()->getMorphClass())
                ->where('authenticatable_id', $this->getOwnerRecord()->getKey()))
            ->description(__('capell-login-audit::settings.login_audits_description'))
            ->defaultSort('login_at', 'desc')
            ->columns([
                TextColumn::make('login_successful')
                    ->label(__('capell-login-audit::settings.access_status'))
                    ->badge()
                    ->getStateUsing(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->outcomeLabel())
                    ->color(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->outcome->color())
                    ->icon(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->outcome->icon())
                    ->sortable(),
                DateColumn::make('login_at')
                    ->label(trans('filament-authentication-log::filament-authentication-log.column.login_at'))
                    ->sortable(),
                TextColumn::make('device_name')
                    ->label(__('capell-login-audit::settings.device'))
                    ->getStateUsing(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->deviceLabelOrMissing())
                    ->description(fn (LoginAudit $record): ?string => LoginAuditEventData::fromRecord($record)->location),
                TextColumn::make('logout_at')
                    ->label(__('capell-login-audit::settings.session_state'))
                    ->badge()
                    ->getStateUsing(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->sessionState->label())
                    ->color(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->sessionState->color())
                    ->sortable(),
                TextColumn::make('is_suspicious')
                    ->label(__('capell-login-audit::settings.suspicious'))
                    ->badge()
                    ->color('warning')
                    ->wrap()
                    ->placeholder(__('capell-login-audit::settings.suspicious_none'))
                    ->getStateUsing(fn (LoginAudit $record): ?string => LoginAuditEventData::fromRecord($record)->suspiciousSummary()),
                TextColumn::make('ip_address_hash')
                    ->label(__('capell-login-audit::settings.ip_fingerprint'))
                    ->getStateUsing(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->ipFingerprintLabel())
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('user_agent')
                    ->label(trans('filament-authentication-log::filament-authentication-log.column.user_agent'))
                    ->searchable()
                    ->wrap()
                    ->limit(50)
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_trusted')
                    ->label(__('capell-login-audit::settings.trusted_device'))
                    ->boolean()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                DateColumn::make('last_activity_at')
                    ->label(__('capell-login-audit::settings.last_activity_at'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('outcome')
                    ->label(__('capell-login-audit::settings.access_status'))
                    ->options([
                        'successful' => __('capell-login-audit::settings.access_successful'),
                        'failed' => __('capell-login-audit::settings.access_failed'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => LoginAuditsTable::applyOutcomeFilter($query, $data['value'] ?? null)),
                TernaryFilter::make('is_suspicious')
                    ->label(__('capell-login-audit::settings.suspicious')),
                SelectFilter::make('session_state')
                    ->label(__('capell-login-audit::settings.session_state'))
                    ->options([
                        'active' => __('capell-login-audit::settings.session_state_active'),
                        'ended' => __('capell-login-audit::settings.session_state_ended'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => LoginAuditsTable::applySessionStateFilter($query, $data['value'] ?? null)),
                TernaryFilter::make('is_trusted')
                    ->label(__('capell-login-audit::settings.trusted_device')),
            ])
            ->recordActions([
                LoginAuditsTable::inspectAction(),
            ])
            ->headerActions([
                Action::make('exportLoginAuditsCsv')
                    ->authorize(fn (): bool => LoginAuditResource::canViewAny())
                    ->label(__('capell-login-audit::settings.export_csv'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->outlined()
                    ->action(fn (): StreamedResponse => $this->downloadCsv()),
            ]);
    }

    #[Override]
    protected function canCreate(): bool
    {
        return false;
    }

    #[Override]
    protected function canEdit(Model $record): bool
    {
        return false;
    }

    #[Override]
    protected function canDelete(Model $record): bool
    {
        return false;
    }

    private function downloadCsv(): StreamedResponse
    {
        Gate::authorize('viewAny', LoginAudit::class);
        $ownerRecord = $this->getOwnerRecord();

        return response()->streamDownload(
            function () use ($ownerRecord): void {
                echo BuildLoginAuditsCsvAction::run($ownerRecord);
            },
            'login-audits-' . $this->ownerRecordKey($ownerRecord) . '-' . now()->format('Y-m-d-His') . '.csv',
            ['Content-Type' => 'text/csv'],
        );
    }

    private function ownerRecordKey(Model $ownerRecord): string
    {
        $key = $ownerRecord->getKey();

        return is_string($key) || is_int($key) || is_float($key)
            ? (string) $key
            : 'unknown';
    }
}
