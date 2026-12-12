<?php

declare(strict_types=1);

use Capell\LoginAudit\Data\LoginAuditEventData;
use Capell\LoginAudit\Filament\Resources\LoginAudits\Tables\LoginAuditsTable;
use Capell\LoginAudit\Filament\Resources\Users\RelationManagers\LoginAuditsRelationManager;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Support\Filament\AdminSurfaceAssertions;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

it('builds login audit table columns filters and helper fallbacks', function (): void {
    $configured = LoginAuditsTable::configure(loginAuditTableForCoverage(LoginAudit::query()));
    $columns = $configured->getColumns();
    $filters = $configured->getFilters();
    $columnNames = loginAuditComponentNames($columns);
    $authenticatableColumn = $configured->getColumn('authenticatable');
    $filterNames = loginAuditComponentNames($filters);

    $missingRecord = new LoginAudit;
    $missingRecord->setRelation('authenticatable', null);

    expect($columnNames)->toBe([
        'id',
        'login_successful',
        'authenticatable',
        'login_at',
        'device_name',
        'logout_at',
        'is_suspicious',
        'ip_address_hash',
        'user_agent',
        'is_trusted',
        'last_activity_at',
        'location',
    ])
        ->and($authenticatableColumn)->toBeInstanceOf(TextColumn::class)
        ->and($filterNames)->toBe([
            'outcome',
            'is_suspicious',
            'session_state',
            'login_at',
            'is_trusted',
        ])
        ->and(LoginAuditEventData::fromRecord($missingRecord)->userLabel())->toBe(__('capell-admin::generic.missing'))
        ->and($configured->getColumn('authenticatable')?->record($missingRecord)->getUrl())->toBeNull();

    expect($configured->getColumns())->toHaveCount(12)
        ->and($configured->getFilters())->toHaveCount(5)
        ->and($configured->getHeaderActions())->toHaveCount(1)
        ->and(AdminSurfaceAssertions::actionNames($configured->getHeaderActions()))->toContain('exportLoginAuditsCsv', 'exportAllLoginAuditsCsv');
});

it('builds login audit user relation manager table metadata', function (): void {
    $owner = new class extends Model
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;
    };
    $manager = new LoginAuditsRelationManager;
    $manager->ownerRecord = $owner;

    $table = $manager->table(loginAuditTableForCoverage(LoginAudit::query()));
    $columnNames = loginAuditComponentNames($table->getColumns());
    $filterNames = loginAuditComponentNames($table->getFilters());

    expect(LoginAuditsRelationManager::getTitle($owner, 'edit'))->toBe(__('capell-login-audit::settings.login_audits'))
        ->and($columnNames)->toBe([
            'login_successful',
            'login_at',
            'device_name',
            'logout_at',
            'is_suspicious',
            'ip_address_hash',
            'user_agent',
            'is_trusted',
            'last_activity_at',
        ])
        ->and($filterNames)->toBe(['outcome', 'is_suspicious', 'session_state', 'login_at', 'is_trusted'])
        ->and($table->getHeaderActions())->toHaveCount(1)
        ->and(AdminSurfaceAssertions::actionNames($table->getHeaderActions()))->toBe(['exportLoginAuditsCsv', 'exportAllLoginAuditsCsv']);
});

/** @param Builder<LoginAudit> $query */
function loginAuditTableForCoverage(Builder $query): Table
{
    $livewire = Mockery::mock(HasTable::class);
    $livewire->shouldReceive('makeFilamentTranslatableContentDriver')->andReturn(null);

    return Table::make($livewire)->query($query);
}

/**
 * @return list<string>
 */
function loginAuditComponentNames(mixed $components): array
{
    if (! is_array($components)) {
        return [];
    }

    $names = [];

    foreach ($components as $component) {
        if (! is_object($component) || ! method_exists($component, 'getName')) {
            continue;
        }

        $name = $component->getName();

        if (is_string($name)) {
            $names[] = $name;
        }
    }

    return $names;
}
