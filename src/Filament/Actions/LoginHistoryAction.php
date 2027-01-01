<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Filament\Actions;

use Capell\LoginAudit\Filament\Resources\Users\RelationManagers\LoginAuditsRelationManager;
use Filament\Actions\Action;
use Filament\Schemas\Components\Livewire;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use Override;

/** The sign-ins of one user, in a drawer from the summary on their page. History never stands in a tab. */
final class LoginHistoryAction extends Action
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('capell-login-audit::settings.login_audits'))
            ->link()
            ->visible(static fn (?Model $record, Component $livewire): bool => $record instanceof Model
                && $record->isRelation('authentications')
                && LoginAuditsRelationManager::canViewForRecord($record, $livewire::class))
            ->slideOver()
            ->modalHeading(__('capell-login-audit::settings.login_audits'))
            ->schema(static fn (Model $record, Component $livewire): array => [
                Livewire::make(LoginAuditsRelationManager::class, ['ownerRecord' => $record, 'pageClass' => $livewire::class])->key('login-history-' . (is_scalar($record->getKey()) ? (string) $record->getKey() : '')),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('capell-admin::button.close'));
    }

    #[Override]
    public static function getDefaultName(): string
    {
        return 'loginHistory';
    }
}
