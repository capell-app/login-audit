<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Tests\Feature\Settings;

use Capell\Admin\Actions\PersistMissingSettingsDefaultsAction;
use Capell\Admin\Filament\Pages\ExtensionsPage;
use Capell\LoginAudit\Settings\LoginAuditSettings;
use Capell\Tests\Packages\PackagesTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Iterator;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[Group('login-audit')]
#[Group('package')]
#[Group('feature')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LoginAuditManagementSurfaceTest extends PackagesTestCase
{
    use CreatesAdminUser;

    /** @return Iterator<string, array{(string | null)}> */
    public static function purgeDates(): Iterator
    {
        yield 'never purged' => [null];
        yield 'previously purged' => ['2026-10-01T09:15:00+00:00'];
    }

    #[DataProvider('purgeDates')]
    public function test_renders_the_login_audit_management_surface_for_an_admin(?string $purgedAt): void
    {
        // Bound runaway state callbacks before they can exhaust the host process.
        $memoryLimit = ini_set('memory_limit', '512M');
        $this->assertNotFalse($memoryLimit);

        try {
            $this->actingAsAdmin();
            PersistMissingSettingsDefaultsAction::run(LoginAuditSettings::class);
            $settings = resolve(LoginAuditSettings::class);
            $settings->last_purged_at = $purgedAt;
            $settings->save();

            Livewire::withQueryParams([
                'manage' => 'capell-app/login-audit',
                'surface' => 'login_audit',
            ])
                ->test(ExtensionsPage::class)
                ->assertSuccessful()
                ->assertMountedActionModalSee(__('capell-login-audit::settings.security_access'))
                ->assertMountedActionModalSee($purgedAt ?? __('capell-login-audit::settings.never_purged'))
                ->assertSchemaStateSet(['retention_days' => 90]);
        } finally {
            ini_set('memory_limit', $memoryLimit);
        }
    }
}
