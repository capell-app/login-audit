<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Filament\Resources\LoginAudits\Tables;

use Capell\Admin\Filament\Components\Tables\Columns\DateColumn;
use Capell\Admin\Filament\Components\Tables\Columns\IdentifierColumn;
use Capell\Admin\Filament\Contracts\TableConfigurator;
use Capell\LoginAudit\Actions\BuildLoginAuditsCsvAction;
use Capell\LoginAudit\Data\LoginAuditEventData;
use Capell\LoginAudit\Filament\Resources\LoginAudits\Schemas\LoginAuditInfolist;
use Capell\LoginAudit\Models\LoginAudit;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Override;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The access log index, arranged for investigation rather than for storage.
 *
 * Every column reads from {@see LoginAuditEventData} so the table shows a
 * labelled outcome, session state, and decoded detection findings instead of
 * raw booleans and an unreadable fingerprint.
 */
class LoginAuditsTable implements TableConfigurator
{
    #[Override]
    public static function configure(Table $table): Table
    {
        return $table
            ->emptyStateHeading(fn (HasTable $livewire): string => $livewire->hasTableSearch() || $livewire->getTable()->isFiltered() ? __('capell-login-audit::settings.login_audits_empty') : __('capell-login-audit::settings.login_audits_none'))
            ->emptyStateDescription(fn (HasTable $livewire): string => $livewire->hasTableSearch() || $livewire->getTable()->isFiltered() ? __('capell-login-audit::settings.login_audits_empty_description') : __('capell-login-audit::settings.login_audits_none_description'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['authenticatable']))
            ->defaultSort('login_at', 'desc')
            ->columns(static::getTableColumns())
            ->filters(self::getTableFilters())
            ->recordActions([
                self::inspectAction(),
            ])
            ->headerActions([self::exportCsvActionGroup()]);
    }

