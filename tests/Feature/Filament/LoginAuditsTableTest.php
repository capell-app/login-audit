<?php

declare(strict_types=1);

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\Support\Utils;
use Capell\LoginAudit\Actions\BuildLoginAuditsCsvAction;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Filament\Resources\LoginAudits\Tables\LoginAuditsTable;
use Capell\LoginAudit\Filament\Widgets\LoginAuditsFilamentWidget;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\HtmlString;
use Spatie\Permission\Models\Permission;

uses(CreatesAdminUser::class);

function loginAuditPermission(string $affix): string
{
    $permissions = Utils::getConfig()->permissions;

    return FilamentShield::defaultPermissionKeyBuilder(
        affix: $affix,
        separator: $permissions->separator,
        subject: 'LoginAudit',
        case: $permissions->case,
    );
}

function authenticationLogAuthenticatableColumn(): TextColumn
{
    $reflectionMethod = new ReflectionMethod(LoginAuditsTable::class, 'getTableColumns');

    /** @var array<int, mixed> $columns */
    $columns = $reflectionMethod->invoke(null);

    foreach ($columns as $column) {
        if ($column instanceof TextColumn && $column->getName() === 'authenticatable') {
            return $column;
        }
    }

    throw new RuntimeException('The access log table no longer exposes an authenticatable column.');
}

function formatLoginAuditAuthenticatableColumn(TextColumn $column, LoginAudit $authenticationLog): mixed
{
    foreach (['getStateUsing', 'formatStateUsing'] as $propertyName) {
        $reflectionProperty = new ReflectionProperty($column, $propertyName);

        $callback = $reflectionProperty->getValue($column);

        if ($callback instanceof Closure) {
            $reflectionFunction = new ReflectionFunction($callback);
            $firstParameter = $reflectionFunction->getParameters()[0] ?? null;

            if ($firstParameter?->getName() === 'record') {
                return $callback($authenticationLog);
            }

            return $callback(null, $authenticationLog);
        }
    }

    return null;
}

it('renders authenticatable names as safe text instead of raw html', function (): void {
    $user = User::factory()->create([
        'name' => 'Ben Johnson',
    ]);

    $authenticationLog = LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
    ]);
    $authenticationLog->setRelation('authenticatable', $user);

    $column = authenticationLogAuthenticatableColumn()->record($authenticationLog);
    $formattedState = formatLoginAuditAuthenticatableColumn($column, $authenticationLog);

    expect($formattedState)
        ->toBe('Ben Johnson')
        ->toBeString()
        ->not->toBeInstanceOf(HtmlString::class);
});

it('configures the vendor authentication log table to display user names', function (): void {
    expect(config('filament-authentication-log.authenticatable.field-to-display'))->toBe('name');
});

it('uses operator friendly access log navigation under users', function (): void {
    expect(LoginAuditResource::getNavigationLabel())->toBe('Access Logs')
        ->and(LoginAuditResource::getNavigationGroup())->toBe(__('capell-admin::navigation.group_users'));
});

it('requires global administration and explicit login audit permission for resource access', function (): void {
    Permission::findOrCreate(loginAuditPermission('view_any'));

    test()->actingAsUser();

    expect(LoginAuditResource::canViewAny())->toBeFalse()
        ->and(LoginAuditsFilamentWidget::canView())->toBeFalse();

    test()->actingAs(test()->createUserWithPermission(loginAuditPermission('view_any')));

    expect(LoginAuditResource::canViewAny())->toBeFalse()
        ->and(LoginAuditsFilamentWidget::canView())->toBeFalse();

    test()->actingAsAdmin();

    expect(LoginAuditResource::canViewAny())->toBeTrue()
        ->and(LoginAuditsFilamentWidget::canView())->toBeTrue();
});

it('neutralizes spreadsheet formula prefixes in login audit csv exports', function (): void {
    $user = User::factory()->create(['name' => " \t=1+1"]);
    LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'user_agent' => '=HYPERLINK("https://attacker.test")',
        'suspicious_reason' => "\t+cmd|' /C calc'!A0",
    ]);

    $csv = BuildLoginAuditsCsvAction::run();

    expect($csv)
        ->toContain("'=HYPERLINK")
        ->toContain("' \t=1+1")
        ->toContain("'\t+cmd")
        ->not->toContain(',=HYPERLINK');
});

it('renders a placeholder for orphaned authentication logs', function (): void {
    $authenticationLog = new LoginAudit;
    $authenticationLog->forceFill([
        'authenticatable_type' => (new User)->getMorphClass(),
        'authenticatable_id' => 999_999,
        'ip_address' => '203.0.113.10',
        'user_agent' => 'Capell Test Browser',
        'login_at' => now(),
        'login_successful' => true,
    ]);
    $authenticationLog->save();
    $authenticationLog->setRelation('authenticatable', null);

    $column = authenticationLogAuthenticatableColumn()->record($authenticationLog);

    expect(fn (): mixed => formatLoginAuditAuthenticatableColumn($column, $authenticationLog))
        ->not->toThrow(Throwable::class)
        ->and(formatLoginAuditAuthenticatableColumn($column, $authenticationLog))
        ->toBe(__('capell-admin::generic.missing'));
});
