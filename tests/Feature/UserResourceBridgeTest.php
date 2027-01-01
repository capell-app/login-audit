<?php

declare(strict_types=1);

use Capell\Admin\Data\Schemas\UserSchemaContextData;
use Capell\Admin\Filament\Resources\Users\Pages\EditUser;
use Capell\LoginAudit\Extenders\LoginAuditUserSchemaExtender;
use Capell\LoginAudit\Filament\Resources\Users\RelationManagers\LoginAuditsRelationManager;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Capell\LoginAudit\Tests\Fixtures\Autoload\LoginAuditBridgeTestUser;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Actions\Testing\TestAction;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Schema as DatabaseSchema;
use Livewire\Livewire;
use Spatie\LaravelSettings\Migrations\SettingsMigrator;

uses(CreatesAdminUser::class);

function seedBridgeSetting(string $settingKey, mixed $value): void
{
    /** @var SettingsMigrator $settingsMigrator */
    $settingsMigrator = resolve(SettingsMigrator::class);

    if ($settingsMigrator->exists($settingKey)) {
        $settingsMigrator->update($settingKey, fn (): mixed => $value);

        return;
    }

    $settingsMigrator->add($settingKey, $value);
}

function seedLoginAuditBridgeSettings(): void
{
    seedBridgeSetting('login_audit.retention_days', 90);
    seedBridgeSetting('login_audit.track_user_ip_addresses', true);

    app()->forgetInstance(LoginAuditSettings::class);
}

function makeLoginAuditBridgeUser(): LoginAuditBridgeTestUser
{
    Relation::morphMap(['login-audit-bridge-user' => LoginAuditBridgeTestUser::class]);

    $user = new LoginAuditBridgeTestUser;
    $user->forceFill([
        'name' => 'Bridge User',
        'email' => 'bridge-user-' . str()->uuid() . '@example.com',
        'password' => 'password',
    ]);
    $user->save();

    return $user;
}

/**
 * @return array<array-key, mixed>
 */
function rawChildComponents(object $component): array
{
    $reflectionProperty = new ReflectionProperty($component, 'childComponents');
    $childComponents = $reflectionProperty->getValue($component);

    return $childComponents['default'] ?? [];
}

function rawTextContent(Text $component): string
{
    $reflectionProperty = new ReflectionProperty($component, 'content');
    $content = $reflectionProperty->getValue($component);

    return $content instanceof Closure ? $content() : (string) $content;
}

it('adds the summary to the page of a user', function (): void {
    seedLoginAuditBridgeSettings();
    test()->actingAsAdmin();

    $user = makeLoginAuditBridgeUser();

    LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'device_id' => 'trusted-laptop',
        'login_at' => now()->subDay(),
        'login_successful' => true,
        'logout_at' => null,
    ]);
    LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'login_at' => now()->subHours(2),
        'login_successful' => false,
    ]);

    $extender = resolve(LoginAuditUserSchemaExtender::class);
    $context = UserSchemaContextData::forEdit($user, [], 'default');

    $sidebarComponents = $extender->extendSidebarComponents(Schema::make(), $context);

    expect($extender->supports($context))->toBeTrue()
        ->and($sidebarComponents)->toHaveCount(1)
        ->and($sidebarComponents[0])->toBeInstanceOf(Section::class);

    /** @var Grid $summaryGrid */
    $summaryGrid = rawChildComponents($sidebarComponents[0])[0];
    $summaryTexts = collect(rawChildComponents($summaryGrid))
        ->map(fn (Text $component): string => rawTextContent($component))
        ->all();

    expect($summaryTexts)
        ->toContain('Recent logins: 1')
        ->toContain('Failed attempts: 1')
        ->toContain('Recent devices: 1')
        ->toContain('Active sessions: 1');
});

it('shows no login counts to a user who cannot view login audits', function (): void {
    // Catches: the sidebar leaking login, failure, device and session counts to anyone who can open a user's edit page.
    seedLoginAuditBridgeSettings();
    test()->actingAsUser();

    $user = makeLoginAuditBridgeUser();

    LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'login_at' => now()->subDay(),
        'login_successful' => true,
    ]);

    $extender = resolve(LoginAuditUserSchemaExtender::class);
    $context = UserSchemaContextData::forEdit($user, [], 'default');

    expect(LoginAuditsRelationManager::canViewForRecord($user, 'edit'))->toBeFalse()
        ->and($extender->extendSidebarComponents(Schema::make(), $context))->toBe([]);
});

it('supports user editing even when an old install stored the bridge as off', function (): void {
    seedLoginAuditBridgeSettings();
    seedBridgeSetting('login_audit.enable_user_resource_bridge', false);

    $extender = resolve(LoginAuditUserSchemaExtender::class);
    $context = UserSchemaContextData::forEdit(makeLoginAuditBridgeUser(), [], 'default');

    expect($extender->supports($context))->toBeTrue();
});

it('opens the sign-ins of a user from the summary on their page, not from a tab', function (): void {
    seedLoginAuditBridgeSettings();
    test()->actingAsAdmin();

    $user = auth()->user();
    assert($user instanceof User);
    LoginAudit::factory()->create([
        'authenticatable_type' => $user->getMorphClass(),
        'authenticatable_id' => $user->getKey(),
        'login_at' => now()->subHour(),
        'login_successful' => true,
    ]);

    $page = Livewire::test(EditUser::class, ['record' => $user->getKey()]);
    $screen = $page->instance();
    assert($screen instanceof EditUser);
    expect($screen->getRelationManagers())->not->toContain(LoginAuditsRelationManager::class);

    $page->mountAction(TestAction::make('loginHistory')->schemaComponent('loginAuditSecurity'))
        ->assertMountedActionModalSeeHtml('fi-resource-relation-manager');
});

it('relation manager uses the authentications relationship when available', function (): void {
    if (! DatabaseSchema::hasColumn(config('login-audit.table_name', 'login_audit'), 'authenticatable_id')) {
        $this->markTestSkipped('Login audit table is unavailable.');
    }

    expect(LoginAuditsRelationManager::getRelationshipName())->toBe('authentications');
});
