<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Extenders;

use Capell\Admin\Data\Schemas\UserSchemaContextData;
use Capell\Admin\Support\Bridges\AbstractUserResourceBridge;
use Capell\LoginAudit\Filament\Actions\LoginHistoryAction;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Models\LoginAudit;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;
use Override;

final class LoginAuditUserSchemaExtender extends AbstractUserResourceBridge
{
    #[Override]
    public function extendSidebarComponents(Schema $schema, UserSchemaContextData $context): array
    {
        if (! $context->record instanceof Model) {
            return [];
        }

        // The counts come from the same audit rows as the history, so they need the same permission.
        if (! LoginAuditResource::canViewAny()) {
            return [];
        }

        $record = $context->record;

        return [
            Section::make(__('capell-login-audit::settings.security_access'))
                ->key('loginAuditSecurity')
                ->compact()
                ->footerActions([LoginHistoryAction::make()])
                ->schema([
                    Grid::make(2)
                        ->schema([
                            $this->summaryText('recent_logins', fn (): int => $this->auditsFor($record)
                                ->where('login_successful', true)
                                ->where('login_at', '>=', now()->subDays(7))
                                ->count()),
                            $this->summaryText('failed_attempts', fn (): int => $this->auditsFor($record)
                                ->where('login_successful', false)
                                ->where('login_at', '>=', now()->subDays(7))
                                ->count()),
                            $this->summaryText('recent_devices', fn (): int => $this->auditsFor($record)
                                ->whereNotNull('device_id')
                                ->where('login_at', '>=', now()->subDays(30))
                                ->distinct()
                                ->count('device_id')),
                            $this->summaryText('active_sessions', fn (): int => $this->auditsFor($record)
                                ->where('login_successful', true)
                                ->whereNull('logout_at')
                                ->count()),
                        ]),
                ]),
        ];
    }

    private function summaryText(string $translationKey, callable $count): Text
    {
        return Text::make(fn (): string => sprintf(
            '%s: %s',
            __('capell-login-audit::settings.' . $translationKey),
            Number::format($count()),
        ));
    }

    /**
     * @return Builder<LoginAudit>
     */
    private function auditsFor(Model $record): Builder
    {
        return LoginAudit::query()
            ->where('authenticatable_type', $record->getMorphClass())
            ->where('authenticatable_id', $record->getKey());
    }
}
