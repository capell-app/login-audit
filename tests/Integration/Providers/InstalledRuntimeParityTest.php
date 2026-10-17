<?php

declare(strict_types=1);

use Capell\Admin\Facades\CapellAdmin;
use Capell\Core\Actions\InstallPackageAction;
use Capell\Core\Actions\RuntimeRefresh\RefreshInstalledPackageRuntimeAction;
use Capell\Core\Data\Runtime\RuntimeRoleSelectionData;
use Capell\Core\Enums\RuntimeRole;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Runtime\RuntimeRoleResolver;
use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Capell\LoginAudit\Providers\LoginAuditServiceProvider;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;

it('matches fresh installed boot after in-process installation and repeated refresh', function (): void {
    InstalledRuntimeParity::assertPackage('login-audit');
});

it('keeps purge scheduling in every installed runtime and admin bridges in authoring runtimes', function (RuntimeRole $role, bool $installed): void {
    InstalledRuntimeState::run(static function () use ($role, $installed): void {
        $app = InstalledRuntimeTestCase::boot(
            InstalledRuntimeParity::manifest('login-audit'),
            $installed,
            static function (Application $app) use ($role): void {
                $app->instance(RuntimeRoleResolver::class, new RuntimeRoleResolver(
                    RuntimeRoleSelectionData::fromConfiguredValue($role->value),
                ));
            },
            sourceRoot: dirname(__DIR__, 3),
        );
        $schedule = $app->make(Schedule::class);

        if (! $installed) {
            expect(array_filter($schedule->events(), static fn (Event $event): bool => is_string($event->command) && str_contains($event->command, 'authentication-log:purge')))->toBeEmpty()
                ->and(CapellAdmin::getAdminSurfaceRegistry()->resources())->not->toContain(LoginAuditResource::class);

            InstalledRuntimeTestCase::prepareLateInstallMigrations($app);
            InstallPackageAction::run(CapellCore::getPackage(LoginAuditServiceProvider::$packageName));
        }

        $assertInstalled = static function () use ($role, $schedule): void {
            $events = array_values(array_filter($schedule->events(), static fn (Event $event): bool => is_string($event->command) && str_contains($event->command, 'authentication-log:purge')));

            expect($events)->toHaveCount(1);
            expect($events[0]->expression)->toBe('0 0 * * *')
                ->and($events[0]->withoutOverlapping)->toBeTrue()
                ->and($events[0]->onOneServer)->toBeTrue();

            $resources = CapellAdmin::getAdminSurfaceRegistry()->resources();

            if ($role === RuntimeRole::Public) {
                expect($resources)->not->toContain(LoginAuditResource::class);
            } else {
                expect($resources)->toContain(LoginAuditResource::class);
            }
        };

        $assertInstalled();
        $package = CapellCore::getPackage(LoginAuditServiceProvider::$packageName);
        RefreshInstalledPackageRuntimeAction::run($package);
        RefreshInstalledPackageRuntimeAction::run($package);
        $assertInstalled();
    });
})->with(RuntimeRole::deploymentRoles())->with([
    'fresh installation' => true,
    'late installation' => false,
]);
