<?php

declare(strict_types=1);

use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\ActionGroup;
use Livewire\Livewire;
use Tapp\FilamentAuthenticationLog\Resources\AuthenticationLogResource\Pages\ListAuthenticationLogs;

uses(CreatesAdminUser::class);

it('names the page Access Logs, as the sidebar does, and keeps both exports behind one Export button', function (): void {
    $this->actingAsAdmin();

    $page = Livewire::test(ListAuthenticationLogs::class)
        ->assertSuccessful()
        ->assertSeeText('Access Logs')
        ->assertDontSeeText('Authentication Logs')
        ->assertSeeText('Export CSV');

    $list = capell_test_instance($page->instance(), ListAuthenticationLogs::class);
    $headerActions = $list->getTable()->getHeaderActions();

    expect(LoginAuditResource::getNavigationLabel())->toBe('Access Logs')
        ->and($list->getTitle())->toBe('Access Logs')
        ->and($list->getBreadcrumbs())->toContain('Access Logs')
        ->and($headerActions)->toHaveCount(1)
        ->and($headerActions[0])->toBeInstanceOf(ActionGroup::class);
});

it('says what access logs are for when no sign-in has been recorded', function (): void {
    $this->actingAsAdmin();

    Livewire::test(ListAuthenticationLogs::class)
        ->assertSee('Access logs record each sign-in to the admin')
        ->assertDontSee('Try adjusting your search or filters');
});

it('sorts access logs by the name of the person', function (string $direction, array $order): void {
    $this->actingAsAdmin();
    $logs = [];

    foreach (['Berta', 'Anna', 'Carl'] as $name) {
        $person = User::factory()->createOne(['name' => $name]);
        $logs[$name] = LoginAudit::factory()->createOne([
            'authenticatable_type' => $person->getMorphClass(),
            'authenticatable_id' => $person->getKey(),
        ]);
    }

    Livewire::test(ListAuthenticationLogs::class)
        ->sortTable('authenticatable', $direction)
        ->assertCanSeeTableRecords(array_map(static fn (string $name): LoginAudit => $logs[$name], $order), inOrder: true);
})->with([
    'A to Z' => ['asc', ['Anna', 'Berta', 'Carl']],
    'Z to A' => ['desc', ['Carl', 'Berta', 'Anna']],
]);