    /**
     * A row-detail disclosure carrying user agent, location, trusted state,
     * activity and logout times, the complete fingerprint, and decoded
     * suspicious findings.
     *
     * The complete fingerprint is the most sensitive value on the row, so the
     * action carries its own view check rather than relying on the resource
     * gate alone.
     */
    public static function inspectAction(): Action
    {
        return Action::make('inspectLoginAudit')
            ->authorize(fn (LoginAudit $record): bool => Gate::allows('view', $record))
            ->label(__('capell-login-audit::settings.inspect'))
            ->icon('heroicon-m-magnifying-glass')
            ->color('gray')
            ->modalHeading(__('capell-login-audit::settings.inspect_heading'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('capell-login-audit::settings.close'))
            ->schema(fn (LoginAudit $record): array => LoginAuditInfolist::components(
                LoginAuditEventData::fromRecord($record),
            ));
    }

    /**
     * @param  Builder<LoginAudit>  $query
     * @return Builder<LoginAudit>
     */
    public static function applyOutcomeFilter(Builder $query, mixed $value): Builder
    {
        return match ($value) {
            'successful' => $query->where('login_successful', true),
            'failed' => $query->where('login_successful', false),
            default => $query,
        };
    }

    /**
     * An active session is a successful login that has not been closed; a
     * failed attempt opens no session and matches neither option.
     *
     * @param  Builder<LoginAudit>  $query
     * @return Builder<LoginAudit>
     */
    public static function applySessionStateFilter(Builder $query, mixed $value): Builder
    {
        return match ($value) {
            'active' => $query->where('login_successful', true)->whereNull('logout_at'),
            'ended' => $query->where('login_successful', true)->whereNotNull('logout_at'),
            default => $query,
        };
    }

    /**
     * By the name shown in the column. A row whose person is gone, or who signs in with another
     * kind of account, has no name to sort by and comes together at one end.
     *
     * @param  Builder<LoginAudit>  $query
     * @return Builder<LoginAudit>
     */
    public static function applyPersonSort(Builder $query, string $direction): Builder
    {
        $model = config('auth.providers.users.model');
        $person = is_string($model) && is_a($model, Model::class, true) ? new $model : null;

        if (! $person instanceof Model) {
            return $query;
        }

        $audit = $query->getModel();

        return $query->orderBy(
            $person->newQueryWithoutScopes()
                ->select($person->qualifyColumn('name'))
                ->whereColumn($person->getQualifiedKeyName(), $audit->qualifyColumn('authenticatable_id'))
                ->whereIn($audit->qualifyColumn('authenticatable_type'), array_values(array_unique([$person::class, $person->getMorphClass()])))
                ->limit(1),
            $direction === 'desc' ? 'desc' : 'asc',
        );
    }

    /**
     * @return list<BaseFilter>
     */
    public static function getTableFilters(): array
    {
        return [
            SelectFilter::make('outcome')
                ->label(__('capell-login-audit::settings.access_status'))
                ->options([
                    'successful' => __('capell-login-audit::settings.access_successful'),
                    'failed' => __('capell-login-audit::settings.access_failed'),
                ])
                ->query(fn (Builder $query, array $data): Builder => self::applyOutcomeFilter($query, $data['value'] ?? null)),
            TernaryFilter::make('is_suspicious')
                ->label(__('capell-login-audit::settings.suspicious')),
            SelectFilter::make('session_state')
                ->label(__('capell-login-audit::settings.session_state'))
                ->options([
                    'active' => __('capell-login-audit::settings.session_state_active'),
                    'ended' => __('capell-login-audit::settings.session_state_ended'),
                ])
                ->query(fn (Builder $query, array $data): Builder => self::applySessionStateFilter($query, $data['value'] ?? null)),
            Filter::make('login_at')
                ->schema([
                    DatePicker::make('login_from')
                        ->label(__('capell-admin::filter.login_from')),
                    DatePicker::make('login_until')
                        ->label(__('capell-admin::filter.login_until')),
                ])
                ->query(fn (Builder $query, array $data): Builder => $query
                    ->when(
                        $data['login_from'],
                        fn (Builder $query, string $date): Builder => $query->whereDate('login_at', '>=', $date),
                    )
                    ->when(
                        $data['login_until'],
                        fn (Builder $query, string $date): Builder => $query->whereDate('login_at', '<=', $date),
                    )),
            TernaryFilter::make('is_trusted')
                ->label(__('capell-login-audit::settings.trusted_device')),
        ];
    }

    /**
     * Both exports behind one Export button, so the header carries a single action.
     *
     * @param  (Closure(): Model)|null  $authenticatable
     */
    public static function exportCsvActionGroup(?Closure $authenticatable = null): ActionGroup
    {
        return ActionGroup::make(self::exportCsvActions($authenticatable))
            ->label(__('capell-login-audit::settings.export_csv'))
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->button();
    }

    /**
     * @param  (Closure(): Model)|null  $authenticatable  Resolved when the action runs, after a relation manager has its owner record.
     * @return list<Action>
     */
    public static function exportCsvActions(?Closure $authenticatable = null): array
    {
        return [
            Action::make('exportLoginAuditsCsv')
                ->authorize(fn (): bool => Gate::allows('viewAny', LoginAudit::class))
                ->label(__('capell-login-audit::settings.export_results'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->outlined()
                ->requiresConfirmation()
                ->modalDescription(fn (HasTable $livewire): string => __('capell-login-audit::settings.export_results_scope', [
                    'count' => $livewire->getFilteredTableQuery()?->count() ?? 0,
                ]))
                ->action(fn (HasTable $livewire): StreamedResponse => self::downloadCsv($authenticatable instanceof Closure ? $authenticatable() : null, $livewire)),
            Action::make('exportAllLoginAuditsCsv')
                ->authorize(fn (): bool => Gate::allows('viewAny', LoginAudit::class))
                ->label(__('capell-login-audit::settings.export_all'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription($authenticatable instanceof Closure ? __('capell-login-audit::settings.export_all_scope_user') : __('capell-login-audit::settings.export_all_scope'))
                ->action(fn (): StreamedResponse => self::downloadCsv($authenticatable instanceof Closure ? $authenticatable() : null)),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function getTableColumns(): array
    {
        return [
            IdentifierColumn::make('id'),
            TextColumn::make('login_successful')
                ->label(__('capell-login-audit::settings.access_status'))
                ->badge()
                ->getStateUsing(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->outcomeLabel())
                ->color(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->outcome->color())
                ->icon(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->outcome->icon())
                ->sortable(),
            TextColumn::make('authenticatable')
                ->label(__('capell-admin::table.user_who_logged_in'))
                ->color(fn (LoginAudit $record): ?string => $record->authenticatable === null ? 'danger' : null)
                ->getStateUsing(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->userLabel())
                ->url(fn (LoginAudit $record): ?string => self::getAuthenticatableUrl($record))
                ->sortable(query: self::applyPersonSort(...)),
            DateColumn::make('login_at')
                ->label(trans('filament-authentication-log::filament-authentication-log.column.login_at')),
            TextColumn::make('device_name')
                ->label(__('capell-login-audit::settings.device'))
                ->getStateUsing(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->deviceLabelOrMissing())
                ->description(fn (LoginAudit $record): ?string => LoginAuditEventData::fromRecord($record)->location)
                ->searchable()
                ->sortable(),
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
                ->getStateUsing(fn (LoginAudit $record): ?string => LoginAuditEventData::fromRecord($record)->suspiciousSummary())
                ->sortable(),
            // The stored value is a keyed, non-reversible fingerprint. It is
            // abbreviated here and revealed in full only by the row detail
            // action; searching and sorting still hit the real column.
            TextColumn::make('ip_address_hash')
                ->label(__('capell-login-audit::settings.ip_fingerprint'))
                ->getStateUsing(fn (LoginAudit $record): string => LoginAuditEventData::fromRecord($record)->ipFingerprintLabel())
                ->searchable()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('user_agent')
                ->label(trans('filament-authentication-log::filament-authentication-log.column.user_agent'))
                ->searchable()
                ->sortable()
                ->wrap()
                ->limit(50)
                ->tooltip(function (TextColumn $column): ?string {
                    $state = $column->getState();

                    if (! is_string($state) || mb_strlen($state) <= $column->getCharacterLimit()) {
                        return null;
                    }

                    return $state;
                })
                ->toggleable(isToggledHiddenByDefault: true),
            IconColumn::make('is_trusted')
                ->label(__('capell-login-audit::settings.trusted_device'))
                ->boolean()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            DateColumn::make('last_activity_at')
                ->label(__('capell-login-audit::settings.last_activity_at'))
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('location')
                ->label(__('capell-admin::table.location'))
                ->getStateUsing(fn (LoginAudit $record): ?string => LoginAuditEventData::fromRecord($record)->location)
                ->placeholder(__('capell-admin::generic.missing'))
                ->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    private static function downloadCsv(?Model $authenticatable = null, ?HasTable $livewire = null): StreamedResponse
    {
        Gate::authorize('viewAny', LoginAudit::class);
        $query = $livewire?->getFilteredTableQuery();
        abort_if($livewire instanceof HasTable && ! $query instanceof Builder, 403);

        return response()->streamDownload(
            function () use ($authenticatable, $query): void {
                echo BuildLoginAuditsCsvAction::run($authenticatable, $query);
            },
            'login-audits-' . ($livewire instanceof HasTable ? 'filtered-' : 'complete-') . now()->format('Y-m-d-His') . '.csv',
            ['Content-Type' => 'text/csv'],
        );
    }

    private static function getAuthenticatableUrl(LoginAudit $record): ?string
    {
        $authenticatable = $record->authenticatable;
        $panel = Filament::getCurrentOrDefaultPanel();

        if (! $authenticatable instanceof Model || $panel === null) {
            return null;
        }

        $name = 'filament.' . $panel->getId() . '.resources.' . Str::plural(Str::lower(class_basename($authenticatable::class))) . '.edit';

        // An account of another kind, such as a shop customer, has no screen in the admin to link to.
        return Route::has($name) ? route($name, ['record' => $authenticatable->getKey()]) : null;
    }
}
