<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Override;

final class MigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/login-audit.php', 'login-audit');

        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/login-audit', __DIR__ . '/../../database/migrations', [
                '2026_05_10_190857_01_create_login_audit_table' => Config::string('login-audit.table_name', 'login_audit'),
            ]);
        });
    }
}
