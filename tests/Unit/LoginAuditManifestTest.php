<?php

declare(strict_types=1);

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Capell\Core\Contracts\Extensions\RegistersExtensionAdminResource;
use Capell\Core\Contracts\Extensions\RegistersExtensionFilamentWidget;
use Capell\Core\Contracts\Extensions\RegistersExtensionPermission;
use Capell\Core\Contracts\Extensions\RegistersExtensionSetting;
use Capell\Core\Contracts\Extensions\RunsScheduledExtensionJob;
use Capell\LoginAudit\Actions\BuildLoginAuditsQueryAction;
use Capell\LoginAudit\Console\Commands\LoginAuditHashSecretsCommand;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Filament\Widgets\LoginAuditsFilamentWidget;
use Capell\LoginAudit\Health\LoginAuditHealthCheck;
use Capell\LoginAudit\Manifest\LoginAuditAdminResourcesContribution;
use Capell\LoginAudit\Manifest\LoginAuditConsoleCommandsContribution;
use Capell\LoginAudit\Manifest\LoginAuditDashboardFilamentWidgetContribution;
use Capell\LoginAudit\Manifest\LoginAuditHealthContribution;
use Capell\LoginAudit\Manifest\LoginAuditModelsContribution;
use Capell\LoginAudit\Manifest\LoginAuditPermissionsContribution;
use Capell\LoginAudit\Manifest\LoginAuditPurgeScheduleContribution;
use Capell\LoginAudit\Manifest\LoginAuditSettingsContribution;
use Capell\LoginAudit\Models\LoginAudit;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Composer\Semver\Semver;
use Illuminate\Support\Facades\Artisan;

/**
 * @return array<string, mixed>
 */
function login_audit_manifest(): array
{
    $decoded = json_decode(
        (string) file_get_contents(dirname(__DIR__, 2) . '/capell.json'),
        associative: true,
        flags: JSON_THROW_ON_ERROR,
    );

    throw_unless(is_array($decoded), RuntimeException::class, 'Login Audit manifest must decode to an object.');

    return collect($decoded)->all();
}

it('describes read-only admin review without claiming immutable storage', function (): void {
    $manifest = login_audit_manifest();
    assertCapellPackageDescription('login-audit', $manifest);
    $description = $manifest['description'] ?? null;
    $summary = data_get($manifest, 'marketplace.summary');

    expect(array_keys(LoginAuditResource::getPages()))->toBe(['index']);

    expect($description)
        ->toBeString()
        ->not->toContain('immutable')
        ->not->toContain("can't be quietly altered")
        ->and($summary)
        ->toBeString()
        ->not->toBeEmpty()
        ->not->toContain('Tamper-proof');
});

it('declares the login audit extension surfaces in the manifest', function (): void {
    $manifest = login_audit_manifest();

    expect($manifest)
        ->toHaveKey('name', 'capell-app/login-audit')
        ->and(data_get($manifest, 'database.requiredTables', []))->toBe(['login_audit'])
        ->and($manifest['settings'] ?? [])->toContain(LoginAuditSettings::class)
        ->and($manifest['permissions'] ?? [])->toContain('View:LoginAudit')
        ->and($manifest['permissions'] ?? [])->toContain('Approve:TwoFactorReset')
        ->and(data_get($manifest, 'security.adminSurface.permissions', []))->toContain('View:LoginAudit')
        ->and(data_get($manifest, 'security.adminSurface.permissions', []))->toContain('Approve:TwoFactorReset')
        ->and(data_get($manifest, 'contributionTraceability.deferredContributions'))->toBe([])
        ->and(data_get($manifest, 'actions.buildLoginAuditsQuery'))->toBe(BuildLoginAuditsQueryAction::class);

    expect($manifest['contributes'] ?? [])->toContain(
        [
            'type' => 'admin-resource',
            'label' => 'Access Logs',
            'class' => LoginAuditAdminResourcesContribution::class,
            'resourceClass' => LoginAuditResource::class,
        ],
        [
            'type' => 'dashboard-widget',
            'class' => LoginAuditDashboardFilamentWidgetContribution::class,
            'widgetClass' => LoginAuditsFilamentWidget::class,
            'dashboard' => 'system-health',
        ],
        [
            'type' => 'model',
            'class' => LoginAuditModelsContribution::class,
            'modelClass' => LoginAudit::class,
        ],
        [
            'type' => 'setting',
            'class' => LoginAuditSettingsContribution::class,
            'settingsClass' => LoginAuditSettings::class,
            'settingsGroup' => 'login_audit',
        ],
        [
            'type' => 'permission',
            'class' => LoginAuditPermissionsContribution::class,
            'permissions' => ['View:LoginAudit', 'Approve:TwoFactorReset'],
        ],
        [
            'type' => 'scheduled-job',
            'class' => LoginAuditPurgeScheduleContribution::class,
            'command' => 'authentication-log:purge',
            'frequency' => 'daily',
        ],
        [
            'type' => 'health-check',
            'class' => LoginAuditHealthContribution::class,
            'checkClass' => LoginAuditHealthCheck::class,
        ],
        [
            'type' => 'console-command',
            'class' => LoginAuditConsoleCommandsContribution::class,
            'commands' => ['login-audit:hash-secrets'],
            'commandClasses' => [LoginAuditHashSecretsCommand::class],
        ],
    );
});

it('registers every console command the manifest declares', function (): void {
    $manifest = login_audit_manifest();

    expect(data_get($manifest, 'commands.hashSecrets'))->toBe('login-audit:hash-secrets')
        ->and(array_keys(Artisan::all()))->toContain('login-audit:hash-secrets');
});

it('keeps login audit manifest contribution classes on core extension contracts', function (): void {
    expect(class_implements(LoginAuditAdminResourcesContribution::class))->toContain(RegistersExtensionAdminResource::class)
        ->and(class_implements(LoginAuditDashboardFilamentWidgetContribution::class))->toContain(RegistersExtensionFilamentWidget::class)
        ->and(class_implements(LoginAuditSettingsContribution::class))->toContain(RegistersExtensionSetting::class)
        ->and(class_implements(LoginAuditPermissionsContribution::class))->toContain(RegistersExtensionPermission::class)
        ->and(class_implements(LoginAuditPurgeScheduleContribution::class))->toContain(RunsScheduledExtensionJob::class)
        ->and(class_implements(LoginAuditHealthContribution::class))->toContain(ChecksExtensionHealth::class)
        ->and(LoginAuditHealthContribution::compatibleCapellApiVersion())->toBe('^1.0')
        ->and(LoginAuditConsoleCommandsContribution::compatibleCapellApiVersion())->toBe('^1.0');
});

it('accepts stable authentication-log releases without accepting the development branch', function (): void {
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $constraint = data_get($composer, 'require.rappasoft/laravel-authentication-log');
    throw_unless(is_string($constraint), LogicException::class, 'Expected an authentication-log requirement.');

    expect(Semver::satisfies('5.0.0', $constraint))->toBeTrue()
        ->and(Semver::satisfies('6.0.0', $constraint))->toBeTrue()
        ->and(Semver::satisfies('dev-main', $constraint))->toBeFalse();
});

it('does not advertise an unevidenced access gate integration', function (): void {
    expect(data_get(login_audit_manifest(), 'dependencies.supports', []))
        ->not->toContain('capell-app/access-gate');
});
