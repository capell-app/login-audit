<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Filament\Widgets;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\LoginAudit\Actions\BuildLoginAuditsQueryAction;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Models\LoginAudit;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Support\Stringable;
use Override;

final class LoginAuditsFilamentWidget extends BaseWidget implements CapellFilamentWidgetContract
{
    use GatedByRoleAndSettings;

    /** @var list<string> */
    protected static array $rolesConfigKeys = ['administrator', 'super_admin'];

    protected static string $settingsKey = 'login_audits';

    /** @var int|string|array<string, int|null> */
    protected int|string|array $columnSpan = ['md' => 2];

    protected static ?int $sort = 6;

    #[Override]
    public static function canView(): bool
    {
        return self::canViewCheck() && LoginAuditResource::canViewAny();
    }

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->getTableQuery())
            ->paginationPageOptions([5])
            ->queryStringIdentifier('login-audits')
            ->searchable(false)
            ->heading(__('capell-login-audit::dashboard.access_logs'))
            ->columns($this->getTableColumns())
            ->defaultSort('login_at', 'desc')
            ->recordClasses(
                fn (LoginAudit $record): ?string => $record->authenticatable === null ? 'table-row-warning' : null,
            )
            ->headerActions([
                Action::make('view-all')
                    ->label(__('capell-admin::button.view_all'))
                    ->button()
                    ->color('gray')
                    ->url(LoginAuditResource::getUrl()),
            ]);
    }

    /**
     * @param  Builder<Model>  $query
     * @return CursorPaginator<array-key, mixed>
     */
    #[Override]
    protected function paginateTableQuery(Builder $query): CursorPaginator
    {
        $recordsPerPage = $this->getTableRecordsPerPage();

        return $query->cursorPaginate(
            perPage: $recordsPerPage === 'all' ? $query->count() : (int) $recordsPerPage,
            cursorName: (in_array($this->getTable()->getQueryStringIdentifier(), [null, '', '0'], true) ? 'login-audits' : $this->getTable()->getQueryStringIdentifier()) . '_cursor',
        );
    }

    /**
     * @return Builder<LoginAudit>
     */
    #[Override]
    protected function getTableQuery(): Builder
    {
        return BuildLoginAuditsQueryAction::run();
    }

    /**
     * @return array<int, mixed>
     */
    #[Override]
    protected function getTableColumns(): array
    {
        return [
            Split::make([
                Stack::make([
                    TextColumn::make('authenticatable.name')
                        ->label(__('capell-admin::table.user_who_logged_in'))
                        ->url(fn (LoginAudit $record): ?string => $this->getFilamentUrl($record))
                        ->color(fn (LoginAudit $record): ?string => $record->authenticatable === null ? 'danger' : null)
                        ->getStateUsing(
                            function (LoginAudit $record): string {
                                if ($record->authenticatable === null) {
                                    return __('capell-admin::generic.missing');
                                }

                                $name = (string) data_get($record->authenticatable, 'name', '');
                                $email = (string) data_get($record->authenticatable, 'email', '');

                                return Str::of($name)
                                    ->when($email !== '', fn (Stringable $str): Stringable => $str->append(' (' . $email . ')'))
                                    ->toString();
                            },
                        ),
                    TextColumn::make('ip_address_hash')
                        ->label(__('capell-login-audit::settings.ip_fingerprint')),
                    TextColumn::make('location')
                        ->visible(fn (): bool => config('login-audit.notifications.new-device.location', false)),
                ]),
                TextColumn::make('last_active_at')
                    ->alignment(Alignment::End)
                    ->grow(false)
                    ->getStateUsing(function (TextColumn $column, LoginAudit $record): ?HtmlString {
                        $date = $record->last_seen_at ?? $record->login_at;

                        if ($date === null) {
                            return null;
                        }

                        $loginAt = $date->setTimezone($column->getTimezone());
                        $formattedDate = $loginAt->translatedFormat($column->getTable()->getDefaultDateTimeDisplayFormat());
                        $tooltip = __('capell-admin::generic.last_seen_at', ['date' => $formattedDate]);
                        $label = $loginAt->isSameMinute(now($loginAt->getTimezone())) ? __('capell-admin::generic.online_now') : $loginAt->diffForHumans();

                        return new HtmlString(
                            <<<BLADE
                            <span x-tooltip.raw="{$tooltip}">
                              {$label}
                            </span>
                        BLADE
                        );
                    }),
            ]),
        ];
    }

    private function getFilamentUrl(LoginAudit $record): ?string
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if ($record->authenticatable === null || $panel === null) {
            return null;
        }

        $name = 'filament.' . $panel->getId() . '.resources.' . Str::plural(Str::lower(class_basename($record->authenticatable::class))) . '.edit';

        return Route::has($name) ? route($name, ['record' => $record->authenticatable_id]) : null;
    }
}
